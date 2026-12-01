<?php

namespace App\Services\JobRoles;

use App\Services\AiClassification\Cost;
use App\Services\AiClassification\TitleKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;

/**
 * Costo estimado de asignar un rol del catálogo a cada título TI (sin llamar a la IA). Cuenta los títulos TI
 * distintos (clave de título, como la clasificación TI) y los títulos nuevos por mes, y calcula el costo con el
 * prompt real (catálogo vigente incluido): Batch API para el histórico, llamadas directas para lo nuevo.
 *
 * Qué es "TI": job_offers.ti_status = ti. Si la base aún no tiene el histórico aplicado (copia local con el
 * resultado en staging), se usa el staging de la clasificación (ai_staging_*), como en el Bloque 11.
 * Las ofertas dudosas no entran (decisión de la usuaria, 2026-12-01).
 */
class AssignmentEstimate
{
    public const MODEL = 'gpt-4.1-mini';

    /** Último cálculo (lo guarda roles:catalog --estimate; lo muestra el módulo) */
    public const CACHE_KEY = 'job_roles:estimate';

    public const TITLES_PER_REQUEST = 50;

    /** Medido en la validación del catálogo (2026-12-01, 1 990 títulos): tokens de salida y de entrada por título. */
    public const OUT_TOKENS_PER_TITLE = 19;

    public const IN_TOKENS_PER_TITLE = 12;

    public static function run(): array
    {
        $useStaging = ! DB::table('job_offers')->where('ti_status', 'ti')->exists()
            && Schema::hasTable('ai_staging_title_results') && DB::table('ai_staging_title_results')->exists();
        $titles = [];
        $offers = [];
        if ($useStaging) {
            foreach (DB::table('ai_staging_title_results')->select('title_key', 'status')->cursor() as $r) {
                $titles[$r->title_key] = $r->status;
            }
            $offers = DB::table('ai_staging_offer_results')->pluck('status', 'job_offer_id')->all();
        }

        $pdo = DB::connection()->getPdo();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $st = $pdo->query("SELECT id, title, title_key, ti_status, COALESCE(published_at, created_at) AS d FROM job_offers WHERE ti_status <> 'no_ti'");
        $first = [];   // clave => primer mes (AAAA-MM)
        $nOffers = 0;
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $key = $r['title_key'] ?: TitleKey::key($r['title']);
            $status = $r['ti_status'] === 'pendiente' && $useStaging ? ($offers[$r['id']] ?? $titles[$key] ?? null) : $r['ti_status'];
            if ($status !== 'ti') {
                continue;
            }
            $nOffers++;
            $m = substr((string) $r['d'], 0, 7);
            if (! isset($first[$key]) || $m < $first[$key]) {
                $first[$key] = $m;
            }
        }
        $st->closeCursor();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);

        // Títulos nuevos por mes: promedio de los 3 últimos meses completos
        $byMonth = array_count_values($first);
        ksort($byMonth);
        $current = now()->format('Y-m');
        $complete = array_values(array_filter(array_keys($byMonth), fn ($m) => $m < $current));
        $last3 = array_slice($complete, -3);
        $perMonth = $last3 === [] ? 0 : (int) round(array_sum(array_map(fn ($m) => $byMonth[$m], $last3)) / count($last3));

        $prompt = RolePrompt::build();
        $systemTokens = Cost::tokens($prompt['system']);
        $cost = function (int $nTitles, bool $batch) use ($systemTokens): array {
            $requests = (int) ceil($nTitles / self::TITLES_PER_REQUEST);
            $in = $requests * $systemTokens + $nTitles * self::IN_TOKENS_PER_TITLE;
            $out = $nTitles * self::OUT_TOKENS_PER_TITLE;

            return ['peticiones' => $requests, 'tokens_entrada' => $in, 'tokens_salida' => $out,
                'usd' => round(Cost::usd(self::MODEL, $in, 0, $out, $batch), 2)];
        };

        $result = [
            'calculado' => now()->setTimezone('America/Lima')->format('d/m/Y H:i'),
            'fuente_ti' => $useStaging ? 'staging (histórico clasificado, aún no aplicado a job_offers)' : 'job_offers.ti_status',
            'ofertas_ti' => $nOffers,
            'titulos_ti' => count($first),
            'roles_activos' => count($prompt['numbers']),
            'tokens_prompt' => $systemTokens,
            'historico' => $cost(count($first), true),
            'titulos_nuevos_mes' => $perMonth,
            'meses_promediados' => $last3,
            'mensual' => $cost($perMonth, false),
        ];
        \Illuminate\Support\Facades\Cache::forever(self::CACHE_KEY, $result);

        return $result;
    }
}
