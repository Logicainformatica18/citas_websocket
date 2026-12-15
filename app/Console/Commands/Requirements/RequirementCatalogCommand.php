<?php

namespace App\Console\Commands\Requirements;

use App\Services\AiClassification\AiSettings;
use App\Services\Requirements\RequirementCatalog;
use App\Services\Requirements\RequirementCatalogExcel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo agrupado de "Requisitos y funciones" (RequirementCatalog). Orden de la primera vez:
 *
 *   php artisan requirements:catalog --sync          alias desde las extracciones + asignación sin IA (también diario)
 *   php artisan requirements:catalog --estimate      costo de lo que falta agrupar
 *   php artisan requirements:catalog --requisitos    IA directa: agrupa requisitos por tipo y une sinónimos
 *   php artisan requirements:catalog --funciones     IA: funciones canónicas por familia + clasificación (Batch API)
 *   php artisan requirements:catalog --collect       recoge la clasificación de funciones
 *   php artisan requirements:catalog --export        Excel para la revisión de I+D
 *   php artisan requirements:catalog --import=archivo.xlsx [--dry-run]
 *   php artisan requirements:catalog --dump                    catálogo a .jsonl.gz (para QA o producción)
 *   php artisan requirements:catalog --load=archivo.jsonl.gz [--dry-run]   (después: --sync)
 *
 * Después: php artisan indicators:refresh-all --only=requisitos
 */
class RequirementCatalogCommand extends Command
{
    protected $signature = 'requirements:catalog
        {--sync : alias desde las extracciones y asignación sin IA}
        {--estimate : costo estimado de lo que falta agrupar}
        {--requisitos : agrupa los requisitos sin elemento (IA, llamadas directas)}
        {--type=* : con --requisitos: solo estos tipos}
        {--funciones : propone funciones por familia y envía la clasificación (Batch API)}
        {--proponer : con --funciones: solo propone, sin enviar la clasificación}
        {--muestra= : prueba la clasificación de funciones con N frases, sin guardar (IA, llamadas directas)}
        {--collect : recoge la clasificación de funciones}
        {--export : Excel del catálogo para revisión}
        {--import= : aplica un Excel revisado}
        {--link : vincula tecnologías y certificaciones con market_entities (detector de los rankings; sin IA)}
        {--revalidate : suelta las variantes que no se parecen a su elemento (sin IA; luego --requisitos)}
        {--dump : exporta el catálogo a .jsonl.gz}
        {--load= : carga un catálogo exportado (.jsonl.gz)}
        {--dry-run : con --import o --load, solo muestra los cambios}';

    protected $description = 'Requisitos y funciones: catálogo agrupado (sinónimos, funciones por familia, Excel de revisión)';

