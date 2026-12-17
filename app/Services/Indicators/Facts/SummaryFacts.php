<?php

namespace App\Services\Indicators\Facts;

use App\Services\Indicators\IndicatorFacts;
use App\Services\Indicators\IndicatorScope;
use App\Services\JobRoles\ValidOffers;
use App\Services\Requirements\RequirementSample;
use App\Support\CountryNames;
use App\Support\CurrentSemester;
use App\Support\OfferText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Totalizador de /dashboard. Cuenta SOLO las ofertas confirmadas como TI (valid_ti_offers: ti_status = ti, sin
 * duplicate_of_id; sin cursos de academias, que se marcan no_ti), como Hallazgos por rol y VERA. Las dudosas y las que
 * faltan clasificar no cuentan: se informan aparte (offers.waiting). Se calcula en indicators:refresh-all (paso "resumen", el último) y la página solo lee dashboard_summaries.
 *
 * Alcances: 'actual' = semestre en curso por fecha de publicación; 'total' = todo el histórico.
 */
final class SummaryFacts
{
    public const TABLE = 'dashboard_summaries';

    public const SCOPES = ['actual', 'total'];

    /** Una bolsa está activa si entregó ofertas válidas en estos últimos días. */
    public const ACTIVE_DAYS = 30;

    private const TOP = 15;

    private const SOURCE_NAMES = ['reed' => 'Reed', 'usajobs' => 'USAJobs'];

    private const TREND_TYPES = ['article' => 'Artículos', 'report' => 'Informes', 'blog' => 'Blogs', 'study' => 'Estudios',
        'event' => 'Eventos', 'event report' => 'Eventos', 'event session' => 'Eventos', 'event summary' => 'Eventos',
        'event presentation' => 'Eventos', 'conference' => 'Eventos', 'conference session' => 'Eventos', 'conference report' => 'Eventos'];

