<?php

namespace App\Services\Indicators\Facts;

use App\Services\Indicators\IndicatorFacts;
use App\Services\Indicators\IndicatorScope;
use App\Services\JobRoles\RoleAssignments;
use App\Services\JobRoles\TiTitles;
use App\Services\Matching\EntityTextMatcher;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Hallazgos por rol (PLAN_RANKINGS.md, Bloque 12). Indicador "roles" en indicator_facts, por semestre.
 *
 * Qué cuenta: ofertas TI del semestre (published_at, como los demás indicadores; TI según TiTitles: sin no_ti ni
 * dudosas) cuyo título tiene un rol activo en job_role_title_assignments (RoleAssignments::map(): sin filas "ia",
 * solo la muestra de validación).
 *
 * Filas (columna source = tipo de fila):
 *   rol        role_id, seniority = nivel del título, country, n = ofertas
 *   nivel      role_id, seniority = nivel del título, n = avisos distintos (título + empresa). Base del "nivel más
 *              pedido": un mismo aviso republicado cientos de veces (p. ej. 679 copias de "Trainee DevOps Engineer |
 *              No experience needed" de una sola empresa en 2026-s2) cuenta una vez.
 *   habilidad  role_id, seniority = tipo de la entidad (language, technology, methodology, certification),
 *              company = nombre de la entidad, n2 = su id, n = ofertas del rol que la mencionan
 *   total      n = ofertas TI del semestre, n2 = de ellas, con rol asignado (cobertura)
 *
 * Indicador hermano "roles_titulos" (TITLES_INDICATOR, mismo recorrido): el detalle de cada rol (panel de la página,
 * RoleDetail). Una fila por rol + título original + portal + país: role_id (0 = ninguno: título TI sin rol del
 * catálogo), company = título (el primero visto entre los que solo difieren en mayúsculas y espacios), region =
 * portal (job_offers.source), country, n = ofertas. ≈ 55 000 filas por semestre: el panel las lee paginadas.
 *
 * Habilidades: FRECUENCIA (ofertas del rol que mencionan la entidad), hasta SKILLS_STORED_PER_TYPE de cada tipo con
 * al menos SKILL_MIN_OFFERS ofertas (las tarjetas muestran SKILLS_PER_TYPE; el panel, todas); solo entidades activas y sin las asociaciones de entity_association_exclusions
 * (IndicatorScope::associationsSql). Las metodologías, además, solo si EntityTextMatcher confirma la mención en el
 * texto de la oferta: los scrapers "ByMethodologies" asocian cada resultado de la búsqueda (Arbeitnow devuelve las
 * mismas ofertas para cualquier búsqueda y les asocia las 19 metodologías) y entities:exclude-associations no las
 * había revisado nunca.
 */
final class RoleFacts
{
    public const INDICATOR = 'roles';

    /** Títulos por rol, portal y país (panel de detalle). */
    public const TITLES_INDICATOR = 'roles_titulos';

    /** role_id de los títulos TI sin rol del catálogo. */
    public const NO_ROLE = 0;

    /** Habilidades por rol y tipo en las tarjetas (3 por tipo, o 5 con el filtro de tipo). */
    public const SKILLS_PER_TYPE = 5;

    /** Habilidades guardadas por rol y tipo (el panel de detalle las muestra todas). */
    public const SKILLS_STORED_PER_TYPE = 40;

    /** Ofertas mínimas del rol que deben mencionar una entidad para mostrarla. */
    public const SKILL_MIN_OFFERS = 5;

    /** Avisos distintos con nivel en el título necesarios para mostrar el "nivel más pedido". */
    public const LEVEL_MIN_POSTINGS = 5;

    /** Pivote => tipo de entidad (market_entities.entity_type), en el orden en que se muestran. */
    public const SKILL_PIVOTS = [
        'language_job' => 'language',
        'technology_job' => 'technology',
        'methodology_job' => 'methodology',
        'certification_job' => 'certification',
    ];

    /** Cobertura mínima (% de ofertas TI con rol) para mostrar la variación con datos completos. */
    public const VARIATION_MIN_COVERAGE = 90;

    public static function refresh(int $year, string $period): array
    {
        if (! RoleAssignments::available()) {
            return ['roles' => 'faltan las tablas (migración 2026_12_02_000001)'];
        }

        // Mapas de títulos TI (staging) y de roles (≈ 90 000 claves) más los títulos del semestre: ≈ 100-200 MB. Como
        // ApplyStagingCommand y ClassifyHistoryCommand, se sube el límite si es menor (sin tocar php.ini ni .env).
        $limit = (int) ini_get('memory_limit');   // "128M" → 128; "-1" → -1
        if ($limit > 0 && $limit < 512 && stripos((string) ini_get('memory_limit'), 'G') === false) {
            ini_set('memory_limit', '512M');
        }
        [$rows, $titles] = self::scan($year, $period);

        return [
            'roles' => IndicatorFacts::replaceRows(self::INDICATOR, $year, $period, $rows),
            'titulos' => IndicatorFacts::replaceRows(self::TITLES_INDICATOR, $year, $period, self::titleRows($titles)),
        ];
    }

