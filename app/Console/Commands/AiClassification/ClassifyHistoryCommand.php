<?php

namespace App\Console\Commands\AiClassification;

use App\Services\AiClassification\AiSettings;
use App\Services\AiClassification\BatchRunner;
use App\Services\AiClassification\OfferClassifier;
use App\Services\AiClassification\Prompts;
use App\Services\AiClassification\RunLog;
use App\Services\AiClassification\StagingApplier;
use App\Services\AiClassification\TrendClassifier;
use App\Services\Indicators\IndicatorScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico (id hasta el corte) con la Batch API de OpenAI (−50 %, respuesta en menos de 24 h):
 *   --submit   lo ejecuta el operador UNA vez: envía lo pendiente (ofertas sin LinkedIn, tendencias y, al final,
 *              LinkedIn) en lotes, con un tope de lotes en curso. Lo enviado queda en_proceso.
 *   --collect  en jobs:run-all: recoge los lotes terminados y aplica los resultados; después, si ya se hizo el
 *              --submit, envía lo que falte (incluida la segunda pasada con la descripción).
 *   --dry-run  cuenta y estima el costo sin enviar nada.
 *   --staging  (Bloque 11) lo mismo, pero las decisiones van SOLO a las tablas ai_staging_*: no se toca job_offers ni
 *              entity_trends. Se usa en una copia local de producción; en producción se cruzan con ai:apply-staging.
 */
class ClassifyHistoryCommand extends Command
{
    protected $signature = 'ai:classify-history
        {--submit : envía el histórico pendiente a la Batch API}
        {--collect : recoge los lotes terminados, aplica y continúa el envío}
        {--staging : guarda los resultados solo en las tablas ai_staging_* (no toca job_offers ni entity_trends)}
        {--keyword-review : con --staging: revisa también los títulos excluidos por palabra clave (solo para detectar falsos positivos; no se aplica)}
        {--kind=all : offers | trends | all}
        {--limit= : elementos por tipo a considerar en el envío}
        {--max-in-flight=3 : lotes en curso a la vez}
        {--max-requests= : peticiones por lote (por defecto config ai_classification.batch_max_requests)}
        {--reclassify-version= : con --submit: lo clasificado por la IA con esa versión vuelve a pendiente (requiere --kind)}
        {--dry-run : solo cuenta y estima el costo}';

    protected $description = 'Clasificación con IA del histórico con la Batch API (enviar / recoger; --staging para la copia local)';

