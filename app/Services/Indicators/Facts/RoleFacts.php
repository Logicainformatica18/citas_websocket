<?php

namespace App\Services\Indicators\Facts;

use App\Services\Indicators\IndicatorFacts;
use App\Services\Indicators\IndicatorScope;
use App\Services\JobRoles\RoleAssignments;
use App\Services\JobRoles\TiTitles;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Hallazgos por rol (PLAN_RANKINGS.md, Bloque 12). Indicador "roles" en indicator_facts, por semestre.
 *
 * Qué cuenta: ofertas TI del semestre (published_at, como los demás indicadores; TI según TiTitles: sin no_ti ni
 * dudosas) cuyo título tiene un rol activo en job_role_title_assignments (RoleAssignments::map(): mientras el
 * catálogo está en revisión, solo la muestra de validación).
 *
 * Filas (columna source = tipo de fila):
 *   rol        role_id, seniority = nivel del título, country, n = ofertas
 *   habilidad  role_id, company = nombre de la entidad (tecnología, lenguaje o metodología activa), n2 = su id,
 *              n = ofertas del rol que la piden (las 8 más pedidas por rol)
 *   total      n = ofertas TI del semestre, n2 = de ellas, con rol asignado (cobertura)
 */
final class RoleFacts
{
    public const INDICATOR = 'roles';

    /** Habilidades guardadas por rol (la página muestra 3). */
    public const SKILLS_PER_ROLE = 8;

    private const SKILL_PIVOTS = ['technology_job', 'language_job', 'methodology_job'];

    public static function refresh(int $year, string $period): array
    {
        if (! RoleAssignments::available()) {
            return ['roles' => 'faltan las tablas (migración 2026_12_02_000001)'];
        }

        return ['roles' => IndicatorFacts::replaceRows(self::INDICATOR, $year, $period, self::compute($year, $period))];
    }

    /** Filas del semestre (sin guardar). */
    public static function compute(int $year, string $period): array
    {
        $map = RoleAssignments::map();
        [$from, $to] = CareerRankingFacts::range($year, $period);
        $counts = [];      // "rol|nivel|país" => n
        $offerRole = [];   // oferta => rol
        $ti = 0;

        TiTitles::usesStaging();   // carga los mapas del staging antes de abrir la lectura sin búfer
        $pdo = DB::connection()->getPdo();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $st = $pdo->prepare("SELECT id, title, title_key, ti_status, country FROM job_offers
                WHERE published_at BETWEEN ? AND ? AND ti_status NOT IN ('no_ti', 'dudosa')");
            $st->execute([$from, $to]);
            while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                $key = TiTitles::key($r['title_key'], $r['title']);
                if (! TiTitles::isTi((int) $r['id'], $r['ti_status'], $key)) {
                    continue;
                }
                $ti++;
                if (! isset($map[$key])) {
                    continue;
                }
                [$role, $level] = $map[$key];
                $k = $role . '|' . $level . '|' . ($r['country'] ?? '');
                $counts[$k] = ($counts[$k] ?? 0) + 1;
                $offerRole[(int) $r['id']] = $role;
            }
            $st->closeCursor();
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }

        $rows = [];
        foreach ($counts as $k => $n) {
            [$role, $level, $country] = explode('|', $k, 3);
            $rows[] = self::row(['source' => 'rol', 'role_id' => (int) $role, 'seniority' => $level, 'country' => $country !== '' ? $country : null, 'n' => $n]);
        }
        foreach (self::skills($offerRole) as $role => $skills) {
            foreach ($skills as $entityId => [$name, $n]) {
                $rows[] = self::row(['source' => 'habilidad', 'role_id' => $role, 'company' => mb_substr($name, 0, 255), 'n' => $n, 'n2' => $entityId]);
            }
        }
        $rows[] = self::row(['source' => 'total', 'n' => $ti, 'n2' => count($offerRole)]);

