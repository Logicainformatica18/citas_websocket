<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Clasificación con IA: índices para contar por estado y origen (resumen del módulo y filtro de estado en job-offers).
 * Sin ellos, el GROUP BY ti_status, ti_origin lee la tabla completa (4-30 s según el buffer pool).
 *
 *   job_offers      idx_jo_ti_status_origin      (ti_status, ti_origin)
 *   entity_trends   idx_et_relevance_origin      (relevance_status, relevance_origin)
 *
 * Solo agrega índices (INPLACE, LOCK=NONE: no bloquea escrituras). Idempotente.
 * php artisan migrate --path=database/migrations/2026_11_26_000001_add_status_origin_indexes.php --force
 */
return new class extends Migration
{
    public const INDEXES = [
        ['job_offers', 'idx_jo_ti_status_origin', ['ti_status', 'ti_origin']],
        ['entity_trends', 'idx_et_relevance_origin', ['relevance_status', 'relevance_origin']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as [$table, $name, $cols]) {
            if (! $this->exists($table, $name)) {
                DB::statement("ALTER TABLE {$table} ADD INDEX {$name} (" . implode(', ', $cols) . '), ALGORITHM=INPLACE, LOCK=NONE');
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as [$table, $name]) {
            if ($this->exists($table, $name)) {
                DB::statement("ALTER TABLE {$table} DROP INDEX {$name}, ALGORITHM=INPLACE, LOCK=NONE");
            }
        }
    }

    private function exists(string $table, string $name): bool
    {
        return DB::table('information_schema.statistics')->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)->where('index_name', $name)->exists();
    }
};
