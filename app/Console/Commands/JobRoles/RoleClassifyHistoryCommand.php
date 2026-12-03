<?php

namespace App\Console\Commands\JobRoles;

use App\Services\AiClassification\AiSettings;
use App\Services\Indicators\IndicatorRefresher;
use App\Services\JobRoles\RoleAssignments;
use App\Services\JobRoles\RoleHistoryAssigner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Asignación de rol a los títulos TI del histórico (Hallazgos por rol), en la copia local (staging). Ver
 * RoleHistoryAssigner y docs/produccion/nuevos_indicadores/FASE1_ROLES.md.
 *
 *   --dry-run   cuenta lo pendiente y estima el costo; no llama a la IA (se puede correr siempre)
 *   --submit    envía lo pendiente a la Batch API. Exige el catálogo aprobado y el interruptor de la IA encendido.
 *   --collect   recoge los lotes terminados, guarda los resultados y recalcula el indicador "roles"
 */
class RoleClassifyHistoryCommand extends Command
{
    protected $signature = 'roles:classify-history
        {--dry-run : solo cuenta y estima el costo}
        {--submit : envía lo pendiente a la Batch API (catálogo aprobado)}
        {--collect : recoge los lotes terminados y guarda los resultados}
        {--limit= : títulos a considerar (prueba)}
        {--max-requests=500 : peticiones (de 50 títulos) por lote}
        {--max-in-flight=4 : lotes en curso a la vez}
        {--catalogo-en-revision : con --submit, envía aunque el catálogo no esté aprobado (autorización expresa)}';

    protected $description = 'Hallazgos por rol: asigna rol y nivel a los títulos TI del histórico con la Batch API (staging)';

    public function handle(RoleHistoryAssigner $assigner): int
    {
        if (! Schema::hasTable(RoleAssignments::TABLE)) {
            $this->error('Faltan las tablas: php artisan migrate --path=database/migrations/2026_12_02_000001_create_job_role_assignment_tables.php --force');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $submit = (bool) $this->option('submit');
        $collect = (bool) $this->option('collect');
        if ($dry + $submit + $collect !== 1) {
            $this->error('Indica una opción: --dry-run, --submit o --collect');

            return self::FAILURE;
        }
        ini_set('memory_limit', '1024M');

        if ($collect) {
            $result = $assigner->collect();
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            if (collect($result)->contains(fn ($r) => is_array($r) && ($r['guardados'] ?? 0) > 0)) {
                foreach (IndicatorRefresher::steps(['roles']) as $step) {
                    $this->line(IndicatorRefresher::label($step) . ' ' . IndicatorRefresher::run($step));
                }
            }
            $this->summary();

            return self::SUCCESS;
        }

        $approved = RoleAssignments::catalogApproved();
        $inReview = (bool) $this->option('catalogo-en-revision');
        if ($submit && ! $approved && ! $inReview) {
            $this->error('El catálogo de roles no está aprobado (módulo Clasificación con IA → Catálogo de roles). No se envía nada (o --catalogo-en-revision, con autorización).');

            return self::FAILURE;
        }
        if ($submit && ! AiSettings::enabled()) {
            $this->warn('Interruptor de emergencia: clasificación con IA APAGADA; no se envía nada.');

            return self::FAILURE;
        }

        $plan = $assigner->plan($this->option('limit') ? (int) $this->option('limit') : null);
        $estimate = $assigner->estimate(count($plan['titles']));
        $this->table(['Ofertas TI', 'Títulos ya asignados (IA)', 'En lotes en curso', 'Genéricos (van por oferta, después)', 'Títulos a enviar', 'Peticiones', 'Costo estimado USD'],
            [[$plan['offers'], $plan['assigned'], $plan['in_flight'], $plan['generic'], count($plan['titles']), $estimate['peticiones'], $estimate['usd']]]);
        if (! $approved && ! $inReview) {
            $this->warn('El catálogo todavía no está aprobado: --submit no enviará nada hasta que lo esté (salvo con --catalogo-en-revision).');
        }
        if ($dry || $plan['titles'] === []) {
            return self::SUCCESS;
        }

        if (! $approved) {
            $this->warn('Envío con el catálogo en revisión (--catalogo-en-revision): al recogerlos, la página usa el histórico y avisa que el catálogo está en revisión.');
        }
        $result = $assigner->submit($plan['titles'], max(1, (int) $this->option('max-requests')), max(1, (int) $this->option('max-in-flight')), $inReview);
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->summary();

        return self::SUCCESS;
    }

    private function summary(): void
    {
        $b = DB::table('job_role_batches')->selectRaw('status, COUNT(*) AS lotes, SUM(items) AS titulos, SUM(cost_usd) AS usd')->groupBy('status')->get();
        $this->table(['Estado', 'Lotes', 'Títulos', 'USD'], $b->map(fn ($r) => [$r->status, $r->lotes, $r->titulos, round((float) $r->usd, 4)])->all());
    }
}