    /** Filas del semestre (sin guardar). */
    public static function compute(int $year, string $period): array
    {
        return self::scan($year, $period)[0];
    }

    /**
     * Un recorrido de las ofertas TI del semestre: [filas de "roles", títulos]. Títulos:
     * rol => título en minúsculas => [título visto, ["portal|país" => ofertas]].
     */
    private static function scan(int $year, string $period): array
    {
        $map = RoleAssignments::map();
        $titles = [];
        [$from, $to] = CareerRankingFacts::range($year, $period);
        $counts = [];      // "rol|nivel|país" => n
        $offerRole = [];   // oferta => rol
        $postings = [];    // "rol|nivel" => [clave del título|empresa => true]
        $ti = 0;

        TiTitles::usesStaging();   // carga los mapas del staging antes de abrir la lectura sin búfer
        $pdo = DB::connection()->getPdo();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $st = $pdo->prepare("SELECT id, title, title_key, ti_status, country, company, source FROM job_offers
                WHERE published_at BETWEEN ? AND ? AND ti_status NOT IN ('no_ti', 'dudosa')"
                // misma vacante en varias regiones o fuentes: cuenta una vez (job-offers:mark-duplicates)
                . (\Illuminate\Support\Facades\Schema::hasColumn('job_offers', 'duplicate_of_id') ? ' AND duplicate_of_id IS NULL' : ''));
            $st->execute([$from, $to]);
            while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                $key = TiTitles::key($r['title_key'], $r['title']);
                if (! TiTitles::isTi((int) $r['id'], $r['ti_status'], $key)) {
                    continue;
                }
                $ti++;
                $match = RoleAssignments::match($map, $key, $r['title'], (int) $r['id']);

                $shown = trim((string) preg_replace('/\s+/u', ' ', (string) $r['title']));
                $lower = mb_strtolower($shown);
                $slot = &$titles[$match[0] ?? self::NO_ROLE][$lower];
                $slot ??= [mb_substr($shown, 0, 255), []];
                $where = trim((string) $r['source']) . '|' . trim((string) $r['country']);
                $slot[1][$where] = ($slot[1][$where] ?? 0) + 1;
                unset($slot);

                if ($match === null) {
                    continue;
                }
                [$role, $level] = $match;
                $k = $role . '|' . $level . '|' . ($r['country'] ?? '');
                $counts[$k] = ($counts[$k] ?? 0) + 1;
                $offerRole[(int) $r['id']] = $role;
                $postings[$role . '|' . $level][$key . '|' . mb_strtolower(trim((string) $r['company']))] = true;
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
        foreach ($postings as $k => $set) {
            [$role, $level] = explode('|', $k, 2);
            $rows[] = self::row(['source' => 'nivel', 'role_id' => (int) $role, 'seniority' => $level, 'n' => count($set)]);
        }
        foreach (self::skills($offerRole) as $role => $skills) {
            foreach ($skills as $entityId => [$type, $name, $n]) {
                $rows[] = self::row(['source' => 'habilidad', 'role_id' => $role, 'seniority' => $type, 'company' => mb_substr($name, 0, 255), 'n' => $n, 'n2' => $entityId]);
            }
        }
        $rows[] = self::row(['source' => 'total', 'n' => $ti, 'n2' => count($offerRole)]);

        return [$rows, $titles];
    }

    /** Filas de "roles_titulos" (generador: se insertan en bloques). */
    private static function titleRows(array $titles): \Generator
    {
        foreach ($titles as $role => $list) {
            foreach ($list as [$title, $where]) {
                foreach ($where as $k => $n) {
                    [$portal, $country] = explode('|', $k, 2);
                    yield ['source' => 'titulo', 'role_id' => (int) $role, 'company' => $title, 'region' => $portal !== '' ? mb_substr($portal, 0, 100) : null,
                        'country' => $country !== '' ? mb_substr($country, 0, 150) : null, 'n' => $n];
                }
            }
        }
    }

