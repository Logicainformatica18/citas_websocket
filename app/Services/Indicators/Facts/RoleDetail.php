<?php

namespace App\Services\Indicators\Facts;

use App\Services\Indicators\IndicatorFacts;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Panel de detalle de un rol en "Hallazgos por rol": cómo se estandarizó (títulos originales agrupados en el rol, por
 * portal y país) y sus habilidades completas. Lee el precálculo "roles_titulos" (RoleFacts::TITLES_INDICATOR) y
 * "roles" del semestre; los títulos van paginados en la base (un rol grande tiene miles).
 *
 * El "rol" puede ser NO_ROLE_SLUG: títulos TI que no tienen rol del catálogo (sirve para detectar roles que faltan).
 */
final class RoleDetail
{
    public const PER_PAGE = 25;

    public const NO_ROLE_SLUG = 'sin-rol';

    /** Países que se muestran en la distribución (el resto suma "Otros"). */
    private const TOP_COUNTRIES = 12;

    private const SKILL_LABELS = ['language' => 'Lenguaje', 'technology' => 'Tecnología', 'methodology' => 'Metodología', 'certification' => 'Certificación'];

    /** Rol activo por slug (o el pseudo-rol "sin rol"); null si no existe. */
    public static function resolve(?string $slug): ?object
    {
        if ($slug === null || $slug === '') {
            return null;
        }
        if ($slug === self::NO_ROLE_SLUG) {
            return (object) ['id' => RoleFacts::NO_ROLE, 'slug' => self::NO_ROLE_SLUG, 'name' => 'Sin rol asignado', 'family' => null,
                'kind' => 'sin_rol', 'career_id' => null, 'career2_id' => null, 'status' => null,
                'description' => 'Títulos de ofertas TI a los que la IA no asignó ningún rol del catálogo (o con un rol descartado). Sirven para detectar roles que faltan.'];
        }

        return DB::table('job_roles')->where('slug', $slug)->where('active', true)
            ->first(['id', 'slug', 'name', 'family', 'kind', 'career_id', 'career2_id', 'status', 'description']);
    }

    public static function ready(int $year, string $period): bool
    {
        return IndicatorFacts::ready(RoleFacts::TITLES_INDICATOR, $year, $period);
    }

    /** Datos del panel: cabecera, títulos (página $page, filtro $q), portales, países y habilidades. */
    public static function get(int $year, string $period, object $role, string $q = '', int $page = 1): array
    {
        $careers = DB::table('careers')->pluck('name', 'id')->all();
        $id = (int) $role->id;
        $out = [
            'role' => [
                'id' => $id, 'slug' => $role->slug, 'name' => $role->name, 'family' => $role->family, 'kind' => $role->kind,
                'status' => $role->status, 'description' => $role->description,
                'career' => $careers[$role->career_id] ?? null, 'career2' => $careers[$role->career2_id] ?? null,
            ],
            'ready' => self::ready($year, $period),
            'q' => $q,
        ];
        if (! $out['ready']) {
            return $out;
        }

        $offers = (int) self::base($year, $period, $id)->sum('n');
        $filtered = self::base($year, $period, $id);
        self::search($filtered, 'company', $q);
        $total = (int) (clone $filtered)->distinct()->count('company');
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $list = (clone $filtered)->selectRaw('company AS title, SUM(n) AS n')->groupBy('company')
            ->orderByDesc('n')->orderBy('company')->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE)->get();

        // Portales y países de los títulos de esta página
        $where = [];
        if ($list->isNotEmpty()) {
            foreach (self::base($year, $period, $id)->whereIn('company', $list->pluck('title')->all())
                ->get(['company', 'region', 'country', 'n']) as $r) {
                $k = mb_strtolower($r->company);
                $where[$k]['portals'][$r->region ?? '—'] = ($where[$k]['portals'][$r->region ?? '—'] ?? 0) + (int) $r->n;
                $where[$k]['countries'][$r->country ?? 'Sin país'] = ($where[$k]['countries'][$r->country ?? 'Sin país'] ?? 0) + (int) $r->n;
            }
        }
        $top = function (array $counts): array {
            arsort($counts);

            return array_map(fn ($name, $n) => ['name' => (string) $name, 'n' => $n], array_keys($counts), array_values($counts));
        };
        $titles = $list->map(fn ($r) => [
            'title' => $r->title, 'n' => (int) $r->n,
            'portals' => $top($where[mb_strtolower($r->title)]['portals'] ?? []),
            'countries' => $top($where[mb_strtolower($r->title)]['countries'] ?? []),
        ])->all();

