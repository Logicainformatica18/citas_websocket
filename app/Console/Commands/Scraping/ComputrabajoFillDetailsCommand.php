<?php

namespace App\Console\Commands\Scraping;

use App\Helpers\ComputrabajoHelper;
use App\Models\JobOffer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Completa el detalle (descripción, requerimientos, funciones, educación, experiencia, conocimientos) de ofertas de
 * Computrabajo ya guardadas sin descripción. Una descarga por oferta con pausa (ComputrabajoHelper::fetchDetail).
 * Solo llena columnas vacías: nunca pisa nada. Las ofertas que el sitio ya retiró (404 / redirección) quedan igual.
 *
 * No está en jobs:run-all: lo corre el operador una vez, por tramos (ver docs/produccion/nuevos_indicadores/).
 *   php artisan computrabajo:fill-details --country=Perú --since=2025-07-01 --limit=300 --dry-run
 */
class ComputrabajoFillDetailsCommand extends Command
{
    protected $signature = 'computrabajo:fill-details
        {--country= : País tal como se guarda (Perú, México…); vacío = todos}
        {--since=2025-07-01 : Solo ofertas publicadas desde esta fecha}
        {--until= : Solo ofertas publicadas hasta esta fecha (incluida)}
        {--limit=300 : Máximo de ofertas a descargar en esta corrida}
        {--include-no-ti : Incluir también las ofertas no TI (por defecto se omiten)}
        {--dry-run : Descarga y muestra lo que llenaría, sin guardar}
        {--retry : Vuelve a pedir también las ofertas que en una corrida anterior no tenían detalle (retiradas)}';

    protected $description = 'Completa la descripción, requerimientos y funciones de ofertas de Computrabajo ya guardadas (sin pisar nada)';

    /** Una oferta sin detalle (retirada, 404) no se vuelve a pedir durante estos días: la corrida es reanudable. */
    private const SKIP_DAYS = 30;

    private const COLUMNS = ['description', 'requirements', 'education_level', 'experience_level', 'skills', 'functions', 'functions_headline', 'functions_origin'];

    public function handle(): int
    {
        $q = JobOffer::query()
            ->where('source', 'Computrabajo')
            ->where(fn ($w) => $w->whereNull('description')->orWhere('description', ''))
            ->where('published_at', '>=', $this->option('since'))
            ->orderByDesc('published_at');
        if ($this->option('until')) {
            $q->where('published_at', '<', date('Y-m-d', strtotime($this->option('until') . ' +1 day')));
        }
        if ($this->option('country')) {
            $q->where('country', $this->option('country'));
        }
        if (! $this->option('include-no-ti')) {
            $q->where('ti_status', '<>', 'no_ti');
        }

        $offers = $q->get(array_merge(['id', 'url', 'title'], self::COLUMNS));
        if (! $this->option('retry')) {
            $skipped = $offers->count();
            $offers = $offers->reject(fn ($o) => Cache::has(self::skipKey($o->id)))->values();
            $skipped -= $offers->count();
            if ($skipped > 0) {
                $this->line("Se omiten {$skipped} ofertas sin detalle en una corrida anterior (--retry para pedirlas igual).");
            }
        }
        $offers = $offers->take(max(1, (int) $this->option('limit')))->values();
        $this->info("Ofertas a revisar: {$offers->count()}" . ($this->option('dry-run') ? ' (en seco)' : ''));

        $stats = ['actualizadas' => 0, 'sin_detalle' => 0, 'con_funciones' => 0];
        $status = [];
        $bar = $this->output->createProgressBar($offers->count());
        foreach ($offers as $offer) {
            $detail = ComputrabajoHelper::fetchDetail((string) $offer->url);
            $code = (string) ($detail['http_status'] ?? 'error');
            $status[$code] = ($status[$code] ?? 0) + 1;
            $changes = [];
            foreach (ComputrabajoHelper::detailColumns($detail) as $col => $value) {
                if ($offer->getAttribute($col) === null || $offer->getAttribute($col) === '') {
                    $changes[$col] = $value;
                }
            }
            // functions / headline / origin van juntos: si la oferta ya tenía funciones no se toca ninguno
            if ($offer->functions !== null) {
                unset($changes['functions'], $changes['functions_headline'], $changes['functions_origin']);
            }
            if ($changes === []) {
                $stats['sin_detalle']++;
                if (! $this->option('dry-run')) {
                    Cache::put(self::skipKey($offer->id), $code, now()->addDays(self::SKIP_DAYS));
                }
            } else {
                $stats['actualizadas']++;
                $stats['con_funciones'] += isset($changes['functions']) ? 1 : 0;
                if (! $this->option('dry-run')) {
                    // Sin eventos del modelo: no cambia el título ni la clasificación TI
                    JobOffer::whereKey($offer->id)->update($changes);
                }
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();
        ksort($status);
        $this->table(['Resultado', 'Ofertas'], array_merge(
            array_map(fn ($k, $v) => [$k, $v], array_keys($stats), $stats),
            array_map(fn ($k, $v) => ["HTTP {$k}", $v], array_keys($status), $status),
        ));

        return self::SUCCESS;
    }

    private static function skipKey(int $id): string
    {
        return "computrabajo:fill-details:sin-detalle:{$id}";
    }
}
