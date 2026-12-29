<?php

namespace App\Services\Indicators\Facts;

use App\Services\Indicators\IndicatorFacts;
use App\Services\JobRoles\RoleAssignments;
use App\Services\JobRoles\TiTitles;
use App\Services\Requirements\RequirementCoverage;
use App\Services\Requirements\RequirementLevels;
use App\Services\Requirements\RequirementSample;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;

/**
 * Precálculo del indicador "Requisitos y funciones" (05_requisitos_funciones_propuesta.md §4-5) en
 * requirement_indicator_period, por semestre (fecha de publicación), rol (0 = todos) y ámbito (todos, pe, latam, resto).
 *
 * Base: ofertas con extracción (texto completo, una por vacante, tope por rol y semestre; RequirementSample). Filas:
 *   - base:        ofertas (n_base = con texto completo), vacantes (todas las vacantes TI del rol, con o sin texto),
 *                  lang:xx (idioma original de la oferta)
 *   - requisito:   type tecnologia | conocimiento | certificacion | dominio | otro | blando | idioma; key = nombre
 *   - funcion:     key = función
 *   - experiencia: key = tramo de años mínimos (0-1, 2-3, 4-5, 6+, no indica)
 *   - formacion:   type nivel | area
 *   - idioma:      key = "Idioma · nivel"
 * n_required / n_desirable = ofertas que lo piden como obligatorio / deseable; n_base = ofertas con texto del grupo.
 *
 * Las frases se agrupan por elemento del catálogo (requirements:catalog; item_id y nombre del elemento, una vez por
 * oferta; los descartados no cuentan) y, si aún no tienen elemento, por alias_hash con su variante más frecuente.
 * Para no guardar la cola larga: por grupo se guardan las pedidas en ≥ 2 ofertas y, si son menos, las 30 primeras.
 * base:source:xx guarda la mezcla de portales (comparabilidad de la variación entre semestres).
 */
final class RequirementFacts
{
    public const TABLE = 'requirement_indicator_period';
    public const INDICATOR = 'requisitos';
    public const SCOPES = ['todos', 'pe', 'latam', 'resto'];
    private const KEEP_TOP = 30;
    private const MIN_OFFERS = 2;

    public static function available(): bool
    {
        return Schema::hasTable(self::TABLE) && Schema::hasTable('job_offer_extractions');
    }