    public function handle(BatchRunner $runner, OfferClassifier $offers, TrendClassifier $trends): int
    {
        if (! Schema::hasTable(AiSettings::TABLE)) {
            $this->warn('Faltan las tablas de la clasificación con IA (migraciones 2026_11_25_000004-6): no se hace nada.');

            return self::SUCCESS;
        }
        // El plan del histórico (≈ 160 mil títulos con sus empresas) y el armado de cada archivo JSONL no caben en 128 MB
        if ((int) ini_get('memory_limit') > 0 && (int) ini_get('memory_limit') < 512) {
            ini_set('memory_limit', '512M');
        }
        $dry = (bool) $this->option('dry-run');
        $submit = (bool) $this->option('submit');
        $collect = (bool) $this->option('collect');
        $staging = (bool) $this->option('staging');
        if (! $submit && ! $collect && ! $dry) {
            $this->error('Indica --submit, --collect o --dry-run');

            return self::FAILURE;
        }
        if ($staging && ! Schema::hasTable('ai_staging_title_results')) {
            $this->error('Faltan las tablas de staging: php artisan migrate --path=database/migrations/2026_11_29_000001_create_ai_staging_tables.php --force');

            return self::FAILURE;
        }
        if ($this->option('keyword-review') && ! $staging) {
            $this->error('--keyword-review solo se usa con --staging');

            return self::FAILURE;
        }
        if ($this->option('keyword-review') && ! Schema::hasTable('ai_staging_keyword_review')) {
            $this->error('Falta la tabla: php artisan migrate --path=database/migrations/2026_11_29_000002_create_ai_staging_keyword_review.php --force');

            return self::FAILURE;
        }
        if ($staging && $this->option('reclassify-version')) {
            $this->error('--reclassify-version no se usa con --staging');

            return self::FAILURE;
        }
        $kind = (string) $this->option('kind');
        $kinds = $kind === 'all' ? Prompts::KINDS : [$kind];
        if (array_diff($kinds, Prompts::KINDS) || ($this->option('reclassify-version') && count($kinds) !== 1)) {
            $this->error('--kind debe ser offers, trends o all (uno solo con --reclassify-version)');

            return self::FAILURE;
        }
        $limit = $this->option('limit') ? (int) $this->option('limit') : null;
        $maxInFlight = max(1, (int) $this->option('max-in-flight'));
        $maxRequests = max(1, (int) ($this->option('max-requests') ?: config('ai_classification.batch_max_requests', 2000)));
        $run = new RunLog('ai:classify-history', implode(',', $kinds), $this->options(), $dry);
        $submittedAt = fn () => $staging ? AiSettings::stagingSubmittedAt() : AiSettings::historySubmittedAt();

        try {
            if ($collect && ! $dry) {
                $run->summary['collect'] = $runner->collect($run, $staging);
            }
            if ($n = $this->option('reclassify-version')) {
                $k = $kinds[0];
                $scope = $k === 'offers' ? ['jo.id <= ?', [AiSettings::historyMaxId('offers')]] : TrendClassifier::scopeHistory();
                $run->summary['reclassify_reset'] = ($k === 'offers' ? $offers : $trends)->resetVersion(Prompts::versionId($k, (int) $n), $scope, $dry || ! $submit);
            }
            $continue = $collect && $submittedAt() !== null;
            if ($dry || $submit || $continue) {
                if (! $dry && ! AiSettings::enabled()) {
                    $this->warn('Interruptor de emergencia: clasificación con IA APAGADA; no se envía nada.');
                } else {
                    if ($submit && ! $dry && $submittedAt() === null) {
                        AiSettings::update([$staging ? 'staging_submitted_at' : 'history_submitted_at' => now()], 'consola');
                    }
                    // La revisión de keywords se pide con --keyword-review; una vez enviada, el --collect la continúa
                    $keywordReview = $staging && ((bool) $this->option('keyword-review') || ($collect && (
                        DB::table('ai_batches')->where('staging', true)->where('pass', 'keyword')->exists()
                        || DB::table('ai_runs')->where('command', 'ai:classify-history')->where('dry_run', false)
                            ->whereRaw("JSON_EXTRACT(options, '$.\"keyword-review\"') = true")
                            ->whereRaw("JSON_EXTRACT(options, '$.staging') = true")->exists())));
                    $run->summary['submit'] = $runner->submitHistory($run, $maxInFlight, $maxRequests, $dry, $limit, $kinds, $staging, $keywordReview);
                }
            }
        } catch (\Throwable $e) {
            $run->error($e->getMessage());
            $run->finish('error');
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $dry && $run->c['processed'] > 0) {
            if ($staging) {
                // Efecto estimado para la pestaña "Resultados en staging" (lectura; no escribe job_offers)
                $run->summary['impact'] = app(StagingApplier::class)->impact(true)['totals'];
            } else {
                IndicatorScope::bumpCacheVersion();
                \App\Services\AiClassification\ModuleService::refreshCounts(); // números del módulo al día
            }
        }
        $run->finish();
        $this->table(['Procesados', 'Heredados', 'Por regla', 'Respuestas', 'Tokens entrada', 'Tokens salida', 'Costo USD'],
            [[$run->c['processed'], $run->c['inherited'], $run->c['by_rule'], $run->c['calls'], $run->c['tokens_in'], $run->c['tokens_out'], round($run->c['cost_usd'], 4)]]);
        $this->line(json_encode($run->summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $inFlight = DB::table('ai_batches')->where('status', 'enviado');
        if (BatchRunner::hasStagingColumn()) {
            $inFlight->where('staging', $staging);
        }
        $this->line(($staging ? 'Lotes de staging en curso: ' : 'Lotes en curso: ') . $inFlight->count());
        foreach ($run->errors as $err) {
            $this->warn($err);
        }

        return self::SUCCESS;
    }
}
