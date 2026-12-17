<?php

namespace App\Services\Vera;

use App\Services\Indicators\Facts\RoleFacts;
use App\Services\Indicators\Facts\SummaryFacts;
use App\Services\Indicators\IndicatorFacts;
use App\Support\CurrentSemester;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cuadre de VERA con lo que muestran las páginas: 5 cifras del semestre en curso, cada una con el SQL que VERA
 * ejecutaría (solo vistas vera_*) y con la cifra guardada del indicador. Corre al final de indicators:refresh-all y con
 * vera:check; si algo difiere, queda una advertencia en el log.
 */
final class VeraCheck
{
    /** @return list<array{figure: string, vera: string, indicator: string, source: string, ok: bool}> */
    public static function compare(): array
    {
        ['year' => $year, 'period' => $period] = CurrentSemester::current();
        $sem = "{$year}-{$period}";
        $summary = SummaryFacts::read()['actual'] ?? null;
        $one = fn (string $sql) => number_format((int) array_values((array) VeraSql::run($sql)[0])[0]);
        $top = fn (iterable $rows) => collect($rows)->map(fn ($r) => $r->name . ' ' . number_format((int) $r->n))->implode(' · ');

        $languages = $top(VeraSql::run("SELECT me.name, COUNT(DISTINCT lj.job_offer_id) AS n FROM vera_language_job lj
            JOIN vera_job_offers jo ON jo.id = lj.job_offer_id JOIN vera_market_entities me ON me.id = lj.market_entity_id
            WHERE jo.semester = '{$sem}' GROUP BY me.id, me.name ORDER BY n DESC, me.name LIMIT 5"));
        $roles = $top(VeraSql::run("SELECT r.role_name AS name, COUNT(*) AS n FROM vera_offer_roles r
            JOIN vera_job_offers jo ON jo.id = r.job_offer_id WHERE jo.semester = '{$sem}'
            GROUP BY r.role_id, r.role_name ORDER BY n DESC, r.role_name LIMIT 5"));

        $rows = [
            ['Ofertas TI', $one("SELECT COUNT(*) FROM vera_job_offers WHERE semester = '{$sem}'"),
                number_format((int) ($summary['offers']['total'] ?? 0)), 'Resumen general'],
            ['Top 5 lenguajes', $languages, $top(DB::table('language_rankings')->where('year', $year)->where('period', $period)
                ->orderByDesc('total_jobs')->orderBy('name')->limit(5)->get(['name', 'total_jobs as n'])), 'Ranking de lenguajes'],
            ['Top 5 roles', $roles, $top(IndicatorFacts::rows(RoleFacts::INDICATOR, $year, $period)->where('source', 'rol')
                ->join('job_roles as r', 'r.id', '=', 'role_id')->where('r.active', true)->groupBy('r.id', 'r.name')
                ->selectRaw('r.name, SUM(n) AS n')->orderByDesc('n')->orderBy('r.name')->limit(5)->get()), 'Hallazgos por rol'],
            ['Ofertas de Perú', $one("SELECT COUNT(*) FROM vera_job_offers WHERE semester = '{$sem}' AND country = 'Perú'"),
                number_format((int) ($summary['region']['pe'] ?? 0)), 'Resumen general'],
            ['Empresas', $one("SELECT COUNT(DISTINCT UPPER(TRIM(company))) FROM vera_job_offers WHERE semester = '{$sem}'"),
                number_format((int) ($summary['companies']['total'] ?? 0)), 'Resumen general'],
        ];

        return array_map(fn ($r) => ['figure' => $r[0], 'vera' => $r[1], 'indicator' => $r[2], 'source' => $r[3], 'ok' => $r[1] === $r[2]], $rows);
    }

    public static function run(): array
    {
        $bad = array_values(array_filter(self::compare(), fn ($r) => ! $r['ok']));
        if ($bad) {
            Log::warning('VERA no cuadra con los indicadores', $bad);
        }

        return ['cuadran' => 5 - count($bad) . ' de 5', 'difieren' => array_column($bad, 'figure')];
    }
}