    public static function refresh(int $year, string $period): array
    {
        if (! self::available()) {
            return ['omitido' => 'faltan las tablas de requisitos'];
        }
        $t = microtime(true);
        ini_set('memory_limit', '2048M');
        [$from, $to] = CareerRankingFacts::range($year, $period);

        // Extracciones de ofertas publicadas en el semestre (criterio común: IndicatorScope)
        $offers = [];   // id => [role_id, scope]
        foreach (\App\Services\Indicators\IndicatorScope::offers(DB::table('job_offer_extractions as e')->join('job_offers as o', 'o.id', '=', 'e.job_offer_id'), 'o')
            ->whereBetween('o.published_at', [$from, $to])->where('e.sufficient', 1)
            ->where('e.prompt_version', \App\Services\Requirements\RequirementExtractor::VERSION)
            ->select('e.job_offer_id', 'e.role_id', 'e.lang', 'e.years_min', 'e.years_required', 'e.education_level', 'e.education_area',
                'e.education_required', 'o.country', 'o.source')->orderBy('e.job_offer_id')->cursor() as $e) {
            $offers[(int) $e->job_offer_id] = [(int) ($e->role_id ?? 0), RequirementSample::scope($e->country), $e];
        }

        // Rol vigente de cada oferta (I+D pudo fusionar o descartar el que tenía al leerse) y nivel del puesto
        $levels = [];        // id => junior | semi_senior | senior | no_indica
        $levelBase = [];     // "rol|ámbito|nivel" => n
        $levelAcc = [];      // "rol|ámbito|nivel|clase|tipo" => [clave => n]
        foreach (RequirementLevels::roles(array_keys($offers)) as $id => [$role, $titleLevel]) {
            $offers[$id][0] = $role ?? 0;
            $years = $offers[$id][2]->years_min;
            $levels[$id] = RequirementLevels::of($years === null ? null : (int) $years, $titleLevel);
        }

        $acc = [];        // "role|scope|class|type|key" => [req, des]
        $labels = [];     // alias_hash => [texto => n]
        $base = [];       // "role|scope" => n
        $add = function (int $role, string $scope, string $class, ?string $type, string $key, ?bool $required) use (&$acc) {
            foreach (array_unique([$role, 0]) as $r) {
                foreach (array_unique([$scope, 'todos']) as $s) {
                    $k = "{$r}|{$s}|{$class}|" . ($type ?? '') . "|{$key}";
                    $acc[$k] ??= [0, 0];
                    $acc[$k][$required === false ? 1 : 0]++;
                }
            }
        };
        foreach ($offers as $id => [$role, $scope, $e]) {
            foreach (array_unique([$role, 0]) as $r) {
                foreach (array_unique([$scope, 'todos']) as $s) {
                    $base["{$r}|{$s}"] = ($base["{$r}|{$s}"] ?? 0) + 1;
                    $levelBase["{$r}|{$s}|{$levels[$id]}"] = ($levelBase["{$r}|{$s}|{$levels[$id]}"] ?? 0) + 1;
                }
            }
            $add($role, $scope, 'base', 'lang', (string) ($e->lang ?: 'otro'), true);
            $add($role, $scope, 'base', 'source', (string) ($e->source ?: 'otro'), true);
            $y = $e->years_min;
            $tramo = $y === null ? 'no indica' : ($y <= 1 ? '0-1' : ($y <= 3 ? '2-3' : ($y <= 5 ? '4-5' : '6+')));
            $add($role, $scope, 'experiencia', 'anios', $tramo, $y === null ? true : (bool) ($e->years_required ?? true));
            $add($role, $scope, 'formacion', 'nivel', (string) ($e->education_level ?: 'no indica'), $e->education_level ? (bool) ($e->education_required ?? true) : true);
            if ($e->education_level) {
                $add($role, $scope, 'formacion', 'area', (string) ($e->education_area ?: 'no_indica'), (bool) ($e->education_required ?? true));
            }
        }

        // Catálogo (requirements:catalog): alias → elemento; los descartados no cuentan
        $catalog = self::catalog();
        // Frases (una vez por oferta y elemento del catálogo, o por frase si aún no tiene elemento)
        foreach (array_chunk(array_keys($offers), 2000) as $ids) {
            $seen = [];
            foreach (DB::table('job_offer_requirements')->whereIn('job_offer_id', $ids)
                ->get(['job_offer_id', 'class', 'type', 'text', 'alias_hash', 'required', 'level']) as $q) {
                [$role, $scope] = $offers[(int) $q->job_offer_id];
                $item = $catalog[$q->alias_hash] ?? null;
                if ($item && $item[2] === 'descartado') {
                    continue;
                }
                $type = $q->class === 'funcion' ? null : ($item[1] ?? $q->type);
                $key = $item ? 'i' . $item[0] : 'h' . $q->alias_hash;
                $k = $q->job_offer_id . '|' . $q->class . '|' . $key;
                if (isset($seen[$k])) {
                    continue;
                }
                $seen[$k] = true;
                if (! $item) {
                    $labels[$key][$q->text] = ($labels[$key][$q->text] ?? 0) + 1;
                }
                $required = $q->required === null ? true : (bool) $q->required;
                $add($role, $scope, $q->class === 'funcion' ? 'funcion' : 'requisito', $type, $key, $required);
                if ($q->class === 'funcion' || in_array($type, [...self::TECH_TYPES, 'blando', 'idioma'], true)) {
                    foreach (array_unique([$role, 0]) as $r) {
                        foreach (array_unique([$scope, 'todos']) as $s) {
                            $g = "{$r}|{$s}|{$levels[$q->job_offer_id]}|{$q->class}|" . ($type ?? '');
                            $levelAcc[$g][$key] = ($levelAcc[$g][$key] ?? 0) + 1;
                        }
                    }
                }
                if ($q->type === 'idioma') {
                    $add($role, $scope, 'idioma', 'nivel', $q->text . ' · ' . ($q->level ?: 'sin_nivel'), $required);
                }
            }
        }
        // Total de vacantes TI del rol en el semestre (con o sin texto): denominador de la barra de muestra
        foreach (self::vacancies($from, $to) as $k => $n) {
            [$r, $s] = explode('|', $k);
            $acc["{$r}|{$s}|base|vacantes|vacantes"] = [$n, 0];
        }

        // Nombre visible: el del elemento del catálogo o, sin elemento, la variante más frecuente de la frase
        $name = [];
        foreach ($labels as $key => $variants) {
            arsort($variants);
            $name[$key] = (string) array_key_first($variants);
        }
        $itemNames = DB::table('requirement_items')->pluck('name', 'id')->all();

        // Poda: por (rol, ámbito, clase, tipo), las pedidas en ≥ 2 ofertas o, si son menos, las 30 primeras
        $groups = [];
        foreach ($acc as $k => [$req, $des]) {
            [$r, $s, $class, $type, $key] = explode('|', $k, 5);
            $groups["{$r}|{$s}|{$class}|{$type}"][$key] = [$req, $des];
        }
        $now = now()->toDateTimeString();
        $rows = [];
        foreach ($groups as $g => $items) {
            [$r, $s, $class, $type] = explode('|', $g);
            uasort($items, fn ($a, $b) => ($b[0] + $b[1]) <=> ($a[0] + $a[1]));
            $i = 0;
            foreach ($items as $key => [$req, $des]) {
                $phrase = in_array($class, ['requisito', 'funcion'], true);
                if ($phrase && $i >= self::KEEP_TOP && $req + $des < self::MIN_OFFERS) {
                    break;
                }
                $i++;
                $itemId = $phrase && str_starts_with((string) $key, 'i') ? (int) substr((string) $key, 1) : null;
                $rows[] = ['year' => $year, 'period' => $period, 'role_id' => (int) $r, 'scope' => $s, 'class' => $class,
                    'type' => $type !== '' ? $type : null, 'item_id' => $itemId,
                    'key' => mb_substr($phrase ? ($itemId ? ($itemNames[$itemId] ?? $key) : ($name[$key] ?? $key)) : (string) $key, 0, 200),
                    'n_required' => $req, 'n_desirable' => $des, 'n_base' => $base["{$r}|{$s}"] ?? 0, 'calculated_at' => $now];
            }
        }
        foreach ($base as $k => $n) {
            [$r, $s] = explode('|', $k);
            $rows[] = ['year' => $year, 'period' => $period, 'role_id' => (int) $r, 'scope' => $s, 'class' => 'base', 'type' => 'ofertas',
                'item_id' => null, 'key' => 'ofertas', 'n_required' => $n, 'n_desirable' => 0, 'n_base' => $n, 'calculated_at' => $now];
        }

        DB::transaction(function () use ($year, $period, $rows) {
            DB::table(self::TABLE)->where('year', $year)->where('period', $period)->delete();
            foreach (array_chunk($rows, 1000) as $c) {
                DB::table(self::TABLE)->insert($c);
            }
        });
        RequirementLevels::save($year, $period, $levelBase, $levelAcc, function (string $key) use ($itemNames, $name) {
            $id = str_starts_with($key, 'i') ? (int) substr($key, 1) : null;

            return [$id, $id ? ($itemNames[$id] ?? $key) : ($name[$key] ?? $key)];
        });
        IndicatorFacts::logRun(self::INDICATOR, $year, $period, count($rows), $t, $now);

        return ['ofertas' => count($offers), 'filas' => count($rows), 's' => round(microtime(true) - $t, 1)];
    }

