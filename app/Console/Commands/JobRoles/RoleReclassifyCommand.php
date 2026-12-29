<?php

namespace App\Console\Commands\JobRoles;

use App\Services\AiClassification\AiSettings;
use App\Services\JobRoles\RoleReclassifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reclasifica con IA solo los títulos que afecta un cambio del catálogo de roles (RoleReclassifier). Se encola en la cola
 * default. Al guardar el catálogo se lanza solo; en jobs:run-all recoge lo que haya fallado o quedado con la IA apagada.
 *
 *   php artisan roles:reclassify --dry-run          cuántos títulos y costo estimado; no llama a la IA
 *   php artisan roles:reclassify                    encola lo pendiente
 *   php artisan roles:reclassify --role=slug        además, revisa todos los títulos de ese rol
 *   php artisan roles:reclassify --sync             sin cola, en esta consola
 */
class RoleReclassifyCommand extends Command
{
    protected $signature = 'roles:reclassify
        {--dry-run : solo cuenta y estima el costo}
        {--role=* : revisar también todos los títulos de este rol (slug)}
        {--sync : procesa aquí mismo, sin cola}';

    protected $description = 'Hallazgos por rol: reclasifica con IA los títulos afectados por cambios del catálogo (cola default)';

    public function handle(RoleReclassifier $service): int
    {
        if (! RoleReclassifier::ready()) {
            $this->line('Sin asignación del histórico con IA: no se hace nada.');

            return self::SUCCESS;
        }
        $slugs = array_unique((array) $this->option('role'));
        $force = DB::table('job_roles')->whereIn('slug', $slugs)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($force) !== count($slugs)) {
            $this->error('Algún rol de --role no existe (usa el slug).');

            return self::FAILURE;
        }
        $plan = RoleReclassifier::plan($force);
        $rows = array_map(fn ($name, $n) => [$name, $n], array_keys($plan['por_rol']), $plan['por_rol']);
        if ($plan['sin_rol']) {
            $rows[] = ['Sin rol (¿encajan en los roles nuevos?)', $plan['sin_rol']];
        }
        if ($rows) {
            $this->table(['Rol actual', 'Por reclasificar'], $rows);
        }
        $this->line(sprintf('Títulos: %d · ofertas con título genérico: %d · costo estimado: %.3f USD', $plan['titulos'], $plan['ofertas'], $plan['usd']));
        if ($this->option('dry-run') || $plan['titulos'] + $plan['ofertas'] === 0) {
            return self::SUCCESS;
        }
        if (! AiSettings::enabled()) {
            $this->warn('Interruptor de emergencia: IA APAGADA; no se envía nada.');

            return self::SUCCESS;
        }
        if (! $this->option('sync')) {
            RoleReclassifier::dispatch($force);
            $this->info('Encolado en la cola default. Al terminar se recalculan los indicadores (ver "[ROLES]" en el log).');

            return self::SUCCESS;
        }

        $t = ['hechos' => 0, 'cambiados' => 0, 'errores' => 0, 'usd' => 0.0];
        $stage = RoleReclassifier::STAGES[0];
        $after = '';
        while (($r = $service->step($stage, $after, $force)) !== null) {
            [$stage, $after] = [$r['stage'], $r['after']];
            $t['hechos'] += $r['hechos'];
            $t['cambiados'] += $r['cambiados'];
            $t['errores'] += $r['error'] === null ? 0 : 1;
            $t['usd'] += $r['usd'];
            $this->line(sprintf('  %s: %d revisados, %d con otro rol, %.4f USD', $stage, $t['hechos'], $t['cambiados'], $t['usd']));
        }
        if ($t['hechos'] > 0) {
            RoleReclassifier::finish();
        }
        $this->info(sprintf('Listo: %d revisados, %d con otro rol, %d peticiones con error, %.4f USD.%s', $t['hechos'], $t['cambiados'], $t['errores'], $t['usd'],
            $t['hechos'] > 0 ? ' Recálculo de indicadores encolado.' : ''));

        return self::SUCCESS;
    }
}
