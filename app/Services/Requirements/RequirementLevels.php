<?php

namespace App\Services\Requirements;

use App\Services\Indicators\Facts\RequirementFacts;
use App\Services\JobRoles\RoleAssignments;
use App\Services\JobRoles\TiTitles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perfil por nivel de "Requisitos y funciones": qué se pide a junior (0-2 años), semi senior (3-5) y senior (6 o más).
 *
 * El nivel sale de los años mínimos que pide el aviso. Si no los indica, el título solo completa junior (junior o
 * practicante): un "Senior" del título no dice cuántos años. El resto queda en "no indica" y se muestra.
 * Precálculo en requirement_level_period, dentro del paso "requisitos" de indicators:refresh-all.
 */
final class RequirementLevels
{
    public const TABLE = 'requirement_level_period';

    public const LEVELS = ['junior' => 'Junior', 'semi_senior' => 'Semi senior', 'senior' => 'Senior', 'no_indica' => 'No indica'];

    /** Con menos ofertas en un nivel, sus porcentajes son poco fiables. */
    public const SMALL = 20;

    private const KEEP_TOP = 30;

    /** Grupos que se muestran: nombre => [clase, tipos, cuántos]. */
    private const GROUPS = [
        'technical' => ['requisito', RequirementFacts::TECH_TYPES, 10],
        'soft' => ['requisito', ['blando'], 5],
        'languages' => ['requisito', ['idioma'], 3],
        'functions' => ['funcion', null, 8],
    ];

