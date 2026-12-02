<?php

namespace App\Console\Commands\JobRoles;

use App\Services\JobRoles\RoleAssignments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Exporta job_role_title_assignments a un archivo JSON (gzip) para llevarlo a QA o producción con
 * roles:import-assignments. El rol va por slug (job_roles.slug), no por id: los ids pueden diferir entre entornos.
 *
 *   php artisan roles:export-assignments                      → storage/app/role_batches/asignaciones_<fecha>.json.gz
 *   php artisan roles:export-assignments --source=ia --file=/ruta/archivo.json.gz
 */
class RoleExportAssignmentsCommand extends Command
{
    protected $signature = 'roles:export-assignments
        {--source=ia : ia, validacion o todo}
        {--file= : ruta del archivo (.json.gz)}';

    protected $description = 'Hallazgos por rol: exporta la asignación de rol por título (por title_key y slug del rol)';

    public function handle(): int
    {
        $source = (string) $this->option('source');
        $file = $this->option('file') ?: storage_path('app/role_batches/asignaciones_' . now()->format('Ymd_His') . '.json.gz');
        @mkdir(dirname($file), 0775, true);

        $slugs = DB::table('job_roles')->pluck('slug', 'id')->all();
        $q = DB::table(RoleAssignments::TABLE)->orderBy('title_key');
        if ($source !== 'todo') {
            $q->where('source', $source);
        }
        $rows = [];
        foreach ($q->cursor() as $r) {
            $rows[] = [$r->title_key, $r->title, $r->job_role_id ? ($slugs[$r->job_role_id] ?? null) : null, $r->level,
                $r->confidence, $r->other_role, $r->source, $r->model, $r->assigned_at];
        }
        $json = json_encode(['generado' => now()->toDateTimeString(), 'origen' => $source,
            'columnas' => ['title_key', 'title', 'rol', 'level', 'confidence', 'other_role', 'source', 'model', 'assigned_at'],
            'filas' => $rows], JSON_UNESCAPED_UNICODE);
        file_put_contents($file, gzencode($json, 6));
        $this->info(sprintf('%d asignaciones (%s) → %s (%.1f MB)', count($rows), $source, $file, filesize($file) / 1048576));

        return self::SUCCESS;
    }
}
