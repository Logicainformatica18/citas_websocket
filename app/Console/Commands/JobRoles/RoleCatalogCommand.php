<?php

namespace App\Console\Commands\JobRoles;

use App\Services\JobRoles\AssignmentEstimate;
use App\Services\JobRoles\RoleCatalog;
use App\Services\JobRoles\RoleCatalogExcel;
use App\Services\JobRoles\RoleReclassifier;
use Illuminate\Console\Command;

/**
 * Catálogo de roles (PLAN_RANKINGS.md, Bloque 12) por consola: resumen, Excel de revisión (exportar / importar con
 * vista previa) y costo estimado de asignar roles con IA. Solo --apply usa la IA: encola la
 * reclasificación de los títulos afectados.
 *
 *   php artisan roles:catalog                       resumen
 *   php artisan roles:catalog --export=roles.xlsx   Excel para revisar
 *   php artisan roles:catalog --import=roles.xlsx   compara (no aplica)
 *   php artisan roles:catalog --import=roles.xlsx --apply --user="Nombre"
 *   php artisan roles:catalog --estimate            costo estimado de la asignación con IA
 */
class RoleCatalogCommand extends Command
{
    protected $signature = 'roles:catalog
        {--export= : Ruta del Excel a generar}
        {--import= : Ruta del Excel revisado}
        {--apply : Con --import, aplica los cambios (sin esto solo los muestra)}
        {--user=consola : Quién revisó (queda en el historial)}
        {--estimate : Costo estimado de asignar roles a las ofertas TI con IA}';

    protected $description = 'Catálogo de roles: resumen, Excel de revisión y costo estimado de la asignación con IA';

    public function handle(): int
    {
        if ($path = $this->option('export')) {
            RoleCatalogExcel::export($path);
            $this->info("Excel generado: {$path}");
        }

        if ($path = $this->option('import')) {
            $diff = RoleCatalog::diff(RoleCatalogExcel::parse($path));
            $this->info(sprintf('Roles nuevos: %d · con cambios: %d · sin cambios: %d · filas con errores: %d',
                count($diff['nuevos']), count($diff['cambios']), $diff['sin_cambios'], count($diff['errores'])));
            foreach ($diff['errores'] as $e) {
                $this->error("Fila {$e['row']} ({$e['name']}): " . implode('; ', $e['errors']));
            }
            foreach ($diff['cambios'] as $c) {
                foreach ($c['changes'] as $f => $v) {
                    $this->line("  [{$c['id']}] {$c['name']} · {$f}: " . ($v['old'] ?? '—') . ' → ' . ($v['new'] ?? '—'));
                }
            }
            foreach ($diff['nuevos'] as $n) {
                $this->line("  nuevo: {$n['name']}");
            }
            $plan = RoleReclassifier::planFor($diff);
            $this->line(sprintf('Reclasificación con IA de lo afectado: %d títulos y %d ofertas, ≈ %.3f USD', $plan['titulos'], $plan['ofertas'], $plan['usd']));
            if ($this->option('apply')) {
                $res = RoleCatalog::apply($diff, 'consola', (string) $this->option('user'));
                $this->info("Aplicado: {$res['creados']} creados, {$res['actualizados']} actualizados.");
                $r = $res['reclasificar'];
                $this->line($r['encolado'] ? 'Reclasificación encolada en la cola default.' : 'Reclasificación: nada encolado' . ($r['motivo'] ? " ({$r['motivo']})" : '') . '.');
            } elseif ($diff['nuevos'] || $diff['cambios']) {
                $this->comment('Nada aplicado: agrega --apply para guardar los cambios.');
            }
        }

        if ($this->option('estimate')) {
            $e = AssignmentEstimate::run();
            $this->table(['Concepto', 'Valor'], [
                ['Ofertas TI (fuente: ' . $e['fuente_ti'] . ')', number_format($e['ofertas_ti'], 0, ',', ' ')],
                ['Títulos TI distintos', number_format($e['titulos_ti'], 0, ',', ' ')],
                ['Roles activos en el prompt', $e['roles_activos']],
                ['Histórico: peticiones de ' . AssignmentEstimate::TITLES_PER_REQUEST . ' títulos (Batch API)', $e['historico']['peticiones']],
                ['Histórico: tokens de entrada / salida', number_format($e['historico']['tokens_entrada'], 0, ',', ' ') . ' / ' . number_format($e['historico']['tokens_salida'], 0, ',', ' ')],
                ['Histórico: costo estimado (USD)', $e['historico']['usd']],
                ['Títulos nuevos por mes (promedio ' . implode(', ', $e['meses_promediados']) . ')', $e['titulos_nuevos_mes']],
                ['Mensual: costo estimado en llamadas directas (USD)', $e['mensual']['usd']],
            ]);
        }

        if (! $this->option('export') && ! $this->option('import') && ! $this->option('estimate')) {
            $s = RoleCatalog::stats();
            $this->table(['Concepto', 'Roles'], [
                ['Activos', $s['total']], ['Aprobados', $s['aprobados']], ['Por revisar', $s['por_revisar']],
                ['Rechazados (inactivos)', $s['rechazados']], ['Con carrera ISIL', $s['con_carrera']],
                ['Oportunidad emergente', $s['emergentes']], ['Transversales', $s['transversales']],
            ]);
            $this->table(['Carrera principal', 'Roles'], array_map(fn ($k, $v) => [$k, $v], array_keys($s['por_carrera']), $s['por_carrera']));
        }

        return self::SUCCESS;
    }
}
