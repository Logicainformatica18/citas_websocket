<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requisitos y funciones: pestañas "Sin match ISIL", "Matriz de oportunidad" y "Perfil por nivel". Idempotente.
 *
 *   requirement_item_coverage  cobertura de ISIL por elemento del catálogo (RequirementCoverage): estado, curso y fragmento
 *                              del sílabo que lo prueba. En "no_cubierto", course_id es solo el curso más cercano.
 *   requirement_level_period   precálculo por nivel del puesto (RequirementLevels), igual que requirement_indicator_period.
 *
 * php artisan migrate --path=database/migrations/2026_12_29_000002_create_requirement_coverage_tables.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('requirement_item_coverage')) {
            Schema::create('requirement_item_coverage', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('item_id')->unique();
                $t->enum('status', ['cubierto', 'parcial', 'no_cubierto']);
                $t->unsignedBigInteger('course_id')->nullable();
                $t->unsignedBigInteger('competency_id')->nullable();
                $t->string('evidence', 500)->nullable();            // fragmento literal del sílabo (obligatorio salvo en no_cubierto)
                $t->string('evidence_zone', 12)->nullable();        // proposito | temario
                $t->string('reason', 300)->nullable();
                $t->json('synonyms')->nullable();                   // términos buscados antes de marcar no_cubierto
                $t->string('model', 60);
                $t->string('prompt_version', 20);
                $t->decimal('cost_usd', 10, 6)->default(0);         // acumulado: incluye las evaluaciones anteriores
                $t->dateTime('evaluated_at');
                $t->index('status');
            });
        }
        if (! Schema::hasTable('requirement_level_period')) {
            Schema::create('requirement_level_period', function (Blueprint $t) {
                $t->id();
                $t->unsignedSmallInteger('year');
                $t->char('period', 2);
                $t->unsignedBigInteger('role_id')->default(0);      // 0 = todos los roles
                $t->string('scope', 8)->default('todos');
                $t->string('level', 12);                            // junior | semi_senior | senior | no_indica
                $t->string('class', 12);                            // base | requisito | funcion
                $t->string('type', 20)->nullable();
                $t->unsignedBigInteger('item_id')->nullable();
                $t->string('key', 200);
                $t->unsignedInteger('n')->default(0);
                $t->index(['year', 'period', 'role_id', 'scope'], 'idx_rlp_period_role');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('requirement_level_period');
        Schema::dropIfExists('requirement_item_coverage');
    }
};
