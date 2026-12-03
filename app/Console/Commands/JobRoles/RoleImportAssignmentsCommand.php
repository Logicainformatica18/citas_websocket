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
 * Lee el archivo por líneas (.jsonl.gz; también acepta el formato anterior {"filas": [...]}), así no depende del
 * límite de memoria.
 *
 *  - Rol por slug: si el slug no existe en este entorno, la fila se omite (se informa).
 *  - Una fila "ia" reemplaza a la de "validacion" del mismo título; una de "validacion" nunca pisa a una "ia".
 *  - Bloques de --chunk filas, cada uno en su transacción, con reintento ante deadlock (1213) o espera de bloqueo
 *    (1205): hasta 5 intentos con espera creciente. No borra nada.
 *
 *   php artisan roles:import-assignments storage/app/role_batches/asignaciones_<fecha>.jsonl.gz --dry-run
 *   php artisan roles:import-assignments storage/app/role_batches/asignaciones_<fecha>.jsonl.gz
 *   (con --refresh recalcula el indicador "roles" al terminar)
 */
class RoleImportAssignmentsCommand extends Command
{
    protected $signature = 'roles:import-assignments
        {file : archivo .jsonl.gz de roles:export-assignments}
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
        $gz = is_file($file) ? gzopen($file, 'rb') : false;   // gzopen también lee archivos sin comprimir
        if ($gz === false) {
            $this->error("No se pudo leer {$file}");

            return self::FAILURE;
        }

        $roles = DB::table('job_roles')->pluck('id', 'slug')->all();
        $dry = (bool) $this->option('dry-run');
        $size = max(1, (int) $this->option('chunk'));
        $stats = ['filas' => 0, 'sin_rol_en_este_entorno' => 0, 'a_escribir' => 0, 'escritas' => 0, 'reintentos' => 0];
        $missing = [];
        $chunk = [];
        $flush = function () use (&$chunk, &$stats, $dry) {
            if ($chunk && ! $dry) {
                $stats['escritas'] += $this->retry(fn () => $this->write($chunk), $stats['reintentos']);
            }
            $chunk = [];
        };
        $take = function (array $row) use (&$chunk, &$stats, &$missing, $roles, $size, $flush) {
            [$key, $title, $slug, $level, $conf, $other, $source, $model, $at] = array_pad($row, 9, null);
            $stats['filas']++;
            if ($slug !== null && ! isset($roles[$slug])) {
                $stats['sin_rol_en_este_entorno']++;
                $missing[$slug] = true;

                return;
            }
            $stats['a_escribir']++;
            $chunk[] = ['title_key' => $key, 'title' => mb_substr((string) $title, 0, 500), 'job_role_id' => $slug !== null ? $roles[$slug] : null,
                'level' => isset(RoleAssignments::LEVELS[$level]) ? $level : 'sin_dato', 'confidence' => $conf,
                'other_role' => $other, 'source' => $source === 'ia' ? 'ia' : 'validacion', 'model' => $model, 'assigned_at' => $at];
            if (count($chunk) >= $size) {
                $flush();
            }
        };

        $first = true;
        $legacy = '';
        while (($line = gzgets($gz)) !== false) {
            if ($legacy !== '' || ($first && str_contains($line, '"filas":'))) {
                $legacy .= $line;   // formato anterior: un solo JSON con "filas"

                continue;
            }
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $data = json_decode($line, true);
            if ($first && is_array($data) && ! array_is_list($data)) {   // cabecera
                $first = false;

                continue;
            }
            $first = false;
            if (! is_array($data)) {
                $this->error("Línea ilegible en {$file}: " . mb_substr($line, 0, 80));
                gzclose($gz);

                return self::FAILURE;
            }
            $take($data);
        }
        gzclose($gz);
        if ($legacy !== '') {
            foreach ((json_decode($legacy, true)['filas'] ?? []) as $row) {
                $take($row);
            }
        }
        $flush();

        $this->line(json_encode($stats + ['slugs_faltantes' => array_keys($missing)] + ($dry ? ['dry_run' => true] : []), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        if ($dry) {
            return self::SUCCESS;
        }

        if ($this->option('refresh')) {
            foreach (IndicatorRefresher::steps(['roles']) as $step) {
                $this->line(IndicatorRefresher::label($step) . ' ' . IndicatorRefresher::run($step));
            }
        }

        return self::SUCCESS;
    }

    /** Un bloque en una transacción: "ia" gana siempre; "validacion" solo donde no hay nada. */
    private function write(array $chunk): int
    {
        return DB::transaction(function () use ($chunk) {
            $ia = array_values(array_filter($chunk, fn ($r) => $r['source'] === 'ia'));
            $val = array_values(array_filter($chunk, fn ($r) => $r['source'] !== 'ia'));
            $n = 0;
            if ($ia) {
                $n += DB::table(RoleAssignments::TABLE)->upsert($ia, ['title_key'],
                    ['title', 'job_role_id', 'level', 'confidence', 'other_role', 'source', 'model', 'assigned_at']);
            }
            if ($val) {
                $n += DB::table(RoleAssignments::TABLE)->insertOrIgnore($val);
            }

            return $n;
        });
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
