<?php

namespace App\Console\Commands\JobOffers;

use App\Services\JobOffers\DuplicateMarker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Misma vacante de la misma empresa en varias regiones o fuentes: completa job_offers.vacancy_key en las filas
 * que no la tienen y recalcula job_offers.duplicate_of_id (ver DuplicateMarker). No borra filas; las marcadas
 * dejan de contar en los indicadores. Corre dentro de jobs:run-all, después de ai:classify.
 *
 *   php artisan job-offers:mark-duplicates --dry-run     cuenta sin escribir
 *   php artisan job-offers:mark-duplicates --examples=10 muestra grupos de ejemplo
 */
class MarkDuplicateOffersCommand extends Command
{
    protected $signature = 'job-offers:mark-duplicates
        {--dry-run : calcula y cuenta, sin escribir}
        {--chunk=2000 : filas por lote al completar vacancy_key}
        {--examples=0 : grupos de ejemplo a mostrar}';

    protected $description = 'Marca la misma vacante publicada en varias regiones o fuentes para que cuente una vez en los indicadores (sin borrar filas)';

    public function handle(): int
    {
        if (! DuplicateMarker::available()) {
            $this->warn('Faltan las columnas vacancy_key / duplicate_of_id: php artisan migrate --path=database/migrations/2026_12_07_000001_add_vacancy_dedup_to_job_offers.php --force');

            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        $marker = new DuplicateMarker($dry);
        $started = microtime(true);

        $pending = DB::table('job_offers')->whereNull('vacancy_key')->count();
        if ($pending > 0) {
            $this->info("Completando vacancy_key en {$pending} ofertas" . ' (dato derivado: se guarda también con --dry-run)…');
            $marker->backfill(max(100, (int) $this->option('chunk')), function (int $done) use ($pending) {
                if ($done % 20000 < (int) $this->option('chunk')) {
                    $this->line("   {$done} / {$pending}");
                }
            });
        }

        $marker->mark();
        $s = $marker->stats;
        $this->info(sprintf('%s%d grupos con más de una fila · %d filas marcadas como duplicadas · %d desmarcadas · %.1f s',
            $dry ? '[dry-run] ' : '', $s['grupos'], $s['marcadas'], $s['desmarcadas'], microtime(true) - $started));
        if ($marker->bySource) {
            arsort($marker->bySource);
            $this->line('   Marcadas por fuente: ' . json_encode($marker->bySource, JSON_UNESCAPED_UNICODE));
        }
        if (! $dry) {
            $this->line('   Total marcadas (no cuentan en los indicadores): ' . DB::table('job_offers')->whereNotNull('duplicate_of_id')->count());
        }

        $this->examples((int) $this->option('examples'), $dry);

        return self::SUCCESS;
    }

    private function examples(int $n, bool $dry): void
    {
        if ($n <= 0 || $dry) {
            return;
        }
        $canon = DB::table('job_offers')->whereNotNull('duplicate_of_id')->select('duplicate_of_id', DB::raw('COUNT(*) c'))
            ->groupBy('duplicate_of_id')->orderByDesc('c')->limit($n)->pluck('duplicate_of_id');
        foreach ($canon as $id) {
            $c = DB::table('job_offers')->where('id', $id)->first(['id', 'source', 'company', 'title']);
            $this->line("\n   ✔ #{$c->id} [{$c->source}] {$c->company} · {$c->title}");
            foreach (DB::table('job_offers')->where('duplicate_of_id', $id)->limit(6)->get(['id', 'source', 'title']) as $d) {
                $this->line("      ↳ #{$d->id} [{$d->source}] {$d->title}");
            }
        }
    }
}
