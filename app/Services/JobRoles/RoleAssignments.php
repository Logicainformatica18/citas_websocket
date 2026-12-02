<?php

namespace App\Services\JobRoles;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rol y nivel por título (job_role_title_assignments) y estado de los datos de Hallazgos por rol.
 *
 *  - Mientras el catálogo no esté aprobado, el indicador usa solo la muestra de validación (origen "validacion",
 *    ≈ 1 000 títulos) y la página muestra el aviso de datos preliminares.
 *  - Con el catálogo aprobado y el histórico asignado (origen "ia", roles:classify-history), usa todo.
 *  - Un rol rechazado (inactivo) deja de contar sin tocar las asignaciones.
 */
final class RoleAssignments
{
    public const TABLE = 'job_role_title_assignments';

    public const VALIDATION_FILE = 'database/data/job_roles/validacion_v2.json';

    public const LEVELS = ['practicante' => 'Practicante', 'junior' => 'Junior', 'semi_senior' => 'Semi Senior',
        'senior' => 'Senior', 'lider' => 'Líder', 'sin_dato' => 'Sin dato'];

    public static function available(): bool
    {
        return Schema::hasTable(self::TABLE) && Schema::hasTable('job_roles');
    }

    /** Carga la muestra de validación para los títulos que aún no tienen asignación. Devuelve las filas nuevas. */
    public static function loadValidation(string $file): int
    {
        if (! self::available() || ! is_file($file)) {
            return 0;
        }
        $data = json_decode((string) file_get_contents($file), true);
        $roles = DB::table('job_roles')->pluck('id', 'slug')->all();
        $rows = [];
        foreach ($data['filas'] ?? [] as [$key, $title, , $slug, $level, $conf, $other]) {
            $rows[] = [
                'title_key' => $key, 'title' => mb_substr((string) $title, 0, 500),
                'job_role_id' => $slug !== null ? ($roles[$slug] ?? null) : null,
                'level' => isset(self::LEVELS[$level]) ? $level : 'sin_dato',
                'confidence' => $conf !== null ? max(0, min(100, (int) $conf)) : null,
                'other_role' => $other !== null ? mb_substr((string) $other, 0, 150) : null,
                'source' => 'validacion', 'model' => $data['modelo'] ?? null, 'assigned_at' => ($data['fecha'] ?? null) ?: now(),
            ];
        }
        $n = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            $n += DB::table(self::TABLE)->insertOrIgnore($chunk);
        }

        return $n;
    }

    /** ¿Todos los roles activos están aprobados? (los rechazados quedan inactivos) */
    public static function catalogApproved(): bool
    {
        return DB::table('job_roles')->where('active', true)->exists()
            && ! DB::table('job_roles')->where('active', true)->where('status', '<>', 'aprobado')->exists();
    }

    /** Origen de los datos que usa el indicador: "validacion" (preliminar) o "todo". */
    public static function scope(): string
    {
        return self::catalogApproved() && DB::table(self::TABLE)->where('source', 'ia')->exists() ? 'todo' : 'validacion';
    }

    /**
     * title_key => [job_role_id, nivel] de los títulos con un rol ACTIVO, según scope().
     *
     * @return array<string, array{0:int, 1:string}>
     */
    public static function map(): array
    {
        $q = DB::table(self::TABLE . ' as a')->join('job_roles as r', 'r.id', '=', 'a.job_role_id')
            ->where('r.active', true)->select('a.title_key', 'a.job_role_id', 'a.level');
        if (self::scope() === 'validacion') {
            $q->where('a.source', 'validacion');
        }
        $map = [];
        foreach ($q->cursor() as $r) {
            $map[$r->title_key] = [(int) $r->job_role_id, $r->level];
        }

        return $map;
    }

    /** Resumen para la página y el módulo. */
    public static function stats(): array
    {
        $by = DB::table(self::TABLE)->selectRaw('source, COUNT(*) AS n, SUM(job_role_id IS NULL) AS sin_rol')->groupBy('source')->get()->keyBy('source');
        $roles = DB::table('job_roles')->where('active', true)->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->all();

        return [
            'scope' => self::scope(),
            'catalog_approved' => self::catalogApproved(),
            'catalog' => ['activos' => array_sum($roles), 'aprobados' => (int) ($roles['aprobado'] ?? 0), 'propuestos' => (int) ($roles['propuesto'] ?? 0)],
            'titles_validation' => (int) ($by['validacion']->n ?? 0),
            'titles_ia' => (int) ($by['ia']->n ?? 0),
        ];
    }
}