    /**
     * Alias del catálogo con elemento: alias_hash => [item_id, tipo del elemento, estado].
     *
     * @return array<string, array{0: int, 1: string, 2: string}>
     */
    private static function catalog(): array
    {
        if (! Schema::hasTable('requirement_item_aliases')) {
            return [];
        }
        $out = [];
        foreach (DB::table('requirement_item_aliases as a')->join('requirement_items as i', 'i.id', '=', 'a.item_id')
            ->get(['a.alias_hash', 'i.id', 'i.type', 'i.status']) as $r) {
            $out[$r->alias_hash] = [(int) $r->id, $r->type, $r->status];
        }

        return $out;
    }

    /**
     * Vacantes TI con rol del semestre por rol y ámbito (una por vacancy_key), con o sin texto.
     *
     * @return array<string, int> "rol|ámbito" => n
     */
    private static function vacancies(string $from, string $to): array
    {
        $map = RoleAssignments::map();
        TiTitles::usesStaging();
        $seen = [];
        $out = [];
        $pdo = DB::connection()->getPdo();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $st = $pdo->prepare("SELECT id, title, title_key, ti_status, country, vacancy_key FROM job_offers
                WHERE published_at BETWEEN ? AND ? AND ti_status NOT IN ('no_ti', 'dudosa') AND duplicate_of_id IS NULL");
            $st->execute([$from, $to]);
            while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                $key = TiTitles::key($r['title_key'], $r['title']);
                if (! TiTitles::isTi((int) $r['id'], $r['ti_status'], $key) || ($m = RoleAssignments::match($map, $key, $r['title'], (int) $r['id'])) === null) {
                    continue;
                }
                $v = $m[0] . '|' . ($r['vacancy_key'] ?: 'id' . $r['id']);
                if (isset($seen[$v])) {
                    continue;
                }
                $seen[$v] = true;
                $scope = RequirementSample::scope($r['country']);
                foreach ([$m[0], 0] as $role) {
                    foreach ([$scope, 'todos'] as $s) {
                        $out["{$role}|{$s}"] = ($out["{$role}|{$s}"] ?? 0) + 1;
                    }
                }
            }
            $st->closeCursor();
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }

