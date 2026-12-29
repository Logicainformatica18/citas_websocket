<?php

namespace App\Services\JobRoles;

use App\Services\AiClassification\TitleKey;
use App\Services\JobOffers\TitleExclusionMatcher;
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

    /**
     * Origen de los datos que usa el indicador: "todo" en cuanto el histórico tiene rol asignado (filas "ia"), si no
     * "validacion" (la muestra). No depende de que el catálogo esté aprobado: al recoger los lotes, las filas "ia"
     * reemplazan a las de la muestra, así que esperar la aprobación dejaría la página sin datos. Mientras el catálogo
     * esté en revisión, la página lo avisa (catalogApproved()) y, si cambia un rol, se reasignan solo sus títulos.
     */
    public static function scope(): string
    {
        return DB::table(self::TABLE)->where('source', 'ia')->exists() ? 'todo' : 'validacion';
    }

    /**
     * title_key => "job_role_id|nivel[|variante]" de los títulos con un rol ACTIVO, según scope().
     *
     * La clave del título (TitleKey) no tiene el texto entre paréntesis o corchetes, así que agrupa variantes. Si el
     * título que se clasificó lo tiene con contenido (p. ej. "Software Engineer (Industrial Automation / C++)"), el
     * rol vale solo para esa variante: "variante" es su forma normalizada (variant()) y la oferta debe tenerla igual.
     * Sin paréntesis, o con paréntesis de puro ruido (modalidad, género, nivel, porcentaje, código: NOISE), el rol
     * vale para toda la clave. Sin esto, "Software Engineer" heredaba "Automatización Industrial".
     *
     * Cada valor es una cadena "rol|nivel" o "rol|nivel|variante" (no un arreglo): con ≈ 90 000 títulos ocupa la
     * cuarta parte de memoria. Se lee en bloques de 5 000 por title_key. Usar match() para leerlo.
     *
     * Las ofertas con título genérico van aparte, por oferta: "#id" => "rol|nivel" (RoleOfferAssigner).
     *
     * @return array<string, string>
     */
    public static function map(): array
    {
        $q = DB::table(self::TABLE . ' as a')->join('job_roles as r', 'r.id', '=', 'a.job_role_id')
            ->where('r.active', true)->select('a.title_key', 'a.title', 'a.job_role_id', 'a.level');
        if (self::scope() === 'validacion') {
            $q->where('a.source', 'validacion');
        }
        $map = [];
        foreach ($q->lazyById(5000, 'a.title_key', 'title_key') as $r) {
            $variant = self::variant((string) $r->title);
            $map[$r->title_key] = (int) $r->job_role_id . '|' . $r->level
                . ($variant !== TitleKey::normalize((string) $r->title) ? '|' . $variant : '');
        }
        if (RoleOfferAssigner::available() && self::scope() === 'todo') {
            foreach (DB::table(RoleOfferAssigner::TABLE . ' as a')->join('job_roles as r', 'r.id', '=', 'a.job_role_id')
                ->where('r.active', true)->get(['a.job_offer_id', 'a.job_role_id', 'a.level']) as $r) {
                $map['#' . $r->job_offer_id] = (int) $r->job_role_id . '|' . $r->level;
            }
        }

        return $map;
    }

    /** Rol y nivel de una oferta según map(), o null (sin rol o de otra variante del título). */
    public static function match(array $map, string $key, ?string $title, ?int $offerId = null): ?array
    {
        if ($offerId !== null && isset($map["#{$offerId}"])) {   // título genérico, decidido con la descripción
            [$role, $level] = explode('|', $map["#{$offerId}"]);

            return [(int) $role, $level];
        }
        if (! isset($map[$key])) {
            return null;
        }
        $a = explode('|', $map[$key], 3);
        if (isset($a[2]) && self::variant((string) $title) !== $a[2]) {
            return null;
        }

        return [(int) $a[0], $a[1]];
    }

    /** Palabras de un paréntesis que no cambian el rol (modalidad, género, nivel, contrato, códigos). */
    private const NOISE = [
        'remote', 'remoto', 'remota', 'fully', 'worldwide', 'hybrid', 'hibrido', 'hibrida', 'onsite', 'on', 'site', 'office',
        'presencial', 'full', 'part', 'time', 'contract', 'temporary', 'permanent', 'paid', 'gn', 'all', 'genders', 'mensch',
        'senior', 'junior', 'mid', 'level', 'intermediate', 'principal', 'sr', 'jr', 'ssr', 'lead', 'l1', 'l2', 'l3', 'ref',
        'nr', 'a', 'e', 'o', 'k', 'm', 'n', 'w', 'd', 'f', 'h', 'x',
    ];

    /**
     * Título normalizado como TitleKey pero CONSERVANDO el texto entre paréntesis o corchetes que no es ruido
     * (NOISE, números y porcentajes).
     */
    public static function variant(string $title): string
    {
        static $noise = null;
        $noise ??= array_flip(self::NOISE);
        $t = TitleExclusionMatcher::normalize($title);
        $t = preg_replace_callback('/\(([^()]*)\)|\[([^\]]*)\]/u', function ($m) use ($noise) {
            $words = preg_split('/[^\p{L}\p{N}]+/u', ($m[1] ?? '') . ' ' . ($m[2] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            foreach ($words as $w) {
                if (! isset($noise[$w]) && ! ctype_digit($w)) {
                    return ' ' . $m[0] . ' ';
                }
            }

            return ' ';   // solo ruido: como si no estuviera
        }, $t);
        $t = preg_replace('/\b[mwfdhxa]\s*\/\s*[mwfdhxa](\s*\/\s*[mwfdhxa]){0,2}\b/u', ' ', $t);   // m/w/d, h/m, f/m/x
        $t = preg_replace('/[^\p{L}\p{N}+#.\/ ]+/u', ' ', $t);
        $t = preg_replace('/\s+/u', ' ', $t);

        return trim($t, ' ./');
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
