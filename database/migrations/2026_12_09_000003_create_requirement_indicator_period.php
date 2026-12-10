<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indicador "Requisitos y funciones": precálculo por semestre (05_requisitos_funciones_propuesta.md, §5.1).
 * La página lee solo esta tabla. Idempotente.
 *
 *   requirement_indicator_period  año × semestre × rol (0 = todos) × ámbito (todos/pe/latam/resto) × elemento:
 *                                 ofertas que lo piden como obligatorio y como deseable, y la base (ofertas con
 *                                 texto completo extraídas del rol y ámbito). Los tramos de experiencia, la
 *                                 formación y los idiomas van como filas de tipo fijo (key).
 *
 * php artisan migrate --path=database/migrations/2026_12_09_000003_create_requirement_indicator_period.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('requirement_indicator_period')) {
            Schema::create('requirement_indicator_period', function (Blueprint $t) {
                $t->id();
                $t->unsignedSmallInteger('year');
                $t->char('period', 2);                                      // s1 | s2
                $t->unsignedBigInteger('role_id')->default(0);              // 0 = todos los roles
                $t->string('scope', 8)->default('todos');                   // todos | pe | latam | resto
                $t->string('class', 12);                                    // requisito | funcion | base | experiencia | formacion | idioma
                $t->string('type', 20)->nullable();
                $t->unsignedBigInteger('item_id')->nullable();              // requirement_items.id (null mientras no esté agrupado)
                $t->string('key', 200);                                     // nombre del elemento o tramo (alias normalizado si no hay item)
                $t->unsignedInteger('n_required')->default(0);
                $t->unsignedInteger('n_desirable')->default(0);
                $t->unsignedInteger('n_base')->default(0);
                $t->dateTime('calculated_at');
                $t->index(['year', 'period', 'role_id', 'scope'], 'idx_rip_period_role');
                $t->index('item_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('requirement_indicator_period');
    }
};
