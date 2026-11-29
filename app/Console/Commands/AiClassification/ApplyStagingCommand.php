<?php

namespace App\Console\Commands\AiClassification;

use App\Services\AiClassification\ModuleService;
use App\Services\AiClassification\RunLog;
use App\Services\AiClassification\StagingApplier;
use App\Services\AiClassification\StagingStore;
use App\Services\Indicators\IndicatorScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cruza los resultados de staging (tablas ai_staging_* importadas por el DBA) con la base en vivo
 * (PLAN_RANKINGS.md, Bloque 11). Ver StagingApplier. No llama a la IA.
 *
 *   php artisan ai:apply-staging --dry-run   cuánto cambiaría por estado y cuánto seguiría pendiente
 *   php artisan ai:apply-staging             aplica (idempotente; registra la corrida en ai_runs)
 */
class ApplyStagingCommand extends Command
{
    protected $signature = 'ai:apply-staging
        {--dry-run : solo cuenta lo que cambiaría}
        {--kind=all : offers | trends | all}
        {--chunk=5000 : filas de staging por tramo}';

    protected $description = 'Aplica a job_offers y entity_trends los resultados de la clasificación con IA hecha en staging';

    public function handle(StagingApplier $applier): int
    {
        // Los mapas de títulos (staging y producción, ~120 mil cada uno) caben con holgura; 512 MB como techo
        if ((int) ini_get('memory_limit') > 0 && (int) ini_get('memory_limit') < 512) {
            ini_set('memory_limit', '512M');
        }
        foreach ([StagingStore::TITLES, StagingStore::OFFERS, StagingStore::TRENDS, StagingStore::PROMPTS, 'ai_title_classifications'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->error("Falta la tabla {$t}: ejecutar la migración 2026_11_29_000001_create_ai_staging_tables (con --path) e importar el respaldo de staging.");

                return self::FAILURE;
            }
        }
        $kind = (string) $this->option('kind');
        $kinds = $kind === 'all' ? ['offers', 'trends'] : [$kind];
        if (array_diff($kinds, ['offers', 'trends'])) {
            $this->error('--kind debe ser offers, trends o all');

            return self::FAILURE;
        }
        $this->line(sprintf('Staging: %s títulos, %s ofertas individuales, %s tendencias, %s versiones de prompt.',
            number_format(DB::table(StagingStore::TITLES)->count()), number_format(DB::table(StagingStore::OFFERS)->count()),
            number_format(DB::table(StagingStore::TRENDS)->count()), number_format(DB::table(StagingStore::PROMPTS)->count())));

        $started = microtime(true);
        if ($this->option('dry-run')) {
            $i = $applier->impact(true);
            $this->printImpact($i);
            $this->line(sprintf('Tiempo: %.1f s · memoria máxima: %d MB. No se modificó nada.', microtime(true) - $started, memory_get_peak_usage(true) / 1048576));

            return self::SUCCESS;
        }

        $run = new RunLog('ai:apply-staging', count($kinds) === 2 ? 'all' : $kinds[0], $this->options(), false);
        try {
            $run->summary = $applier->apply($run, max(100, (int) $this->option('chunk')), $kinds);
        } catch (\Throwable $e) {
            $run->error($e->getMessage());
            $run->finish('error');
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $run->finish();
        IndicatorScope::bumpCacheVersion();
        ModuleService::refreshCounts();
        Cache::forget(StagingApplier::IMPACT_KEY);

        $this->info('Aplicado (corrida ai_runs #' . $run->id . ').');
        $this->line(json_encode($run->summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->line(sprintf('Tiempo: %.1f s · memoria máxima: %d MB.', microtime(true) - $started, memory_get_peak_usage(true) / 1048576));
        $this->line('Siguiente: los rankings e indicadores (ranking:refresh-*, indicators:refresh-all) y, para lo que siga pendiente, ai:classify-history.');

        return self::SUCCESS;
    }

    private function printImpact(array $i): void
    {
        $o = $i['offers'];
        $t = $i['trends'];
        $this->info('Versiones de prompt');
        foreach ($i['prompts'] as $p) {
            $this->line("  {$p['kind']} v{$p['local_version']} local ({$p['model']}): {$p['action']}");
        }
        $this->info('Ofertas (pendientes ahora: ' . number_format($o['pending_now']) . ')');
        $this->table(['Estado', 'Por título', 'Por oferta (id y título)', 'Total'], array_map(fn ($s) => [
            $s, number_format($o['by_title'][$s]), number_format($o['by_offer'][$s]), number_format($o['by_title'][$s] + $o['by_offer'][$s]),
        ], ['ti', 'no_ti', 'dudosa']));
        $this->line('  Seguirían pendientes: ' . number_format($o['pending_after']) . ' (las clasifica después ai:classify-history)');
        $this->line('  Heredan de una decisión de título que ya existía en esta base: ' . number_format($o['title_existing_decision']));
        $this->line(sprintf('  Títulos en staging: %s (%s ya decididos en esta base: se respetan)', number_format($o['staged_titles']), number_format($o['staged_titles_with_existing_decision'])));
        $this->line(sprintf('  Ofertas individuales en staging: %s · no coinciden (id o título): %s · ya clasificadas: %s',
            number_format($o['staged_offers']), number_format($o['staged_offers_no_match']), number_format($o['staged_offers_already_classified'])));
        $this->info('Tendencias (pendientes ahora: ' . number_format($t['pending_now']) . ')');
        $this->table(['Estado', 'Se actualizarían'], array_map(fn ($s) => [$s, number_format($t['by_status'][$s])], ['relevante', 'ruido', 'dudosa']));
        $this->line(sprintf('  Por regla: %s · por IA: %s · seguirían pendientes: %s', number_format($t['by_origin']['regla']), number_format($t['by_origin']['ia']), number_format($t['pending_after'])));
        $this->line(sprintf('  En staging: %s · no coinciden (id o URL): %s · ya clasificadas: %s', number_format($t['staged']), number_format($t['no_match']), number_format($t['already_classified'])));
    }
}