    public static function available(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    public static function of(?int $years, ?string $titleLevel): string
    {
        if ($years !== null) {
            return $years <= 2 ? 'junior' : ($years <= 5 ? 'semi_senior' : 'senior');
        }

        return in_array($titleLevel, ['junior', 'practicante'], true) ? 'junior' : 'no_indica';
    }

    /**
     * Rol y nivel actuales de cada oferta según su título. También corrige job_offer_extractions.role_id: si I+D fusiona o
     * descarta un rol, las ofertas ya leídas pasan al rol nuevo (o quedan sin rol si el anterior ya no está activo).
     *
     * @param  list<int>  $offerIds
     * @return array<int, array{0:?int, 1:?string}> oferta => [rol, nivel del título]
     */
    public static function roles(array $offerIds): array
    {
        $map = RoleAssignments::map();
        $active = DB::table('job_roles')->where('active', true)->pluck('id', 'id')->all();
        $out = $move = [];
        foreach (array_chunk($offerIds, 2000) as $chunk) {
            foreach (DB::table('job_offer_extractions as e')->join('job_offers as o', 'o.id', '=', 'e.job_offer_id')->whereIn('o.id', $chunk)
                ->get(['o.id', 'o.title', 'o.title_key', 'e.role_id']) as $o) {
                $m = RoleAssignments::match($map, TiTitles::key($o->title_key, $o->title), $o->title, (int) $o->id);
                $role = $m[0] ?? (isset($active[$o->role_id]) ? (int) $o->role_id : null);
                if ($role !== ($o->role_id === null ? null : (int) $o->role_id)) {
                    $move[$role ?? 0][] = (int) $o->id;
                }
                $out[(int) $o->id] = [$role, $m[1] ?? null];
            }
        }
        foreach ($move as $role => $ids) {
            foreach (array_chunk($ids, 1000) as $c) {
                DB::table('job_offer_extractions')->whereIn('job_offer_id', $c)->update(['role_id' => $role ?: null]);
            }
        }

        return $out;
    }

    /**
     * Guarda el precálculo de un semestre.
     *
     * @param  array<string, int>  $base  "rol|ámbito|nivel" => ofertas
     * @param  array<string, array<string, int>>  $acc  "rol|ámbito|nivel|clase|tipo" => [clave => ofertas]
     * @param  callable(string): array{0:?int, 1:string}  $label  clave => [item_id, nombre]
     */
    public static function save(int $year, string $period, array $base, array $acc, callable $label): int
    {
        if (! self::available()) {
            return 0;
        }
        $rows = [];
        $row = function (string $group, string $class, ?string $type, ?int $item, string $key, int $n) use (&$rows, $year, $period) {
            [$r, $s, $l] = explode('|', $group);
            $rows[] = ['year' => $year, 'period' => $period, 'role_id' => (int) $r, 'scope' => $s, 'level' => $l, 'class' => $class,
                'type' => $type, 'item_id' => $item, 'key' => mb_substr($key, 0, 200), 'n' => $n];
        };
        foreach ($base as $g => $n) {
            $row($g, 'base', 'ofertas', null, 'ofertas', $n);
        }
        foreach ($acc as $g => $items) {
            [$r, $s, $l, $class, $type] = explode('|', $g);
            arsort($items);
            $i = 0;
            foreach ($items as $key => $n) {
                if ($i++ >= self::KEEP_TOP && $n < 2) {
                    break;
                }
                [$item, $name] = $label((string) $key);
                $row("{$r}|{$s}|{$l}", $class, $type !== '' ? $type : null, $item, $name, $n);
            }
        }
        DB::transaction(function () use ($year, $period, $rows) {
            DB::table(self::TABLE)->where('year', $year)->where('period', $period)->delete();
            foreach (array_chunk($rows, 1000) as $c) {
                DB::table(self::TABLE)->insert($c);
            }
        });

        return count($rows);
    }

    /**
     * Datos de la pestaña. $roleIds: [] = todos los roles.
     *
     * @return array{levels: list<array>, peru: ?array{junior:float, total:float}}
     */
    public static function page(int $year, string $period, string $scope, array $roleIds): array
    {
        if (! self::available()) {
            return ['levels' => [], 'peru' => null];
        }
        $q = DB::table(self::TABLE)->where('year', $year)->where('period', $period);
        $roleIds ? $q->whereIn('role_id', $roleIds) : $q->where('role_id', 0);
        $base = $peru = array_fill_keys(array_keys(self::LEVELS), 0);
        foreach ((clone $q)->where('class', 'base')->whereIn('scope', [$scope, 'pe'])->get(['scope', 'level', 'n']) as $r) {
            $r->scope === $scope && $base[$r->level] += (int) $r->n;
            $r->scope === 'pe' && $peru[$r->level] += (int) $r->n;
        }
        $total = array_sum($base);
        $items = [];
        foreach ($q->where('scope', $scope)->where('class', '<>', 'base')->groupBy('level', 'class', 'type', 'key')
            ->selectRaw('level, class, type, `key`, MAX(item_id) AS item_id, SUM(n) AS n')->orderByDesc('n')->orderBy('key')->get() as $r) {
            foreach (self::GROUPS as $g => [$class, $types, $limit]) {
                if ($r->class === $class && ($types === null || in_array($r->type, $types, true)) && count($items[$r->level][$g] ?? []) < $limit) {
                    $items[$r->level][$g][] = ['key' => $r->key, 'type' => $r->type, 'item_id' => $r->item_id ? (int) $r->item_id : null, 'n' => (int) $r->n,
                        'pct' => round(100 * $r->n / max(1, $base[$r->level]), 1)];
                }
            }
        }
        $levels = [];
        foreach (self::LEVELS as $k => $name) {
            $levels[] = ['key' => $k, 'name' => $name, 'n' => $base[$k], 'pct' => $total ? round(100 * $base[$k] / $total, 1) : 0.0,
                'small' => $base[$k] < self::SMALL] + array_map(fn ($g) => $items[$k][$g] ?? [], array_combine(array_keys(self::GROUPS), array_keys(self::GROUPS)));
        }
        // Perú publica más avisos con pocos años: si pesa más en junior que en el total, el perfil junior se inclina a Perú
        $share = fn (int $n, int $of) => $of ? round(100 * $n / $of, 1) : 0.0;
        $jr = $share($peru['junior'], $base['junior']);
        $all = $share(array_sum($peru), $total);

        return ['levels' => $levels, 'peru' => $scope === 'todos' && $jr > $all ? ['junior' => $jr, 'total' => $all] : null];
    }
}
