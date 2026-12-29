<?php

namespace App\Jobs;

use App\Services\AiClassification\AiSettings;
use App\Services\JobRoles\RoleReclassifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Reclasificación por cambios del catálogo de roles: UNA petición a la IA por Job y encola el siguiente (menos que el
 * retry_after = 90 de la cola database). Al final encola el recálculo de los indicadores. Cola por defecto.
 */
class ReclassifyRolesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 170;

    public int $tries = 1;

    /** @param list<int> $force roles cuyos títulos se revisan aunque sigan activos */
    public function __construct(
        public string $stage,
        public string $after = '',
        public array $force = [],
        public array $totals = ['hechos' => 0, 'cambiados' => 0, 'errores' => 0, 'usd' => 0.0],
    ) {
    }

    public function handle(RoleReclassifier $service): void
    {
        AiSettings::flush();   // el worker vive horas: lee el interruptor en cada Job
        if (! AiSettings::enabled()) {
            Log::warning('[ROLES] Reclasificación detenida: IA apagada. Se retoma con roles:reclassify.', $this->totals);
            $this->finish();

            return;
        }
        $timeout = config('ai_classification.http_timeout');
        config(['ai_classification.http_timeout' => 40]);   // los 2 intentos caben en retry_after
        try {
            $r = $service->step($this->stage, $this->after, $this->force);
        } finally {
            config(['ai_classification.http_timeout' => $timeout]);
        }
        if ($r === null) {
            Log::info('[ROLES] Reclasificación terminada', $this->totals);
            $this->finish();

            return;
        }
        $t = $this->totals;
        self::dispatch($r['stage'], $r['after'], $this->force, [
            'hechos' => $t['hechos'] + $r['hechos'],
            'cambiados' => $t['cambiados'] + $r['cambiados'],
            'errores' => $t['errores'] + ($r['error'] === null ? 0 : 1),
            'usd' => round($t['usd'] + $r['usd'], 5),
        ]);
    }

    private function finish(): void
    {
        if ($this->totals['hechos'] > 0) {
            RoleReclassifier::finish();
        }
    }
}