    /** @return array<string, array>|null  alcance => datos; null si aún no se calculó */
    public static function read(): ?array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return null;
        }
        $out = [];
        foreach (DB::table(self::TABLE)->whereIn('scope', self::SCOPES)->get() as $r) {
            $out[$r->scope] = json_decode($r->payload, true);
        }

        return count($out) === count(self::SCOPES) ? $out : null;
    }

    public static function refresh(string $scope): array
    {
        $t = microtime(true);
        $data = self::build($scope);
        $now = CurrentSemester::now()->toDateTimeString();
        DB::table(self::TABLE)->updateOrInsert(['scope' => $scope], [
            'year' => $data['year'], 'period' => $data['period'],
            'payload' => json_encode($data, JSON_UNESCAPED_UNICODE), 'calculated_at' => $now,
        ]);
        if ($scope === 'actual') {
            IndicatorFacts::logRun('resumen', $data['year'], $data['period'], 1, $t);
        }

        return ['vacantes' => $data['offers']['total'], 'empresas' => $data['companies']['total'], 'paises' => $data['countries']['total'],
            'bolsas' => $data['sources']['total'], 'tendencias' => $data['trends']['total'], 'roles' => $data['roles']['total']];
    }

    public static function build(string $scope): array
    {
        return IndicatorScope::withConfirmedOnly(fn () => self::compute($scope));
    }

    private static function compute(string $scope): array
    {
        if (! in_array($scope, self::SCOPES, true)) {
            throw new \InvalidArgumentException("Alcance desconocido: {$scope}");
        }
        ['year' => $year, 'period' => $period] = CurrentSemester::current();
        $current = $scope === 'actual';
        $range = $current ? CurrentSemester::range($year, $period) : null;
        $roles = self::roles($current ? [[$year, $period]] : IndicatorFacts::periods());

        return [
            'scope' => $scope,
            'year' => $current ? $year : null,
            'period' => $current ? $period : null,
            'label' => $current ? CurrentSemester::label($period) . ' ' . $year : 'Todo el histórico',
            'calculated_at' => CurrentSemester::now()->format('d/m/Y H:i'),
            ...self::offers($range),
            'companies' => self::companies($range),
            'trends' => self::trends($current ? [$year, $period] : null),
            ...$roles,
        ];
    }

    /** Vacantes, bolsas, países y Perú/LatAm: una sola lectura de job_offers agrupada por bolsa y país. */
    private static function offers(?array $range): array
    {
        $q = IndicatorScope::offers(DB::table('job_offers as jo'), 'jo')
            ->selectRaw('jo.source, jo.country, COUNT(*) AS n, SUM(CHAR_LENGTH(COALESCE(jo.description, "")) >= ?) AS full_text,
                MAX(COALESCE(jo.created_at, jo.published_at)) AS last_at', [OfferText::FULL_MIN_CHARS])
            ->groupBy('jo.source', 'jo.country');
        if ($range) {
            $q->whereBetween('jo.published_at', $range);
        }

        // Dudosas o sin clasificar: no cuentan hasta que se confirmen
        $waiting = DB::table('job_offers as jo')->where('jo.ti_status', '<>', 'no_ti')->whereNull('jo.duplicate_of_id')
            ->when($range, fn ($w) => $w->whereBetween('jo.published_at', $range))
            ->whereRaw('NOT EXISTS (SELECT 1 FROM ' . ValidOffers::TABLE . ' v WHERE v.job_offer_id = jo.id)')->count();

        $total = $full = $unknown = 0;
        $sources = $countries = [];
        $scopes = ['pe' => 0, 'latam' => 0, 'resto' => 0];
        foreach ($q->get() as $r) {
            $n = (int) $r->n;
            $total += $n;
            $full += (int) $r->full_text;
            $s = $sources[$r->source] ?? ['n' => 0, 'full' => 0, 'last' => null];
            $sources[$r->source] = ['n' => $s['n'] + $n, 'full' => $s['full'] + (int) $r->full_text, 'last' => max($s['last'], $r->last_at)];
            $name = CountryNames::canonical($r->country);
            if ($name === null) {
                $unknown += $n;
            } else {
                $countries[$name] = ($countries[$name] ?? 0) + $n;
            }
            $scopes[RequirementSample::scope($name ?? $r->country)] += $n;
        }

        $since = CurrentSemester::now()->subDays(self::ACTIVE_DAYS)->toDateTimeString();
        $rows = [];
        foreach ($sources as $name => $s) {
            $rows[] = ['name' => self::SOURCE_NAMES[$name] ?? (string) $name, 'n' => $s['n'], 'pct' => self::pct($s['n'], $total),
                'full_pct' => self::pct($s['full'], $s['n']), 'last_at' => self::date($s['last']), 'active' => $s['last'] !== null && $s['last'] >= $since];
        }
        usort($rows, fn ($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['name'], $b['name']));
        $countryRows = self::ranked($countries, $total);

        return [
            'offers' => ['total' => $total, 'full_pct' => self::pct($full, $total), 'waiting' => $waiting,
                'last_at' => self::date($sources ? max(array_column($sources, 'last')) : null)],
            'sources' => ['total' => count($rows), 'active' => count(array_filter($rows, fn ($r) => $r['active'])), 'rows' => $rows],
            'countries' => ['total' => count($countries), 'unknown' => $unknown, 'unknown_pct' => self::pct($unknown, $total),
                'rows' => array_slice($countryRows, 0, self::TOP)],
            'region' => [
                'pe' => $scopes['pe'], 'pe_pct' => self::pct($scopes['pe'], $total),
                'latam' => $scopes['pe'] + $scopes['latam'], 'latam_pct' => self::pct($scopes['pe'] + $scopes['latam'], $total),
                'rest' => $scopes['resto'], 'rest_pct' => self::pct($scopes['resto'], $total),
                'rows' => array_values(array_slice(array_filter($countryRows, fn ($r) => RequirementSample::scope($r['name']) !== 'resto'), 0, 25)),
            ],
        ];
    }

    /** Empresas distintas (UPPER(TRIM(empresa))) de las vacantes válidas, también las de región desconocida. */
    private static function companies(?array $range): array
    {
        $rows = CompanyFacts::rankingLive($range);
        $total = DB::query()->fromSub(clone $rows, 'c')->selectRaw('COUNT(*) AS companies, SUM(total_vacancies) AS offers')->first();

        return ['total' => (int) $total->companies, 'offers' => (int) $total->offers,
            'rows' => $rows->limit(self::TOP)->get()->map(fn ($r) => ['name' => $r->company, 'n' => (int) $r->total_vacancies,
                'pct' => self::pct((int) $r->total_vacancies, (int) $total->offers)])->all()];
    }

    /**
     * Tendencias relevantes: publicaciones distintas (URL) vinculadas a una tecnología, lenguaje, certificación o
     * metodología activa, sin las marcadas "ruido" (si ese filtro está activado, como en los rankings).
     */
    private static function trends(?array $semester): array
    {
        $base = fn () => IndicatorScope::trends(DB::table('entity_trends as et'), 'et')
            ->join('market_entities as me', fn ($j) => $j->on('me.id', '=', 'et.market_entity_id')->where('me.is_active', 1))
            ->when($semester, fn ($q) => $q->where('et.year', $semester[0])->whereIn('et.quarter', $semester[1] === 's1' ? [1, 2] : [3, 4]));
        $doc = "MD5(COALESCE(NULLIF(et.source_url, ''), CONCAT('t:', COALESCE(et.source_title, et.trend_name))))";
        $sum = $base()->selectRaw("COUNT(DISTINCT {$doc}) AS docs, COUNT(*) AS mentions, SUM(et.relevance_status = 'pendiente') AS pending, MAX(et.discovered_at) AS last_at")->first();

        $types = [];
        foreach ($base()->selectRaw("et.source_type, COUNT(DISTINCT {$doc}) AS n")->groupBy('et.source_type')->get() as $r) {
            $k = self::TREND_TYPES[mb_strtolower((string) $r->source_type)] ?? 'Otros';
            $types[$k] = ($types[$k] ?? 0) + (int) $r->n;
        }
        $top = $base()->selectRaw("me.name, COUNT(DISTINCT {$doc}) AS n")->groupBy('me.id', 'me.name')->orderByDesc('n')->orderBy('me.name')->limit(self::TOP)->get();

        return ['total' => (int) $sum->docs, 'mentions' => (int) $sum->mentions, 'pending_pct' => self::pct((int) $sum->pending, (int) $sum->mentions),
            'last_at' => self::date($sum->last_at), 'types' => self::ranked($types, array_sum($types)),
            'rows' => $top->map(fn ($r) => ['name' => $r->name, 'n' => (int) $r->n, 'pct' => self::pct((int) $r->n, (int) $sum->docs)])->all()];
    }

    /** Roles con demanda, carreras ISIL y oportunidades emergentes, del precálculo de Hallazgos por rol. */
    private static function roles(array $periods): array
    {
        $empty = ['total' => 0, 'catalog' => 0, 'rows' => []];
        if (! Schema::hasTable('job_roles')) {
            return ['roles' => $empty, 'careers' => $empty, 'emerging' => $empty];
        }
        $byRole = [];
        foreach ($periods as [$y, $p]) {
            $q = IndicatorFacts::rows(RoleFacts::INDICATOR, $y, $p)->where('source', 'rol')->groupBy('role_id')->selectRaw('role_id, SUM(n) AS n');
            foreach ($q->get() as $r) {
                $byRole[$r->role_id] = ($byRole[$r->role_id] ?? 0) + (int) $r->n;
            }
        }
        $catalog = DB::table('job_roles')->where('active', true)->get(['id', 'name', 'kind', 'career_id', 'career2_id']);
        $careers = DB::table('careers')->where('active', 1)->pluck('name', 'id')->all();
        $all = $emerging = [];
        $perCareer = array_fill_keys(array_keys($careers), ['n' => 0, 'roles' => 0, 'secondary' => 0]);
        foreach ($catalog as $role) {
            $n = $byRole[$role->id] ?? 0;
            if ($n === 0) {
                continue;
            }
            $all[$role->name] = $n;
            if ($role->kind === 'emergente') {
                $emerging[$role->name] = $n;
            }
            if (isset($perCareer[$role->career_id])) {
                $perCareer[$role->career_id]['n'] += $n;
                $perCareer[$role->career_id]['roles']++;
            }
            if (isset($perCareer[$role->career2_id])) {
                $perCareer[$role->career2_id]['secondary']++;
            }
        }
        $offers = array_sum($all);
        $careerRows = [];
        foreach ($perCareer as $id => $c) {
            $careerRows[] = ['name' => $careers[$id], 'n' => $c['n'], 'pct' => self::pct($c['n'], $offers), 'roles' => $c['roles'], 'secondary' => $c['secondary']];
        }
        usort($careerRows, fn ($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['name'], $b['name']));

        return [
            'roles' => ['total' => count($all), 'catalog' => $catalog->count(), 'offers' => $offers, 'rows' => array_slice(self::ranked($all, $offers), 0, self::TOP)],
            'careers' => ['total' => count(array_filter($careerRows, fn ($c) => $c['roles'] + $c['secondary'] > 0)), 'catalog' => count($careers), 'rows' => $careerRows],
            'emerging' => ['total' => count($emerging), 'catalog' => $catalog->where('kind', 'emergente')->count(),
                'offers' => array_sum($emerging), 'offers_pct' => self::pct(array_sum($emerging), $offers), 'rows' => self::ranked($emerging, $offers)],
        ];
    }

    /** @param array<string, int> $counts */
    private static function ranked(array $counts, int $total): array
    {
        $rows = [];
        foreach ($counts as $name => $n) {
            $rows[] = ['name' => (string) $name, 'n' => $n, 'pct' => self::pct($n, $total)];
        }
        usort($rows, fn ($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['name'], $b['name']));

        return $rows;
    }

    private static function pct(int $n, int $total): float
    {
        return $total > 0 ? round(100 * $n / $total, 1) : 0.0;
    }

    private static function date(?string $at): ?string
    {
        return $at ? CarbonImmutable::parse($at)->format('d/m/Y') : null;
    }
}
