<?php

namespace App\Services\JobRoles;

use App\Models\JobRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Catálogo de roles (PLAN_RANKINGS.md, Bloque 12): carga inicial, lectura con nombres de carrera, validación y
 * aplicación de cambios (desde el Excel de revisión o la consola) con historial en job_role_changes.
 * Nunca borra roles: "Rechazado" los deja inactivos.
 */
class RoleCatalog
{
    public const KINDS = ['carrera' => 'Con carrera ISIL', 'emergente' => 'Oportunidad emergente', 'transversal' => 'Transversal'];

    public const STATUSES = ['propuesto' => 'Propuesto', 'aprobado' => 'Aprobado', 'rechazado' => 'Rechazado'];

    /** Campos que se pueden cambiar desde la revisión. */
    public const EDITABLE = ['name', 'family', 'kind', 'career_id', 'career2_id', 'description', 'examples', 'status', 'review_note'];

    /** Carga la propuesta inicial si el catálogo está vacío (lo llama la migración). Devuelve los roles creados. */
    public static function seedIfEmpty(string $file): int
    {
        if (! Schema::hasTable('job_roles') || DB::table('job_roles')->exists() || ! is_file($file)) {
            return 0;
        }
        $data = json_decode((string) file_get_contents($file), true);
        $careers = DB::table('careers')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $n = 0;
        DB::transaction(function () use ($data, $careers, &$n) {
            foreach ($data['roles'] ?? [] as $i => $r) {
                // Una carrera que no existe en esta base queda vacía (la revisión la completa)
                $c1 = in_array((int) ($r['carrera'] ?? 0), $careers, true) ? (int) $r['carrera'] : null;
                $c2 = in_array((int) ($r['carrera2'] ?? 0), $careers, true) ? (int) $r['carrera2'] : null;
                $id = DB::table('job_roles')->insertGetId([
                    'slug' => $r['slug'], 'name' => $r['nombre'], 'family' => $r['familia'], 'kind' => $r['tipo'],
                    'career_id' => $c1, 'career2_id' => $c2, 'description' => $r['descripcion'] ?? null,
                    'examples' => $r['ejemplos'] ?? null, 'rationale' => $r['motivo'] ?? null,
                    'tech_position_ids' => json_encode($r['tech_positions'] ?? []), 'status' => 'propuesto',
                    'active' => true, 'sort' => ($i + 1) * 10, 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('job_role_changes')->insert([
                    'job_role_id' => $id, 'field' => 'creado', 'new_value' => $r['nombre'], 'source' => 'semilla',
                    'user' => 'catalogo_v' . ($data['version'] ?? 1), 'created_at' => now(),
                ]);
                $n++;
            }
        });

        return $n;
    }

    /** @return array<int, string> id => nombre de las carreras activas */
    public static function careers(): array
    {
        return DB::table('careers')->where('active', 1)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Roles con nombres de carrera, en el orden del catálogo. */
    public static function rows(bool $onlyActive = false): array
    {
        $careers = DB::table('careers')->pluck('name', 'id')->all();
        $q = JobRole::query()->orderBy('sort')->orderBy('id');
        if ($onlyActive) {
            $q->where('active', true);
        }

        return $q->get()->map(fn (JobRole $r) => [
            'id' => $r->id, 'slug' => $r->slug, 'name' => $r->name, 'family' => $r->family, 'kind' => $r->kind,
            'kind_label' => self::KINDS[$r->kind] ?? $r->kind,
            'career_id' => $r->career_id, 'career' => $careers[$r->career_id] ?? null,
            'career2_id' => $r->career2_id, 'career2' => $careers[$r->career2_id] ?? null,
            'description' => $r->description, 'examples' => $r->examples, 'rationale' => $r->rationale,
            'status' => $r->status, 'status_label' => self::STATUSES[$r->status] ?? $r->status, 'active' => $r->active,
            'review_note' => $r->review_note, 'reviewed_by' => $r->reviewed_by,
            'reviewed_at' => $r->reviewed_at?->setTimezone('America/Lima')->format('d/m/Y H:i'),
        ])->all();
    }

    /** Totales para las tarjetas del módulo. */
    public static function stats(): array
    {
        $rows = collect(self::rows());
        $active = $rows->where('active', true);
        $byCareer = $active->where('kind', 'carrera')->groupBy('career')->map->count()->sortKeys()->all();

        return [
            'total' => $active->count(),
            'aprobados' => $active->where('status', 'aprobado')->count(),
            'por_revisar' => $active->where('status', 'propuesto')->count(),
            'rechazados' => $rows->where('status', 'rechazado')->count(),
            'con_carrera' => $active->where('kind', 'carrera')->count(),
            'emergentes' => $active->where('kind', 'emergente')->count(),
            'transversales' => $active->where('kind', 'transversal')->count(),
            'por_carrera' => $byCareer,
            'last_change' => optional(DB::table('job_role_changes')->where('source', '<>', 'semilla')->orderByDesc('id')->first(), fn ($c) => [
                'user' => $c->user, 'at' => \Carbon\Carbon::parse($c->created_at)->setTimezone('America/Lima')->format('d/m/Y H:i'),
            ]),
        ];
    }

    /**
     * Compara filas revisadas (ya traducidas a ids) con el catálogo. Cada fila: id (null = rol nuevo) + campos de
     * EDITABLE. Devuelve los cambios y los errores por fila, sin aplicar nada.
     *
     * @param  array<int, array{row: int, id: ?int}+array<string, mixed>>  $rows
     * @return array{nuevos: array, cambios: array, sin_cambios: int, errores: array}
     */
    public static function diff(array $rows): array
    {
        $current = JobRole::query()->get()->keyBy('id');
        $careers = DB::table('careers')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $out = ['nuevos' => [], 'cambios' => [], 'sin_cambios' => 0, 'errores' => []];
        $names = [];
        foreach ($rows as $r) {
            $errors = self::validate($r, $careers);
            $key = Str::lower(trim((string) ($r['name'] ?? '')));
            if ($key !== '' && isset($names[$key])) {
                $errors[] = "El nombre se repite en la fila {$names[$key]}";
            }
            $names[$key] = $r['row'];
            if ($r['id'] !== null && ! $current->has($r['id'])) {
                $errors[] = "No existe un rol con ID {$r['id']} (para crear uno nuevo deja el ID vacío)";
            }
            if ($errors !== []) {
                $out['errores'][] = ['row' => $r['row'], 'name' => $r['name'] ?? '', 'errors' => $errors];
                continue;
            }
            if ($r['id'] === null) {
                $out['nuevos'][] = $r;
                continue;
            }
            $role = $current[$r['id']];
            $changes = [];
            foreach (self::EDITABLE as $f) {
                $old = $role->getAttribute($f);
                $new = $r[$f] ?? null;
                if ((string) ($old ?? '') !== (string) ($new ?? '')) {
                    $changes[$f] = ['old' => $old, 'new' => $new];
                }
            }
            if ($changes === []) {
                $out['sin_cambios']++;
            } else {
                $out['cambios'][] = ['id' => $role->id, 'row' => $r['row'], 'name' => $role->name, 'changes' => $changes];
            }
        }

        return $out;
    }

    /**
     * Aplica un diff ya revisado (sin errores) en una transacción y deja el historial. Después encola la reclasificación
     * de los títulos afectados (RoleReclassifier); "reclasificar" trae cuántos son y su costo estimado.
     */
    public static function apply(array $diff, string $source, string $user): array
    {
        if ($diff['errores'] !== []) {
            throw new \RuntimeException('Hay filas con errores: corrígelas antes de aplicar.');
        }
        $now = now();
        $created = 0;
        $updated = 0;
        DB::transaction(function () use ($diff, $source, $user, $now, &$created, &$updated) {
            $maxSort = (int) DB::table('job_roles')->max('sort');
            foreach ($diff['nuevos'] as $r) {
                $slug = self::uniqueSlug((string) $r['name']);
                $status = $r['status'] ?? 'propuesto';
                $id = DB::table('job_roles')->insertGetId(array_merge(self::only($r), [
                    'slug' => $slug, 'status' => $status, 'active' => $status !== 'rechazado', 'sort' => $maxSort += 10,
                    'reviewed_by' => $status !== 'propuesto' ? $user : null, 'reviewed_at' => $status !== 'propuesto' ? $now : null,
                    'tech_position_ids' => json_encode([]), 'created_at' => $now, 'updated_at' => $now,
                ]));
                self::log($id, 'creado', null, $r['name'], $source, $user, $now);
                $created++;
            }
            foreach ($diff['cambios'] as $c) {
                $set = ['updated_at' => $now, 'reviewed_by' => $user, 'reviewed_at' => $now];
                foreach ($c['changes'] as $f => $v) {
                    $set[$f] = $v['new'];
                    self::log($c['id'], $f, $v['old'], $v['new'], $source, $user, $now);
                }
                if (isset($c['changes']['status'])) {
                    $set['active'] = $c['changes']['status']['new'] !== 'rechazado';
                }
                DB::table('job_roles')->where('id', $c['id'])->update($set);
                $updated++;
            }
        });

        return ['creados' => $created, 'actualizados' => $updated, 'reclasificar' => RoleReclassifier::dispatch()];
    }

    private static function validate(array $r, array $careers): array
    {
        $e = [];
        if (trim((string) ($r['name'] ?? '')) === '') {
            $e[] = 'Falta el nombre del rol';
        }
        if (trim((string) ($r['family'] ?? '')) === '') {
            $e[] = 'Falta la familia';
        }
        if (! array_key_exists((string) ($r['kind'] ?? ''), self::KINDS)) {
            $e[] = 'Tipo no válido (usa la lista: ' . implode(', ', self::KINDS) . ')';
        }
        if (! array_key_exists((string) ($r['status'] ?? ''), self::STATUSES)) {
            $e[] = 'Estado no válido (usa la lista: ' . implode(', ', self::STATUSES) . ')';
        }
        foreach (['career_id' => 'principal', 'career2_id' => 'secundaria'] as $f => $label) {
            if (($r[$f] ?? null) === false) {
                $e[] = "La carrera {$label} no está en la lista de carreras";
            } elseif (($r[$f] ?? null) !== null && ! in_array((int) $r[$f], $careers, true)) {
                $e[] = "La carrera {$label} no existe";
            }
        }
        if (($r['kind'] ?? null) === 'carrera' && empty($r['career_id'])) {
            $e[] = "Un rol 'Con carrera ISIL' necesita carrera principal (si ninguna lo cubre, el tipo es 'Oportunidad emergente')";
        }
        if (in_array($r['kind'] ?? null, ['emergente', 'transversal'], true) && ! empty($r['career_id'])) {
            $e[] = 'Un rol emergente o transversal no lleva carrera principal (puedes indicar una carrera secundaria afín)';
        }
        if (! empty($r['career_id']) && ($r['career_id'] ?? null) === ($r['career2_id'] ?? null)) {
            $e[] = 'La carrera secundaria es igual a la principal';
        }
        foreach (['name' => 150, 'family' => 80, 'description' => 500, 'review_note' => 500] as $f => $max) {
            if (mb_strlen((string) ($r[$f] ?? '')) > $max) {
                $e[] = "El campo {$f} supera {$max} caracteres";
            }
        }

        return $e;
    }

    private static function only(array $r): array
    {
        return array_intersect_key($r, array_flip(self::EDITABLE));
    }

    private static function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 70, '');
        $slug = $base;
        for ($i = 2; DB::table('job_roles')->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    private static function log(int $id, string $field, $old, $new, string $source, string $user, $now): void
    {
        DB::table('job_role_changes')->insert([
            'job_role_id' => $id, 'field' => $field,
            'old_value' => $old === null ? null : (string) $old, 'new_value' => $new === null ? null : (string) $new,
            'source' => $source, 'user' => mb_substr($user, 0, 150), 'created_at' => $now,
        ]);
    }
}
