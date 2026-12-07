<?php

namespace App\Services\JobSources\Import;

use App\Models\SourceStatus;
use App\Services\JobSources\JobSource;
use App\Services\JobSources\Sources\ArbeitsagenturSource;
use App\Services\JobSources\Sources\AshbySource;
use App\Services\JobSources\Sources\AtsSource;
use App\Services\JobSources\Sources\FindworkSource;
use App\Services\JobSources\Sources\HirelineSource;
use App\Services\JobSources\Sources\InfoJobsSource;
use App\Services\JobSources\Sources\LeverSource;
use App\Services\JobSources\Sources\SmartRecruitersSource;
use App\Services\JobSources\Sources\WorkableSource;
use App\Services\JobSources\Sources\WorkingNomadsSource;
use Illuminate\Support\Facades\Schema;

/**
 * Fuentes aprobadas para importar (fase 2) y su configuración por defecto.
 *
 * La configuración vive en administración (Comandos Fuentes, tabla source_status, una fila por fuente con
 * el mismo nombre que job_offers.source): columna config (JSON) para límite, empresas y consultas, y
 * api_key para las que la necesitan. ensureRows() crea las filas que falten con estos valores.
 */
final class ImportableSources
{
    /**
     * key => [clase, requiere key, config por defecto]
     *   limit:     máximo de ofertas nuevas por corrida
     *   companies: (ATS) una empresa por línea, "slug" o "slug:pe,mx" (solo esos países)
     *   queries:   consultas que se recorren (fuentes con búsqueda)
     */
    private const SOURCES = [
        'lever'           => [LeverSource::class, false, ['limit' => 100]],
        'ashby'           => [AshbySource::class, false, ['limit' => 100]],
        'smartrecruiters' => [SmartRecruitersSource::class, false, ['limit' => 80]],
        'workable'        => [WorkableSource::class, false, ['limit' => 40]],
        'hireline'        => [HirelineSource::class, false, ['limit' => 40, 'pages' => 3]],
        'arbeitsagentur'  => [ArbeitsagenturSource::class, false, ['limit' => 50, 'queries' => ['Softwareentwickler', 'Developer', 'Data Engineer', 'DevOps', 'IT-Administrator']]],
        'workingnomads'   => [WorkingNomadsSource::class, false, ['limit' => 50]],
        'infojobs'        => [InfoJobsSource::class, true, ['limit' => 50, 'queries' => ['desarrollador', 'programador', 'data engineer', 'devops']]],
        'findwork'        => [FindworkSource::class, true, ['limit' => 50, 'queries' => ['developer', 'engineer', 'data']]],
    ];

    /** @return array<int, string> */
    public static function keys(): array
    {
        return array_keys(self::SOURCES);
    }

    public static function make(string $key): ?JobSource
    {
        $class = self::SOURCES[strtolower($key)][0] ?? null;

        return $class ? new $class() : null;
    }

    public static function needsKey(string $key): bool
    {
        return self::SOURCES[strtolower($key)][1] ?? false;
    }

    /** Config por defecto (las ATS incluyen su lista inicial de empresas). */
    public static function defaults(string $key): array
    {
        $config = self::SOURCES[strtolower($key)][2] ?? [];
        $source = self::make($key);
        if ($source instanceof AtsSource) {
            $config['companies'] = $source->defaultCompanies();
        }

        return $config;
    }

    public static function hasConfigColumn(): bool
    {
        static $has = null;

        return $has ??= Schema::hasTable('source_status') && Schema::hasColumn('source_status', 'config');
    }

    /** Fila de administración de la fuente (la crea con la config por defecto si falta). */
    public static function row(string $key): ?SourceStatus
    {
        $source = self::make($key);
        if (! $source || ! Schema::hasTable('source_status')) {
            return null;
        }
        $row = SourceStatus::firstOrNew(['source' => $source->name()]);
        $dirty = false;
        if (! $row->exists) {
            $row->fill(['last_status' => null, 'connection_status' => 'unknown', 'app_id' => $key, 'success_count' => 0, 'fail_count' => 0]);
            $dirty = true;
        }
        if (self::hasConfigColumn() && empty($row->config)) {
            $row->config = self::defaults($key);
            $dirty = true;
        }
        if ($dirty) {
            $row->save();
        }

        return $row;
    }

    /** Crea las filas que falten (idempotente). Devuelve cuántas creó o completó. */
    public static function ensureRows(): int
    {
        $n = 0;
        foreach (self::keys() as $key) {
            $row = self::row($key);
            $n += $row && $row->wasRecentlyCreated ? 1 : 0;
        }

        return $n;
    }

    /** Config efectiva: la de administración, completada con los valores por defecto. */
    public static function config(string $key, ?SourceStatus $row = null): array
    {
        $stored = self::hasConfigColumn() && is_array($row?->config) ? $row->config : [];

        return array_merge(self::defaults($key), array_filter($stored, fn ($v) => $v !== null && $v !== '' && $v !== []));
    }
}
