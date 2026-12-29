<?php

namespace App\Console\Commands\Requirements;

use App\Services\AiClassification\AiSettings;
use App\Services\Requirements\RequirementCoverage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Cobertura de ISIL de los requisitos técnicos y funciones (RequirementCoverage).
 *
 *   php artisan requirements:coverage --estimate            cuántos faltan y costo, sin llamar a la IA
 *   php artisan requirements:coverage --max=40 --show=10    evalúa 40 y muestra 10 ejemplos
 *   php artisan requirements:coverage                       evalúa lo que falta (se detiene al llegar a --max-usd acumulado)
 *   php artisan requirements:coverage --recheck             repasa lo evaluado con las reglas fijas, sin IA
 *   php artisan requirements:coverage --dump                exporta a .jsonl.gz; --load=archivo [--dry-run] lo carga
 */
class RequirementCoverageCommand extends Command
{
    protected $signature = 'requirements:coverage
        {--estimate : solo cuenta y estima el costo}
        {--max=0 : como mucho estos elementos (0 = todos)}
        {--sample : con --max: repartidos entre todos los pendientes, no los más pedidos}
        {--force : vuelve a evaluar también los que ya tienen cobertura}
        {--show=0 : muestra este número de ejemplos}
        {--max-usd=0.60 : se detiene al llegar a este gasto acumulado}
        {--recheck : repasa lo ya evaluado con las reglas fijas, sin IA}
        {--dump : exporta la cobertura}
        {--file= : con --dump: ruta del archivo}
        {--load= : carga una cobertura exportada}
        {--dry-run : con --load: solo cuenta}';

    protected $description = 'Requisitos y funciones: cobertura de ISIL (cubierto, parcial, no cubierto) con evidencia del sílabo';

    private const BLOCK = 60;

    public function handle(RequirementCoverage $service): int
    {
        if (! RequirementCoverage::available()) {
            $this->warn('Falta la tabla requirement_item_coverage (migración 2026_12_29_000002).');

            return self::SUCCESS;
        }
        if ($this->option('dump')) {
            $r = RequirementCoverage::dump($this->option('file') ?: null);
            $this->info("{$r['elementos']} elementos en {$r['archivo']}");

            return self::SUCCESS;
        }
        if ($file = $this->option('load')) {
            $r = RequirementCoverage::load($file, (bool) $this->option('dry-run'));
            $this->table(array_keys($r), [array_values($r)]);
            $this->line($this->option('dry-run') ? 'Simulación: no se guardó nada.' : 'Cobertura cargada.');

            return self::SUCCESS;
        }

        if ($this->option('recheck')) {
            $changes = $service->anchorStored();
            array_map(fn ($c) => $this->line('- ' . $c), $changes);
            $this->info(count($changes) . ' cambios.');

            return self::SUCCESS;
        }

        $ids = RequirementCoverage::pending((bool) $this->option('force'));
        $total = count($ids);
        $max = (int) $this->option('max');
        if ($max > 0 && $max < $total) {
            $ids = $this->option('sample') ? array_map(fn ($k) => $ids[(int) floor($k * $total / $max)], range(0, $max - 1)) : array_slice($ids, 0, $max);
        }
        $this->line(sprintf('Pendientes: %d; en esta corrida: %d. Costo estimado: %.3f USD. Gastado hasta ahora: %.4f USD.', $total, count($ids),
            RequirementCoverage::estimate(count($ids)), RequirementCoverage::spent()));
        if ($this->option('estimate') || ! $ids) {
            return self::SUCCESS;
        }
        if (! AiSettings::enabled()) {
            $this->warn('Interruptor de emergencia: IA apagada; no se evalúa nada.');

            return self::SUCCESS;
        }

        $limit = (float) $this->option('max-usd');
        $spent = RequirementCoverage::spent();
        $done = [];
        $errors = 0;
        foreach (array_chunk($ids, self::BLOCK) as $block) {
            if ($spent + RequirementCoverage::estimate(count($block)) > $limit) {
                $this->warn(sprintf('Se detiene antes de pasar de %.2f USD.', $limit));
                break;
            }
            $r = $service->evaluate($block);
            $spent += $r['usd'];
            $errors += count($r['errores']);
            array_push($done, ...$block);
            $this->line(sprintf('%d/%d · %s · %.4f USD', count($done), count($ids), implode(', ', array_map(fn ($k, $n) => "{$k} {$n}", array_keys($r['estados']), $r['estados'])), $r['usd']));
            foreach ($r['errores'] as $e) {
                $this->warn('  ' . $e);
            }
        }
        $this->info(sprintf('Listo: %d enviados, %d avisos. Gasto acumulado: %.4f USD.', count($done), $errors, $spent));
        if ($n = (int) $this->option('show')) {
            $this->examples($done, $n);
        }

        return self::SUCCESS;
    }

    private function examples(array $ids, int $n): void
    {
        $names = DB::table('requirement_items')->whereIn('id', $ids)->pluck('name', 'id');
        // Alterna estados para que se vea de los tres
        $byStatus = [];
        foreach (RequirementCoverage::of($ids) as $id => $c) {
            $byStatus[$c['status']][] = [$id, $c];
        }
        $pick = [];
        for ($k = 0; $k < count($ids) && count($pick) < $n; $k++) {
            foreach ($byStatus as $list) {
                isset($list[$k]) && $pick[] = $list[$k];
            }
        }
        foreach (array_slice($pick, 0, $n) as [$id, $c]) {
            $this->line("- {$names[$id]} → {$c['status']} · {$c['course']}" . ($c['evidence'] ? " · «{$c['evidence']}»" : '') . " · {$c['reason']}");
        }
    }
}