    public function handle(RequirementCatalog $catalog): int
    {
        ini_set('memory_limit', '2048M');
        if ($file = $this->option('load')) {
            $this->line(json_encode(RequirementCatalog::load((string) $file, (bool) $this->option('dry-run')), JSON_UNESCAPED_UNICODE));
            $this->info($this->option('dry-run') ? 'Simulación: no se guardó nada.' : 'Catálogo cargado. Siguiente: requirements:catalog --sync');
        }
        if ($this->option('sync')) {
            $t = microtime(true);
            $r = RequirementCatalog::sync();
            $this->info(sprintf('Alias: %d (%d nuevos) · asignados sin IA: %d · %.1f s', $r['alias'], $r['nuevos'], $r['asignados'], microtime(true) - $t));
        }
        if ($this->option('link')) {
            $r = RequirementCatalog::linkEntities((bool) $this->option('dry-run'));
            $this->info('Vínculo con entidades: ' . json_encode(array_diff_key($r, ['ejemplos_rechazados' => 1]), JSON_UNESCAPED_UNICODE));
            foreach ($r['ejemplos_rechazados'] as $e) {
                $this->line("  sin vincular (frase más amplia): {$e}");
            }
        }
        if ($this->option('revalidate')) {
            $this->info('Revalidación: ' . json_encode(RequirementCatalog::revalidate((bool) $this->option('dry-run')), JSON_UNESCAPED_UNICODE));
        }
        if ($this->option('estimate')) {
            $e = RequirementCatalog::estimate();
            $this->table(['Paso', 'Frases', 'Peticiones', 'Tokens entrada', 'Tokens salida', 'USD'], $e['rows']);
            $this->info("Total estimado: {$e['usd']} USD");
        }
        if (($this->option('requisitos') || $this->option('funciones') || $this->option('muestra')) && ! AiSettings::enabled()) {
            $this->warn('Interruptor de emergencia: IA apagada; no se envía nada.');

            return self::FAILURE;
        }
        if ($this->option('requisitos')) {
            $types = $this->option('type') ?: RequirementCatalog::AI_TYPES;
            $total = 0.0;
            foreach ($types as $type) {
                $r = $catalog->groupRequirements($type, fn ($i, $n, $s) => $this->output->write("\r  {$type}: bloque {$i}/{$n} · {$s['usd']} USD   "));
                $this->newLine();
                $this->line("  {$type}: " . json_encode(array_diff_key($r, ['errores' => 1]), JSON_UNESCAPED_UNICODE));
                foreach (array_slice($r['errores'], 0, 5) as $e) {
                    $this->warn("    {$e}");
                }
                $total += $r['usd'];
            }
            $this->info('Requisitos: ' . round($total, 4) . ' USD');
        }
        if ($this->option('funciones')) {
            $p = $catalog->proposeFunctions(fn ($family, $s) => $this->line("  {$family}: {$s['elementos']} funciones acumuladas · {$s['usd']} USD"));
            $this->info('Propuesta: ' . json_encode(array_diff_key($p, ['errores' => 1]), JSON_UNESCAPED_UNICODE));
            foreach (array_slice($p['errores'], 0, 5) as $e) {
                $this->warn("    {$e}");
            }
            if (! $this->option('proponer')) {
                $this->info('Clasificación: ' . json_encode($catalog->submitFunctions(), JSON_UNESCAPED_UNICODE));
            }
        }
        if ($n = (int) $this->option('muestra')) {
            $r = $catalog->sampleFunctions($n);
            $this->info('Muestra: ' . json_encode(array_diff_key($r, ['filas' => 1]), JSON_UNESCAPED_UNICODE));
            foreach ($r['filas'] as $f) {
                $this->line('  ' . implode(' | ', $f));
            }
        }
        if ($this->option('collect')) {
            foreach ($catalog->collectFunctions() as $file => $r) {
                $this->line("{$file}: " . (is_array($r) ? json_encode($r, JSON_UNESCAPED_UNICODE) : $r));
            }
        }
        if ($this->option('dump')) {
            $this->info(json_encode(RequirementCatalog::dump(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        if ($this->option('export')) {
            $this->info('Excel: ' . RequirementCatalogExcel::export());
        }
        if ($file = $this->option('import')) {
            $r = RequirementCatalogExcel::import((string) $file, (bool) $this->option('dry-run'));
            $this->line(json_encode($r['summary'], JSON_UNESCAPED_UNICODE));
            foreach (array_slice($r['changes'], 0, 30) as $c) {
                $this->line('  ' . $c);
            }
            foreach ($r['errors'] as $e) {
                $this->warn('  ' . $e);
            }
            $this->info($this->option('dry-run') ? 'Simulación: no se guardó nada.' : 'Aplicado. Recalcular: php artisan indicators:refresh-all --only=requisitos');
        }
        if (! array_filter([$this->option('sync'), $this->option('estimate'), $this->option('requisitos'), $this->option('funciones'), $this->option('muestra'),
            $this->option('collect'), $this->option('export'), $this->option('import'), $this->option('dump'), $this->option('load'), $this->option('revalidate'), $this->option('link')])) {
            $this->line(json_encode([
                'elementos' => DB::table(RequirementCatalog::ITEMS)->selectRaw('class, status, COUNT(*) n')->groupBy('class', 'status')->get(),
                'alias_sin_elemento' => DB::table(RequirementCatalog::ALIASES)->whereNull('item_id')->selectRaw('class, COUNT(*) n')->groupBy('class')->get(),
            ], JSON_UNESCAPED_UNICODE));
        }

        return self::SUCCESS;
    }
}
