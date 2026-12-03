<?php

namespace App\Console\Commands\JobRoles;

use App\Services\JobRoles\RoleAssignments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Exporta job_role_title_assignments a un archivo JSON por líneas (gzip) para llevarlo a QA o producción con
 * roles:import-assignments. El rol va por slug (job_roles.slug), no por id: los ids pueden diferir entre entornos.
 * Primera línea: cabecera {generado, origen, columnas}; luego una fila (arreglo) por línea. Se escribe en bloques de
 * 1 000 filas, así no depende del límite de memoria (≈ 90 000 títulos).
 *
 *   php artisan roles:export-assignments                      → storage/app/role_batches/asignaciones_<fecha>.jsonl.gz
 *   php artisan roles:export-assignments --source=ia --file=/ruta/archivo.jsonl.gz
 */
class RoleExportAssignmentsCommand extends Command
{
    protected $signature = 'roles:export-assignments
        {--source=ia : ia, validacion o todo}
        {--file= : ruta del archivo (.jsonl.gz)}';

    protected $description = 'Hallazgos por rol: exporta la asignación de rol por título (por title_key y slug del rol)';

    public function handle(): int
    {
        $source = (string) $this->option('source');
        $file = $this->option('file') ?: storage_path('app/role_batches/asignaciones_' . now()->format('Ymd_His') . '.jsonl.gz');
        @mkdir(dirname($file), 0775, true);

        $slugs = DB::table('job_roles')->pluck('slug', 'id')->all();
        $gz = gzopen($file, 'wb6');
        gzwrite($gz, json_encode(['generado' => now()->toDateTimeString(), 'origen' => $source,
            'columnas' => ['title_key', 'title', 'rol', 'level', 'confidence', 'other_role', 'source', 'model', 'assigned_at']]) . "\n");
        $n = 0;
        $q = DB::table(RoleAssignments::TABLE);
        if ($source !== 'todo') {
            $q->where('source', $source);
        }
        foreach ($q->lazyById(1000, 'title_key') as $r) {
            gzwrite($gz, json_encode([$r->title_key, $r->title, $r->job_role_id ? ($slugs[$r->job_role_id] ?? null) : null, $r->level,
                $r->confidence, $r->other_role, $r->source, $r->model, $r->assigned_at], JSON_UNESCAPED_UNICODE) . "\n");
            $n++;
        }
        gzclose($gz);
        $this->info(sprintf('%d asignaciones (%s) → %s (%.1f MB)', $n, $source, $file, filesize($file) / 1048576));

        return self::SUCCESS;
    }
}
