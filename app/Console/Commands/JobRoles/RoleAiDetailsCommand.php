<?php

namespace App\Console\Commands\JobRoles;

use App\Services\AiClassification\AiSettings;
use App\Services\JobRoles\RoleAiDetail;
use Illuminate\Console\Command;
use Throwable;

/**
 * Detalle con IA de los roles de "Hallazgos por rol" (RoleAiDetail), con llamadas directas y uno por uno.
 *
 *   php artisan roles:ai-details --estimate             costo de los roles que faltan o cambiaron, sin llamar a la IA
 *   php artisan roles:ai-details --role=ingeniero-de-datos --force
 *   php artisan roles:ai-details                        genera los que faltan o cambiaron
 *   php artisan roles:ai-details --auto                 en jobs:run-all: no hace nada hasta la primera generación completa,
 *                                                       y después actualiza como mucho --max por corrida
 *
 * Lo editado por I+D se conserva siempre, también con --force.
 */
class RoleAiDetailsCommand extends Command
{
    protected $signature = 'roles:ai-details
        {--role=* : solo estos roles (slug)}
        {--force : regenerar aunque los datos no hayan cambiado}
        {--estimate : solo cuenta y estima el costo}
        {--auto : modo diario (jobs:run-all), con tope}
        {--max=10 : máximo de roles por corrida con --auto}';

    protected $description = 'Hallazgos por rol: redacta con IA el detalle de los roles que faltan o cuyos datos cambiaron';

    public function handle(RoleAiDetail $service): int
    {
        if (! RoleAiDetail::available()) {
            $this->warn('Falta la tabla job_role_ai_details (migración 2026_12_17_000002).');

            return self::SUCCESS;
        }
        $roles = RoleAiDetail::roles((array) $this->option('role'));
        if ($roles === []) {
            $this->error('No hay roles activos con ese nombre.');

            return self::FAILURE;
        }
        $why = $this->option('force') ? array_fill_keys(array_keys($roles), 'regeneración pedida') : $service->stale($roles);
        if ($this->option('auto')) {
            // La primera generación se lanza a mano (después de revisar los ejemplos)
            $missing = count(array_filter($why, fn ($w) => $w === 'sin detalle'));
            if ($missing > count($roles) / 2) {
                $this->line('Detalle de roles sin generar todavía: primero roles:ai-details a mano.');

                return self::SUCCESS;
            }
            $why = array_slice($why, 0, max(1, (int) $this->option('max')), true);
        }
        $pending = array_intersect_key($roles, $why);
        $estimate = $service->estimate($pending);
        $this->line(sprintf('Roles por generar: %d de %d. Costo estimado: %.3f USD (%s).', count($pending), count($roles), $estimate['usd'], $estimate['model']));
        if ($this->option('estimate') || $pending === []) {
            return self::SUCCESS;
        }
        if (! AiSettings::enabled()) {
            $this->warn('Interruptor de emergencia: IA APAGADA; no se genera nada.');

            return self::SUCCESS;
        }

        $usd = 0.0;
        $failed = 0;
        $i = 0;
        foreach ($pending as $id => $role) {
            $i++;
            try {
                $r = $service->generate($role);
                $usd += $r['usd'];
                $this->line(sprintf('[%d/%d] %s (%s): %.4f USD', $i, count($pending), $role->name, $why[$id], $r['usd']));
            } catch (Throwable $e) {
                $failed++;
                $this->error(sprintf('[%d/%d] %s', $i, count($pending), $e->getMessage()));
            }
        }
        $this->info(sprintf('Listo: %d generados, %d con error. Costo real: %.4f USD.', count($pending) - $failed, $failed, $usd + $service->proposalsUsd));

        return $failed && ! $this->option('auto') ? self::FAILURE : self::SUCCESS;
    }
}
