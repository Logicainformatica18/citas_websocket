<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hallazgos por rol: índice para el panel de detalle de un rol (RoleDetail). El precálculo "roles_titulos" tiene
 * ≈ 40 000 filas por semestre; sin role_id en el índice cada apertura del panel las lee todas (≈ 300 ms).
 *
 *   indicator_facts   idx_if_ind_period_role   (indicator, year, period, role_id)
 *
 * Solo agrega un índice (INPLACE, LOCK=NONE: no bloquea escrituras). Idempotente.
 * php artisan migrate --path=database/migrations/2026_12_03_000001_add_role_index_to_indicator_facts.php --force
 */
return new class extends Migration
{
    private const TABLE = 'indicator_facts';

    private const NAME = 'idx_if_ind_period_role';

    public function up(): void
    {
        if (! $this->exists()) {
            DB::statement('ALTER TABLE ' . self::TABLE . ' ADD INDEX ' . self::NAME . ' (indicator, year, period, role_id), ALGORITHM=INPLACE, LOCK=NONE');
        }
    }

    public function down(): void
    {
        if ($this->exists()) {
            DB::statement('ALTER TABLE ' . self::TABLE . ' DROP INDEX ' . self::NAME . ', ALGORITHM=INPLACE, LOCK=NONE');
        }
    }

    private function exists(): bool
    {
        return DB::table('information_schema.statistics')->where('table_schema', DB::getDatabaseName())
            ->where('table_name', self::TABLE)->where('index_name', self::NAME)->exists();
    }
};