        $portals = self::base($year, $period, $id)->selectRaw("COALESCE(region, '—') AS name, SUM(n) AS n")
            ->groupBy('name')->orderByDesc('n')->get()->map(fn ($r) => ['name' => $r->name, 'n' => (int) $r->n])->all();
        $countries = self::base($year, $period, $id)->selectRaw("COALESCE(country, 'Sin país') AS name, SUM(n) AS n")
            ->groupBy('name')->orderByDesc('n')->get()->map(fn ($r) => ['name' => $r->name, 'n' => (int) $r->n])->all();
        if (count($countries) > self::TOP_COUNTRIES) {
            $rest = array_slice($countries, self::TOP_COUNTRIES);
            $countries = array_slice($countries, 0, self::TOP_COUNTRIES);
            $countries[] = ['name' => 'Otros (' . count($rest) . ' países)', 'n' => array_sum(array_column($rest, 'n')), 'other' => true];
        }

        $skills = [];
        $level = null;
        if ($id !== RoleFacts::NO_ROLE) {
            $facts = IndicatorFacts::rows(RoleFacts::INDICATOR, $year, $period)->where('role_id', $id)
                ->where('source', 'nivel')->get(['seniority', 'n']);
            $skills = self::skills($year, $period, $id, $offers);
            $level = RoleFacts::topLevel($facts->pluck('n', 'seniority')->map(fn ($n) => (int) $n)->all());
        }

        return $out + [
            'offers' => $offers,
            'level' => $level,
            'titles' => $titles,
            'titles_total' => $total,
            'page' => $page,
            'pages' => $pages,
            'per_page' => self::PER_PAGE,
            'portals' => $portals,
            'countries' => $countries,
            'skills' => (object) $skills,
            'skill_min_offers' => RoleFacts::SKILL_MIN_OFFERS,
        ];
    }

    /** Filas para el Excel: título, ofertas del título, portal, país, ofertas (de mayor a menor). $q: búsqueda del panel. */
    public static function exportRows(int $year, string $period, int $roleId, string $q = ''): \Generator
    {
        $totals = self::base($year, $period, $roleId)->selectRaw('company, SUM(n) AS total')->groupBy('company');
        $rows = self::base($year, $period, $roleId, 'f')
            ->joinSub($totals, 't', 't.company', '=', 'f.company')
            ->orderByDesc('t.total')->orderBy('f.company')->orderByDesc('f.n')
            ->select(['f.company', 't.total', 'f.region', 'f.country', 'f.n']);
        self::search($rows, 'f.company', $q);
        foreach ($rows->cursor() as $r) {
            yield [$r->company, (int) $r->total, $r->region ?? '', $r->country ?? '', (int) $r->n];
        }
    }

    /** Habilidades para el Excel: tipo, habilidad, ofertas, % de las ofertas del rol (las mismas del panel). */
    public static function exportSkills(int $year, string $period, int $roleId): array
    {
        $offers = (int) self::base($year, $period, $roleId)->sum('n');
        $grouped = self::skills($year, $period, $roleId, $offers);
        $out = [];
        foreach (self::SKILL_LABELS as $type => $label) {
            foreach ($grouped[$type] ?? [] as $s) {
                $out[] = [$label, $s['name'], $s['n'], $s['pct']];
            }
        }

        return $out;
    }

    private static function skills(int $year, string $period, int $roleId, int $offers): array
    {
        return RoleFacts::groupSkills(IndicatorFacts::rows(RoleFacts::INDICATOR, $year, $period)->where('role_id', $roleId)
            ->where('source', 'habilidad')->get(['seniority', 'company', 'n'])
            ->map(fn ($r) => ['type' => (string) $r->seniority, 'name' => (string) $r->company, 'n' => (int) $r->n])->all(), $offers);
    }

    /** Búsqueda del panel por título (también en el Excel). */
    private static function search(Builder $query, string $column, string $q): void
    {
        if ($q !== '') {
            $query->where($column, 'like', '%' . addcslashes($q, '%_\\') . '%');
        }
    }

    private static function base(int $year, string $period, int $roleId, ?string $alias = null): Builder
    {
        $p = $alias ? "{$alias}." : '';

        return DB::table(IndicatorFacts::TABLE . ($alias ? " as {$alias}" : ''))
            ->where("{$p}indicator", RoleFacts::TITLES_INDICATOR)->where("{$p}year", $year)->where("{$p}period", $period)
            ->where("{$p}role_id", $roleId);
    }
}
