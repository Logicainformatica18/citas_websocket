<?php

namespace App\Console\Commands\JobRoles;

use App\Services\AiClassification\AiSettings;
use App\Services\Indicators\IndicatorScope;
use App\Services\JobRoles\RoleAssignments;
use App\Services\JobRoles\RoleHistoryAssigner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Rol y nivel de los títulos TI NUEVOS sin asignación (Hallazgos por rol, Requisitos y funciones), con llamadas
 * directas y un tope por corrida. Va en jobs:run-all después de ai:classify (necesita saber qué es TI) y antes de
 * indicators:refresh-all. Mismo prompt y mismo guardado que roles:classify-history (origen "ia").
 *
 * Solo con roles ya asignados por la IA (el histórico): si no hay ninguno, no hace nada (primero
 * roles:classify-history). Respeta el interruptor de emergencia de la IA. Los títulos genéricos no van.
 *
 *   php artisan roles:classify --dry-run
 *   php artisan roles:classify --max-titles=500
 */
class RoleClassifyCommand extends Command
{
    protected $signature = 'roles:classify
        {--max-titles=1000 : máximo de títulos por corrida (los más recientes primero)}
        {--dry-run : solo cuenta y estima el costo}';

    protected $description = 'Hallazgos por rol: asigna rol y nivel a los títulos TI nuevos sin rol (llamadas directas, con tope)';

    public function handle(RoleHistoryAssigner $assigner): int
    {
        if (! Schema::hasTable(RoleAssignments::TABLE) || RoleAssignments::scope() !== 'todo') {
            $this->line('Sin asignación del histórico con IA (roles:classify-history): no se hace nada.');

            return self::SUCCESS;
        }
        ini_set('memory_limit', '1024M');

        $plan = $assigner->plan();
        // Los más recientes primero: plan() recorre por id ascendente.
        $titles = array_slice(array_reverse($plan['titles'], true), 0, max(1, (int) $this->option('max-titles')), true);
        $estimate = $assigner->estimateSync(count($titles));
        $this->table(['Ofertas TI', 'Títulos con rol (IA)', 'Títulos sin rol', 'Se envían', 'Peticiones', 'Costo estimado USD'],
            [[$plan['offers'], $plan['assigned'], count($plan['titles']), count($titles), $estimate['peticiones'], $estimate['usd']]]);

        if ($this->option('dry-run') || $titles === []) {
            return self::SUCCESS;
        }
        if (! AiSettings::enabled()) {
            $this->warn('Interruptor de emergencia: clasificación con IA APAGADA; no se envía nada.');

            return self::SUCCESS;
        }

        $result = $assigner->classifySync($titles);
        if ($result['guardados'] > 0) {
            IndicatorScope::bumpCacheVersion();
        }
        $this->table(['Títulos', 'Guardados', 'Peticiones', 'Con error', 'Tokens entrada', 'Tokens salida', 'Costo USD'],
            [[$result['titulos'], $result['guardados'], $result['peticiones'], $result['errores'], $result['in'], $result['out'], $result['usd']]]);

        return self::SUCCESS;
    }
}
