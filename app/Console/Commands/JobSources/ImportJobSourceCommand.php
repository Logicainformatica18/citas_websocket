<?php

namespace App\Console\Commands\JobSources;

use App\Models\JobOffer;
use App\Services\JobSources\Import\ImportableSources;
use App\Services\JobSources\Import\JobOfferImporter;
use App\Services\ScraperRunService;
use App\Services\SourceStatusService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Importa ofertas de las fuentes aprobadas en la fase 2 (Lever, Ashby, SmartRecruiters, Workable, Hireline,
 * Bundesagentur, Working Nomads, InfoJobs y Findwork) con los adaptadores de App\Services\JobSources.
 *
 * Configuración en administración (Comandos Fuentes, /sources): límite por corrida, empresas de las ATS,
 * consultas y API key. InfoJobs y Findwork se omiten sin error si no tienen key guardada.
 *
 *   php artisan jobs:import-source lever --limit=5        una fuente, límite pequeño
 *   php artisan jobs:import-source --all --dry-run        todas, sin escribir
 */
class ImportJobSourceCommand extends Command
{
    protected $signature = 'jobs:import-source
        {fuente? : clave de la fuente (lever, ashby, smartrecruiters, workable, hireline, arbeitsagentur, workingnomads, infojobs, findwork)}
        {--all : todas las fuentes aprobadas, una tras otra (si una falla, sigue con las demás)}
        {--limit= : máximo de ofertas nuevas por corrida (por defecto, el configurado en administración)}
        {--dry-run : descarga y evalúa, pero no escribe en job_offers}
        {--refresh : vuelve a pedir también los avisos ya guardados para completar descripción, requisitos y funciones vacíos}';

    protected $description = 'Importa ofertas de las fuentes nuevas (fase 2) con descripción completa, deduplicación y entidades';

    public function handle(): int
    {
        if (! ImportableSources::hasConfigColumn()) {
            $this->warn('Falta la columna source_status.config (se usará la configuración por defecto): php artisan migrate --path=database/migrations/2026_12_06_000001_add_config_to_source_status.php --force');
        }

        $keys = $this->option('all') ? ImportableSources::keys() : [strtolower((string) $this->argument('fuente'))];
        if (! $this->option('all') && ! in_array($keys[0], ImportableSources::keys(), true)) {
            $this->error('Indica una fuente (' . implode(', ', ImportableSources::keys()) . ') o --all');

            return self::FAILURE;
        }

        $failed = 0;
        foreach ($keys as $key) {
            $failed += $this->importSource($key) ? 0 : 1;
        }

        return $failed > 0 && ! $this->option('all') ? self::FAILURE : self::SUCCESS;
    }

    private function importSource(string $key): bool
    {
        $adapter = ImportableSources::make($key);
        $name = $adapter->name();
        $dry = (bool) $this->option('dry-run');
        $row = ImportableSources::row($key);
        $config = ImportableSources::config($key, $row);

        if (ImportableSources::needsKey($key) && trim((string) $row?->api_key) === '') {
            $this->line("⏭  {$name}: sin API key en Comandos Fuentes (fila «{$name}»); se omite.");

            return true;
        }

        $limit = max(1, (int) ($this->option('limit') ?: ($config['limit'] ?? 50)));
        $queries = array_values(array_filter((array) ($config['queries'] ?? ['developer'])));
        $importer = new JobOfferImporter($name, $dry);
        $adapter->configure($config)->skipKnown($this->option('refresh') ? null : fn (string $id) => $importer->known($id));

        $this->info("▶ {$name}" . ($dry ? ' (dry-run: no escribe)' : '') . " · límite {$limit} ofertas nuevas · consultas: " . implode(', ', $queries));

        $run = $dry ? null : ScraperRunService::start("jobs:import-source {$key}", $name, 'all');
        if ($run) {
            SourceStatusService::start(source: $name, runId: $run->id, apiUrl: $adapter->access()['docs'] ?? null);
        }
        $started = now();
        $received = 0;
        $insertedIds = [];

        try {
            foreach ($queries as $query) {
                // con --refresh el límite cuenta también las ofertas completadas
                $pending =$limit - $importer->stats['insertadas'] - ($this->option('refresh') ? $importer->stats['completadas'] + $importer->stats['existentes'] : 0);
                if ($pending <= 0) {
                    break;
                }
                $adapter->reset();
                $offers = $adapter->search($query, null, $pending);
                $received += count($offers);

                foreach ($offers as $o) {
                    if ($importer->stats['insertadas'] >= $limit) {
                        break;
                    }
                    $result = $importer->import($o, $query);
                    if ($result === 'insertada' && ! $dry) {
                        $insertedIds[] = (string) $o['external_id'];
                    }
                }
                foreach ($adapter->notes() as $note) {
                    $this->line("   · {$note}");
                }
                if ($blocked = $adapter->lastBlocked()) {
                    $this->warn("   Bloqueo de la fuente ({$blocked}): se detiene la corrida.");
                    if ($run) {
                        SourceStatusService::connectionFailed($name, $blocked);
                    }
                    break;
                }
                if ($run) {
                    SourceStatusService::progress($name, $received, $importer->stats['insertadas'], $received - $importer->stats['insertadas']);
                }
            }

            $s = $importer->stats;
            $skipped = $received - $s['insertadas'];
            if ($run) {
                ScraperRunService::success($run, $received, $s['insertadas'], $skipped);
                if (! $adapter->lastBlocked() && $adapter->calls() !== []) {
                    SourceStatusService::connectionOk($name);
                }
                SourceStatusService::success(source: $name, runId: $run->id, found: $received, inserted: $s['insertadas'], skipped: $skipped, durationSeconds: (int) now()->diffInSeconds($started));
            }

            $this->summary($name, $received, $s, $insertedIds);

            return true;
        } catch (Throwable $e) {
            if ($run) {
                ScraperRunService::failed($run, $e);
                SourceStatusService::failed(source: $name, runId: $run->id, e: $e, durationSeconds: (int) now()->diffInSeconds($started));
            }
            $this->error("   {$name}: " . $e->getMessage());

            return false;
        }
    }

    /** @param  array<string, int>  $s */
    private function summary(string $name, int $received, array $s, array $insertedIds): void
    {
        $passedTi = $s['insertadas'] + $s['completadas'] + $s['existentes'] + $s['duplicadas'] + $s['excluidas'];
        $this->line(sprintf(
            '   %s: %d recibidas · %d pasan el filtro TI por título · %d no TI · %d excluidas por palabra clave · %d nuevas (%d con descripción) · %d completadas · %d ya estaban · %d duplicadas de otra fuente (no se guardan) · %d variantes de región o fuente (se guardan marcadas: cuentan una vez) · %d inválidas · %d con requisitos corregidos',
            $name, $received, $passedTi, $s['no_ti'], $s['excluidas'], $s['insertadas'], $s['con_descripcion'], $s['completadas'], $s['existentes'], $s['duplicadas'], $s['variantes_region'], $s['invalidas'], $s['requisitos_corregidos']
        ));

        if ($insertedIds !== [] && JobOffer::hasTiStatusColumn()) {
            $status = JobOffer::where('source', $name)->whereIn('external_id', $insertedIds)
                ->selectRaw('ti_status, COUNT(*) n')->groupBy('ti_status')->pluck('n', 'ti_status')->all();
            $this->line('   Clasificación TI de las nuevas (heredada por título; el resto lo clasifica ai:classify): ' . json_encode($status, JSON_UNESCAPED_UNICODE));
        }
    }
}