    /** Las entidades más frecuentes por rol y tipo: [rol => [entidad => [tipo, nombre, ofertas]]]. */
    private static function skills(array $offerRole): array
    {
        $byRole = [];   // rol => entidad => ofertas
        $typeOf = [];   // entidad => tipo
        $matcher = null;
        foreach (array_chunk(array_keys($offerRole), 2000) as $chunk) {
            $in = implode(',', $chunk);
            foreach (self::SKILL_PIVOTS as $pivot => $type) {
                $pairs = DB::select("SELECT DISTINCT p.job_offer_id, p.market_entity_id FROM {$pivot} p WHERE p.job_offer_id IN ({$in})"
                    . ' AND p.market_entity_id IS NOT NULL' . IndicatorScope::associationsSql($pivot, 'p'));
                if ($type === 'methodology' && $pairs) {
                    $pairs = self::confirmedInText($pairs, $matcher ??= EntityTextMatcher::for('methodology'));
                }
                foreach ($pairs as $r) {
                    $e = (int) $r->market_entity_id;
                    $role = $offerRole[(int) $r->job_offer_id];
                    $byRole[$role][$e] = ($byRole[$role][$e] ?? 0) + 1;
                    $typeOf[$e] = $type;
                }
            }
        }

        $top = [];
        foreach ($byRole as $role => $entities) {
            arsort($entities);
            $perType = [];
            foreach ($entities as $e => $n) {
                if ($n < self::SKILL_MIN_OFFERS) {
                    break;   // ordenadas de mayor a menor
                }
                $t = $typeOf[$e];
                if (($perType[$t] ?? 0) < self::SKILLS_STORED_PER_TYPE) {
                    $perType[$t] = ($perType[$t] ?? 0) + 1;
                    $top[$role][$e] = $n;
                }
            }
        }
        $ids = [];
        foreach ($top as $entities) {
            $ids += array_fill_keys(array_keys($entities), true);
        }
        $ids = array_keys($ids);
        $names = $ids ? DB::table('market_entities')->whereIn('id', $ids)->pluck('name', 'id')->all() : [];
        $out = [];
        foreach ($top as $role => $entities) {
            foreach ($entities as $e => $n) {
                $out[$role][$e] = [$typeOf[$e], (string) ($names[$e] ?? $e), $n];
            }
        }

        return $out;
    }

    /** Pares (oferta, metodología) cuya mención confirma el matcher en título + descripción + requisitos + habilidades. */
    private static function confirmedInText(array $pairs, EntityTextMatcher $matcher): array
    {
        $ids = array_values(array_unique(array_map(fn ($r) => (int) $r->job_offer_id, $pairs)));
        $text = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (DB::table('job_offers')->whereIn('id', $chunk)->get(['id', 'title', 'description', 'requirements', 'skills']) as $o) {
                $text[(int) $o->id] = [(string) $o->title, implode("\n", array_filter([$o->description, $o->requirements, $o->skills]))];
            }
        }

        return array_values(array_filter($pairs, function ($r) use ($matcher, $text) {
            $e = (int) $r->market_entity_id;
            [$title, $body] = $text[(int) $r->job_offer_id] ?? ['', ''];

            return $matcher->has($e) && $matcher->confirms($e, $title, $body);
        }));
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
     * ¿Datos preliminares? Mientras el rol no esté asignado a todo el histórico (scope "validacion", o cobertura del
     * semestre por debajo de VARIATION_MIN_COVERAGE). Entonces no se muestra la variación: con una muestra, un
     * título con muchas ofertas mueve demasiado a su rol.
     */
    public static function preliminary(float ...$coverages): bool
    {
        if (RoleAssignments::scope() !== 'todo') {
            return true;
        }
        foreach ($coverages as $c) {
            if ($c < self::VARIATION_MIN_COVERAGE) {
                return true;
            }
        }

        return false;
    }

