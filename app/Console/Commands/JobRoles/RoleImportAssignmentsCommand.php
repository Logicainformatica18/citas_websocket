<?php

namespace App\Console\Commands\JobRoles;

use App\Services\Indicators\IndicatorRefresher;
use App\Services\JobRoles\RoleAssignments;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Importa el archivo de roles:export-assignments en job_role_title_assignments, por title_key. Idempotente.
 *
 *  - Rol por slug: si el slug no existe en este entorno, la fila se omite (se informa).
 *  - Una fila "ia" reemplaza a la de "validacion" del mismo título; una de "validacion" nunca pisa a una "ia".
 *  - Bloques de --chunk filas, cada uno en su transacción, con reintento ante deadlock (1213) o espera de bloqueo
 *    (1205): hasta 5 intentos con espera creciente. No borra nada.
 *
 *   php artisan roles:import-assignments storage/app/role_batches/asignaciones_<fecha>.json.gz --dry-run
 *   php artisan roles:import-assignments storage/app/role_batches/asignaciones_<fecha>.json.gz
 *   (con --refresh recalcula el indicador "roles" al terminar)
 */
class RoleImportAssignmentsCommand extends Command
{
    protected $signature = 'roles:import-assignments
        {file : archivo .json.gz de roles:export-assignments}
        {--dry-run : solo cuenta}
        {--chunk=500 : filas por transacción}
        {--refresh : recalcula el indicador "roles" al terminar}';

    protected $description = 'Hallazgos por rol: importa la asignación de rol por título (upsert por title_key, con reintento ante deadlocks)';

    public function handle(): int
    {
        if (! Schema::hasTable(RoleAssignments::TABLE)) {
            $this->error('Faltan las tablas: php artisan migrate --path=database/migrations/2026_12_02_000001_create_job_role_assignment_tables.php --force');

            return self::FAILURE;
        }
        $file = (string) $this->argument('file');
        $raw = is_file($file) ? file_get_contents($file) : false;
        $data = $raw === false ? null : json_decode(str_ends_with($file, '.gz') ? (string) gzdecode($raw) : $raw, true);
        if (! is_array($data) || ! isset($data['filas'])) {
            $this->error("No se pudo leer {$file}");

            return self::FAILURE;
        }

        $roles = DB::table('job_roles')->pluck('id', 'slug')->all();
        $stats = ['filas' => count($data['filas']), 'sin_rol_en_este_entorno' => 0, 'escritas' => 0, 'reintentos' => 0];
        $missing = [];
        $rows = [];
        foreach ($data['filas'] as [$key, $title, $slug, $level, $conf, $other, $source, $model, $at]) {
            if ($slug !== null && ! isset($roles[$slug])) {
                $stats['sin_rol_en_este_entorno']++;
                $missing[$slug] = true;

                continue;
            }
            $rows[] = ['title_key' => $key, 'title' => mb_substr((string) $title, 0, 500), 'job_role_id' => $slug !== null ? $roles[$slug] : null,
                'level' => isset(RoleAssignments::LEVELS[$level]) ? $level : 'sin_dato', 'confidence' => $conf,
                'other_role' => $other, 'source' => $source === 'ia' ? 'ia' : 'validacion', 'model' => $model, 'assigned_at' => $at];
        }
        if ($this->option('dry-run')) {
            $this->line(json_encode($stats + ['a_escribir' => count($rows), 'slugs_faltantes' => array_keys($missing)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar(count($rows));
        foreach (array_chunk($rows, max(1, (int) $this->option('chunk'))) as $chunk) {
            $stats['escritas'] += $this->retry(function () use ($chunk) {
                return DB::transaction(function () use ($chunk) {
                    $ia = array_values(array_filter($chunk, fn ($r) => $r['source'] === 'ia'));
                    $val = array_values(array_filter($chunk, fn ($r) => $r['source'] !== 'ia'));
                    $n = 0;
                    if ($ia) {   // "ia" gana siempre
                        $n += DB::table(RoleAssignments::TABLE)->upsert($ia, ['title_key'],
                            ['title', 'job_role_id', 'level', 'confidence', 'other_role', 'source', 'model', 'assigned_at']);
                    }
                    if ($val) {  // "validacion" solo donde no hay nada
                        $n += DB::table(RoleAssignments::TABLE)->insertOrIgnore($val);
                    }

                    return $n;
                });
            }, $stats['reintentos']);
            $bar->advance(count($chunk));
        }
        $bar->finish();
        $this->newLine();
        $this->line(json_encode($stats + ['slugs_faltantes' => array_keys($missing)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        if ($this->option('refresh')) {
            foreach (IndicatorRefresher::steps(['roles']) as $step) {
                $this->line(IndicatorRefresher::label($step) . ' ' . IndicatorRefresher::run($step));
            }
        }

        return self::SUCCESS;
    }

    /** Reintenta ante deadlock (1213) o espera de bloqueo (1205), con espera creciente. */
    private function retry(callable $fn, int &$retries, int $tries = 5): int
    {
        for ($i = 1; ; $i++) {
            try {
                return (int) $fn();
            } catch (QueryException $e) {
                if ($i >= $tries || ! in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true)) {
                    throw $e;
                }
                $retries++;
                usleep(250000 * $i);
            }
        }
    }
}