        return $rows;
    }

    /** Las entidades más pedidas por rol: [rol => [entidad => [nombre, ofertas]]]. */
    private static function skills(array $offerRole): array
    {
        $byRole = [];   // rol => entidad => ofertas
        $ids = array_keys($offerRole);
        foreach (array_chunk($ids, 5000) as $chunk) {
            $in = implode(',', $chunk);
            foreach (self::SKILL_PIVOTS as $pivot) {
                $sql = "SELECT DISTINCT p.job_offer_id, p.market_entity_id FROM {$pivot} p WHERE p.job_offer_id IN ({$in})"
                    . ' AND p.market_entity_id IS NOT NULL' . IndicatorScope::associationsSql($pivot, 'p');
                foreach (DB::select($sql) as $r) {
                    $role = $offerRole[(int) $r->job_offer_id];
                    $e = (int) $r->market_entity_id;
                    $byRole[$role][$e] = ($byRole[$role][$e] ?? 0) + 1;
                }
            }
        }
        $top = [];
        $need = [];
        foreach ($byRole as $role => $entities) {
            arsort($entities);
            $top[$role] = array_slice($entities, 0, self::SKILLS_PER_ROLE, true);
            $need += array_fill_keys(array_keys($top[$role]), true);
        }
        $names = $need ? DB::table('market_entities')->whereIn('id', array_keys($need))->pluck('name', 'id')->all() : [];
        $out = [];
        foreach ($top as $role => $entities) {
            foreach ($entities as $e => $n) {
                $out[$role][$e] = [(string) ($names[$e] ?? $e), $n];
            }
        }

        return $out;
    }

    private static function row(array $values): array
    {
        return $values + ['role_id' => null, 'seniority' => null, 'country' => null, 'company' => null, 'n2' => null];
    }

    /** Filas del semestre: precalculadas si están; si no, en vivo (sin guardar). */
    public static function rows(int $year, string $period): array
    {
        if (IndicatorFacts::ready(self::INDICATOR, $year, $period)) {
            return IndicatorFacts::rows(self::INDICATOR, $year, $period)
                ->get(['source', 'role_id', 'seniority', 'country', 'company', 'n', 'n2'])
                ->map(fn ($r) => (array) $r)->all();
        }

        return self::compute($year, $period);
    }

    /**
     * Datos de la página: roles con ofertas (con carrera, nivel más pedido, habilidades y variación frente al
     * semestre anterior) y totales.
     */
    public static function page(int $year, string $period): array
    {
        $rows = self::rows($year, $period);
        [$py, $pp] = $period === 's1' ? [$year - 1, 's2'] : [$year, 's1'];
        $prevReady = IndicatorFacts::ready(self::INDICATOR, $py, $pp);
        $prev = $prevReady ? self::rows($py, $pp) : [];

        $sum = function (array $rows): array {
            $by = ['roles' => [], 'levels' => [], 'skills' => [], 'ti' => 0, 'assigned' => 0];
            foreach ($rows as $r) {
                if ($r['source'] === 'total') {
                    $by['ti'] = (int) $r['n'];
                    $by['assigned'] = (int) $r['n2'];
                } elseif ($r['source'] === 'rol') {
                    $by['roles'][$r['role_id']] = ($by['roles'][$r['role_id']] ?? 0) + (int) $r['n'];
                    $by['levels'][$r['role_id']][$r['seniority']] = ($by['levels'][$r['role_id']][$r['seniority']] ?? 0) + (int) $r['n'];
                } elseif ($r['source'] === 'habilidad') {
                    $by['skills'][$r['role_id']][] = [(string) $r['company'], (int) $r['n']];
                }
            }

            return $by;
        };
        $now = $sum($rows);
        $before = $sum($prev);
        $totalNow = array_sum($now['roles']);
        $totalBefore = array_sum($before['roles']);

        $careers = DB::table('careers')->pluck('name', 'id')->all();
        $roles = DB::table('job_roles')->where('active', true)->whereIn('id', array_keys($now['roles']) ?: [0])->get()->keyBy('id');
        $out = [];
        foreach ($now['roles'] as $id => $n) {
            $role = $roles[$id] ?? null;
            if (! $role) {
                continue;
            }
            $levels = $now['levels'][$id] ?? [];
            unset($levels['sin_dato']);
            arsort($levels);
            $known = array_sum($levels);
            $top = array_key_first($levels);
            $skills = $now['skills'][$id] ?? [];
            usort($skills, fn ($a, $b) => $b[1] <=> $a[1]);
            // Variación de la PARTICIPACIÓN del rol (sus ofertas / ofertas con rol) frente al semestre anterior: no
            // depende de cuántas ofertas trae cada semestre (el actual puede estar en curso).
            $variation = null;
            if ($prevReady && $totalBefore > 0 && $totalNow > 0 && ($before['roles'][$id] ?? 0) >= 20 && $n >= 20) {
                $variation = round((($n / $totalNow) / ($before['roles'][$id] / $totalBefore) - 1) * 100, 1);
            }
            $out[] = [
                'id' => (int) $id, 'name' => $role->name, 'family' => $role->family, 'kind' => $role->kind,
                'career_id' => $role->career_id ? (int) $role->career_id : null, 'career' => $careers[$role->career_id] ?? null,
                'career2_id' => $role->career2_id ? (int) $role->career2_id : null, 'career2' => $careers[$role->career2_id] ?? null,
                'description' => $role->description, 'status' => $role->status,
                'offers' => $n, 'share' => $totalNow ? round($n / $totalNow * 100, 1) : 0,
                'level' => $top !== null ? RoleAssignments::LEVELS[$top] ?? $top : null,
                'level_pct' => $top !== null && $known ? (int) round($levels[$top] / $known * 100) : null,
                'level_known_pct' => $n ? (int) round($known / $n * 100) : 0,
                'skills' => array_map(fn ($s) => $s[0], array_slice($skills, 0, 3)),
                'variation' => $variation,
            ];
        }
        usort($out, fn ($a, $b) => $b['offers'] <=> $a['offers'] ?: strcmp($a['name'], $b['name']));

        return [
            'roles' => $out,
            'ti_offers' => $now['ti'],
            'assigned_offers' => $now['assigned'],
            'coverage_pct' => $now['ti'] ? round($now['assigned'] / $now['ti'] * 100, 1) : 0,
            'previous' => ['year' => $py, 'period' => $pp, 'ready' => $prevReady],
        ];
    }
}