    /**
     * Datos de la página: roles con ofertas (con carrera, nivel más pedido, habilidades por tipo y variación frente
     * al semestre anterior) y totales.
     */
    public static function page(int $year, string $period): array
    {
        $rows = self::rows($year, $period);
        [$py, $pp] = $period === 's1' ? [$year - 1, 's2'] : [$year, 's1'];
        $prevReady = IndicatorFacts::ready(self::INDICATOR, $py, $pp);
        $prev = $prevReady ? self::rows($py, $pp) : [];

        $sum = function (array $rows): array {
            $by = ['roles' => [], 'levels' => [], 'postings' => [], 'skills' => [], 'ti' => 0, 'assigned' => 0];
            foreach ($rows as $r) {
                $id = $r['role_id'];
                if ($r['source'] === 'total') {
                    $by['ti'] = (int) $r['n'];
                    $by['assigned'] = (int) $r['n2'];
                } elseif ($r['source'] === 'rol') {
                    $by['roles'][$id] = ($by['roles'][$id] ?? 0) + (int) $r['n'];
                    $by['levels'][$id][$r['seniority']] = ($by['levels'][$id][$r['seniority']] ?? 0) + (int) $r['n'];
                } elseif ($r['source'] === 'nivel') {
                    $by['postings'][$id][$r['seniority']] = (int) $r['n'];
                } elseif ($r['source'] === 'habilidad') {
                    $by['skills'][$id][] = ['type' => (string) ($r['seniority'] ?? 'technology'), 'name' => (string) $r['company'], 'n' => (int) $r['n']];
                }
            }
            $by['coverage'] = $by['ti'] ? round($by['assigned'] / $by['ti'] * 100, 1) : 0.0;

            return $by;
        };
        $now = $sum($rows);
        $before = $sum($prev);
        $totalNow = array_sum($now['roles']);
        $totalBefore = array_sum($before['roles']);
        $preliminary = self::preliminary($now['coverage'], $before['coverage']);

        $careers = DB::table('careers')->pluck('name', 'id')->all();
        $roles = DB::table('job_roles')->where('active', true)->whereIn('id', array_keys($now['roles']) ?: [0])->get()->keyBy('id');
        $out = [];
        foreach ($now['roles'] as $id => $n) {
            $role = $roles[$id] ?? null;
            if (! $role) {
                continue;
            }
            // Nivel más pedido: moda entre los avisos distintos (título + empresa) cuyo título indica el nivel ("sin
            // dato" no cuenta). Sin filas "nivel" (precálculo anterior), por ofertas.
            $level = self::topLevel($now['postings'][$id] ?? $now['levels'][$id] ?? []);
            $skills = self::groupSkills($now['skills'][$id] ?? [], $n, self::SKILLS_PER_TYPE);

            // Variación de la PARTICIPACIÓN del rol (sus ofertas / ofertas con rol) frente al semestre anterior: no
            // depende de cuántas ofertas trae cada semestre (el actual puede estar en curso).
            $variation = null;
            if (! $preliminary && $prevReady && $totalBefore > 0 && $totalNow > 0 && ($before['roles'][$id] ?? 0) >= 20 && $n >= 20) {
                $variation = round((($n / $totalNow) / ($before['roles'][$id] / $totalBefore) - 1) * 100, 1);
            }
            $out[] = [
                'id' => (int) $id, 'slug' => $role->slug, 'name' => $role->name, 'family' => $role->family, 'kind' => $role->kind,
                'career_id' => $role->career_id ? (int) $role->career_id : null, 'career' => $careers[$role->career_id] ?? null,
                'career2_id' => $role->career2_id ? (int) $role->career2_id : null, 'career2' => $careers[$role->career2_id] ?? null,
                'description' => $role->description, 'status' => $role->status,
                'offers' => $n, 'share' => $totalNow ? round($n / $totalNow * 100, 1) : 0,
                ...$level,
                'skills' => (object) $skills,
                'variation' => $variation,
            ];
        }
        usort($out, fn ($a, $b) => $b['offers'] <=> $a['offers'] ?: strcmp($a['name'], $b['name']));

        return [
            'roles' => $out,
            'ti_offers' => $now['ti'],
            'assigned_offers' => $now['assigned'],
            'coverage_pct' => $now['coverage'],
            'preliminary' => $preliminary,
            'skill_min_offers' => self::SKILL_MIN_OFFERS,
            'level_min_postings' => self::LEVEL_MIN_POSTINGS,
            'previous' => ['year' => $py, 'period' => $pp, 'ready' => $prevReady],
        ];
    }

    /**
     * Nivel más pedido: moda entre los avisos distintos (título + empresa) cuyo título indica el nivel ("sin dato" no
     * cuenta); con menos de LEVEL_MIN_POSTINGS avisos no se afirma. $base: nivel => avisos (o ofertas).
     */
    public static function topLevel(array $base): array
    {
        $all = array_sum($base);
        unset($base['sin_dato']);
        arsort($base);
        $known = array_sum($base);
        $top = $known >= self::LEVEL_MIN_POSTINGS ? array_key_first($base) : null;

        return [
            'level' => $top !== null ? RoleAssignments::LEVELS[$top] ?? $top : null,
            'level_pct' => $top !== null && $known ? (int) round($base[$top] / $known * 100) : null,
            'level_known_pct' => $all ? (int) round($known / $all * 100) : 0,
            'level_postings' => $known,
        ];
    }

    /**
     * Habilidades por tipo, de mayor a menor, con su % de las $offers ofertas del rol; $limit por tipo (null = todas).
     *
     * @param  array<int, array{type:string, name:string, n:int}>  $skills
     */
    public static function groupSkills(array $skills, int $offers, ?int $limit = null): array
    {
        $out = [];
        foreach ($skills as $s) {
            $out[$s['type']][] = ['name' => $s['name'], 'n' => $s['n'], 'pct' => $offers ? round($s['n'] / $offers * 100, 1) : 0];
        }
        foreach ($out as &$list) {
            usort($list, fn ($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['name'], $b['name']));
            if ($limit !== null) {
                $list = array_slice($list, 0, $limit);
            }
        }
        unset($list);

        return $out;
    }
}