        return $out;
    }

    /** Umbrales de la muestra (decisión del 2026-12-08): < 30 insuficiente, 30-99 pequeña, variación con ≥ 50 en ambos. */
    public const MIN_SAMPLE = 30;
    public const SMALL_SAMPLE = 100;
    public const MIN_VARIATION = 50;
    /** Variación solo si la mezcla de portales y de idiomas de los dos semestres coincide al menos en estas fracciones. */
    public const MIN_SOURCE_OVERLAP = 0.70;
    public const MIN_LANG_OVERLAP = 0.80;
    /** Ranking de requisitos técnicos. */
    public const TECH_TYPES = ['tecnologia', 'conocimiento', 'certificacion'];

    /**
     * Datos de la página para un semestre, ámbito y conjunto de roles ([] = todos los roles; varios = suma de los roles
     * de una carrera: cada oferta tiene un solo rol, así que las cuentas se suman sin repetir ofertas).
     * Rankings separados: técnicos (tecnología, conocimiento, certificación), habilidades blandas, idiomas, sector u
     * otros y funciones; cada uno con su variación frente al semestre anterior cuando es comparable.
     */
    public static function page(int $year, string $period, string $scope, array $roleIds): array
    {
        $cur = self::aggregate($year, $period, $scope, $roleIds);
        [$py, $pp] = $period === 's1' ? [$year - 1, 's2'] : [$year, 's1'];
        $prev = self::aggregate($py, $pp, $scope, $roleIds);
        $n = $cur['n'];
        $mix = self::comparability($cur, $prev, "{$year}-{$period}", "{$py}-{$pp}");
        $sizeOk = $n >= self::MIN_VARIATION && $prev['n'] >= self::MIN_VARIATION;
        $variation = $sizeOk && $mix['comparable'];
        $reason = ! $sizeOk
            ? 'Variación oculta: hacen falta ' . self::MIN_VARIATION . " o más ofertas con texto en ambos semestres (hay {$n} y {$prev['n']})."
            : ($mix['comparable'] ? null : $mix['reason']);
        $pct = fn (int $x, int $base) => $base > 0 ? round(100 * $x / $base, 1) : 0.0;

        // Ranking de un grupo: [clase|tipo|clave => [req, des]] filtrado por tipos, con variación
        $rank = function (string $class, ?array $types, int $perType) use ($cur, $prev, $n, $pct, $variation) {
            $rows = [];
            foreach ($cur[$class] as $k => $r) {
                [$type, $key] = explode('|', $k, 2);
                if ($types !== null && ! in_array($type, $types, true)) {
                    continue;
                }
                $p = $pct($r[0] + $r[1], $n);
                $old = $prev[$class][$k] ?? null;
                $rows[] = ['key' => $key, 'type' => $type, 'item_id' => $cur['ids']["{$class}|{$k}"] ?? null, 'req' => $r[0], 'des' => $r[1],
                    'pct' => $p, 'pct_req' => $pct($r[0], $n), 'pct_des' => $pct($r[1], $n),
                    'variation' => $variation ? round($p - ($old ? $pct($old[0] + $old[1], $prev['n']) : 0), 1) : null];
            }
            usort($rows, fn ($a, $b) => ($b['req'] + $b['des']) <=> ($a['req'] + $a['des']));
            $byType = [];

            return array_values(array_filter($rows, function ($r) use (&$byType, $perType) {
                $byType[$r['type']] = ($byType[$r['type']] ?? 0) + 1;

                return $byType[$r['type']] <= $perType;
            }));
        };

        $list = fn (array $items, int $limit) => array_slice(array_map(fn ($k, $r) => ['key' => (string) $k, 'req' => $r[0], 'des' => $r[1],
            'pct' => $pct($r[0] + $r[1], $n), 'pct_req' => $pct($r[0], $n), 'pct_des' => $pct($r[1], $n)], array_keys($items), $items), 0, $limit);
        $sort = function (array $items) {
            uasort($items, fn ($a, $b) => ($b[0] + $b[1]) <=> ($a[0] + $a[1]));

            return $items;
        };
        $order = fn (array $items, array $keys) => array_replace(array_intersect_key(array_flip($keys), $items), $items);

        return [
            'n' => $n,
            'vacancies' => $cur['vacantes'],
            'coverage_pct' => $pct($n, $cur['vacantes']),
            'scopes' => $scope === 'todos' ? $cur['scopes'] : null,
            'langs' => $list($sort($cur['lang']), 8),
            'sources' => $list($sort($cur['source']), 8),
            'sample' => $n < self::MIN_SAMPLE ? 'insuficiente' : ($n < self::SMALL_SAMPLE ? 'pequena' : 'ok'),
            'variation' => $variation,
            'variation_reason' => $reason,
            'mix' => $mix,
            'previous' => ['year' => $py, 'period' => $pp, 'n' => $prev['n']],
            'technical' => $rank('requisito', self::TECH_TYPES, 40),
            'soft' => $rank('requisito', ['blando'], 30),
            'language_req' => $rank('requisito', ['idioma'], 15),
            'domain' => $rank('requisito', ['dominio', 'otro'], 15),
            'functions' => $rank('funcion', null, 40),
            'experience' => $list($order($cur['experiencia'], ['0-1', '2-3', '4-5', '6+', 'no indica']), 10),
            'education' => $list($order($cur['nivel'], ['tecnico', 'universitario', 'posgrado', 'no indica']), 10),
            'education_area' => $list($sort($cur['area']), 10),
            'languages' => $list($sort($cur['idioma']), 15),
            'coverage' => self::coverage(array_merge($rank('requisito', self::TECH_TYPES, PHP_INT_MAX), $rank('funcion', null, PHP_INT_MAX))),
            'levels' => RequirementLevels::page($year, $period, $scope, $roleIds),
        ];
    }

    /** Demanda mínima para aparecer en la matriz: por debajo, un requisito es demasiado raro para decidir. */
    private const MATRIX_MIN = 1.0;

    /**
     * Requisitos técnicos y funciones del filtro con su cobertura de ISIL (pestañas "Sin match ISIL" y "Matriz de
     * oportunidad"). "pending": los de alta demanda que aún no se evalúan (la página lo avisa).
     */
    private static function coverage(array $rows): array
    {
        $rows = array_values(array_filter($rows, fn ($r) => $r['item_id'] && $r['pct'] >= self::MATRIX_MIN && $r['req'] + $r['des'] >= 2));
        $of = RequirementCoverage::of(array_column($rows, 'item_id'));
        $languages = RequirementCoverage::languageKeys();
        $items = [];
        $pending = 0;
        foreach ($rows as $r) {
            if (! isset($of[$r['item_id']])) {
                $pending += $r['pct'] >= RequirementCoverage::DEMAND && ! isset($languages[\App\Services\Requirements\RequirementCatalog::key($r['key'])]) ? 1 : 0;

                continue;
            }
            $items[] = ['key' => $r['key'], 'class' => $r['type'] === '' ? 'funcion' : 'requisito', 'type' => $r['type'], 'item_id' => $r['item_id'],
                'n' => $r['req'] + $r['des'], 'pct' => $r['pct']] + $of[$r['item_id']];
        }
        usort($items, fn ($a, $b) => $b['n'] <=> $a['n']);

        return ['available' => RequirementCoverage::available(), 'threshold' => RequirementCoverage::DEMAND, 'pending' => $pending, 'items' => $items];
    }

    /**
     * ¿Se pueden comparar los dos semestres? Coincidencia de la mezcla de portales y de idiomas del aviso (suma de los
     * mínimos de las proporciones: 1 = misma mezcla, 0 = nada en común).
     */
    public static function comparability(array $cur, array $prev, string $curLabel, string $prevLabel): array
    {
        $share = function (array $bucket): array {
            $tot = array_sum(array_map(fn ($r) => $r[0], $bucket));

            return $tot > 0 ? array_map(fn ($r) => $r[0] / $tot, $bucket) : [];
        };
        $overlap = function (array $a, array $b): ?float {
            if (! $a || ! $b) {
                return null;
            }
            $s = 0.0;
            foreach ($a as $k => $v) {
                $s += min($v, $b[$k] ?? 0.0);
            }

            return round($s, 2);
        };
        [$sc, $sp, $lc, $lp] = [$share($cur['source']), $share($prev['source']), $share($cur['lang']), $share($prev['lang'])];
        $so = $overlap($sc, $sp);
        $lo = $overlap($lc, $lp);
        $top = function (array $sh, array $names = []) {
            arsort($sh);

            return implode(', ', array_map(fn ($k, $v) => ($names[$k] ?? $k) . ' ' . round(100 * $v) . ' %', array_keys(array_slice($sh, 0, 3, true)), array_slice($sh, 0, 3, true)));
        };
        $langNames = ['es' => 'español', 'en' => 'inglés', 'de' => 'alemán', 'pt' => 'portugués', 'fr' => 'francés', 'it' => 'italiano', 'otro' => 'otros'];
        $why = [];
        if ($so !== null && $so < self::MIN_SOURCE_OVERLAP) {
            $why[] = "los portales cambiaron ({$prevLabel}: " . $top($sp) . "; {$curLabel}: " . $top($sc) . '; coinciden en ' . round(100 * $so) . ' %)';
        }
        if ($lo !== null && $lo < self::MIN_LANG_OVERLAP) {
            $why[] = "el idioma de los avisos cambió ({$prevLabel}: " . $top($lp, $langNames) . "; {$curLabel}: " . $top($lc, $langNames) . '; coinciden en ' . round(100 * $lo) . ' %)';
        }

        return [
            'comparable' => ! $why,
            'source_overlap' => $so,
            'lang_overlap' => $lo,
            'reason' => $why ? 'Variación oculta: los semestres no son comparables porque ' . implode(' y ', $why) . '.' : null,
        ];
    }

    /** Ofertas con texto por rol en el semestre (ámbito "todos"): para la lista de roles. */
    public static function roleCounts(int $year, string $period): array
    {
        return DB::table(self::TABLE)->where('year', $year)->where('period', $period)->where('scope', 'todos')
            ->where('class', 'base')->where('type', 'ofertas')->where('role_id', '>', 0)->pluck('n_base', 'role_id')->map(fn ($n) => (int) $n)->all();
    }

    private static function aggregate(int $year, string $period, string $scope, array $roleIds): array
    {
        $out = ['n' => 0, 'vacantes' => 0, 'scopes' => ['pe' => 0, 'latam' => 0, 'resto' => 0], 'lang' => [], 'source' => [], 'requisito' => [], 'funcion' => [],
            'experiencia' => [], 'nivel' => [], 'area' => [], 'idioma' => [], 'ids' => []];
        if (! self::available()) {
            return $out;
        }
        $q = DB::table(self::TABLE)->where('year', $year)->where('period', $period);
        $roleIds ? $q->whereIn('role_id', $roleIds) : $q->where('role_id', 0);
        foreach ((clone $q)->where('class', 'base')->where('type', 'ofertas')->get(['scope', 'n_base']) as $r) {
            if ($r->scope === $scope) {
                $out['n'] += (int) $r->n_base;
            }
            if (isset($out['scopes'][$r->scope])) {
                $out['scopes'][$r->scope] += (int) $r->n_base;
            }
        }
        $add = function (string $bucket, string $key, object $r) use (&$out) {
            $out[$bucket][$key] ??= [0, 0];
            $out[$bucket][$key][0] += (int) $r->n_required;
            $out[$bucket][$key][1] += (int) $r->n_desirable;
        };
        foreach ($q->where('scope', $scope)->get(['class', 'type', 'key', 'item_id', 'n_required', 'n_desirable']) as $r) {
            if ($r->item_id) {
                $out['ids'][$r->class . '|' . ($r->class === 'funcion' ? '' : $r->type) . '|' . $r->key] = (int) $r->item_id;
            }
            match (true) {
                $r->class === 'base' && $r->type === 'vacantes' => $out['vacantes'] += (int) $r->n_required,
                $r->class === 'base' && $r->type === 'lang' => $add('lang', $r->key, $r),
                $r->class === 'base' && $r->type === 'source' => $add('source', $r->key, $r),
                $r->class === 'requisito' => $add('requisito', $r->type . '|' . $r->key, $r),
                $r->class === 'funcion' => $add('funcion', '|' . $r->key, $r),
                $r->class === 'experiencia' => $add('experiencia', $r->key, $r),
                $r->class === 'formacion' && $r->type === 'nivel' => $add('nivel', $r->key, $r),
                $r->class === 'formacion' && $r->type === 'area' => $add('area', $r->key, $r),
                $r->class === 'idioma' => $add('idioma', $r->key, $r),
                default => null,
            };
        }

        return $out;
    }
}
