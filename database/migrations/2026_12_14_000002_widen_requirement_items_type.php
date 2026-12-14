<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * requirement_items.type: de enum (tecnico, blando, …) a varchar(20), para los tipos que usa el catálogo agrupado
 * (tecnologia, conocimiento, certificacion, dominio, otro, blando, idioma, funcion; RequirementCatalog). La tabla está
 * vacía hasta la primera pasada de requirements:catalog. Idempotente: solo cambia la columna si sigue siendo enum.
 *
 * php artisan migrate --path=database/migrations/2026_12_14_000002_widen_requirement_items_type.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('requirement_items') || DB::getDriverName() !== 'mysql') {
            return;
        }
        $type = DB::selectOne("SELECT DATA_TYPE t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'requirement_items' AND COLUMN_NAME = 'type'");
        if ($type && strtolower($type->t) === 'enum') {
            DB::statement('ALTER TABLE requirement_items MODIFY `type` VARCHAR(20) NOT NULL');
        }
    }

    public function down(): void
    {
        // Sin reversión: volver al enum anterior rechazaría los tipos guardados.
    }
};
