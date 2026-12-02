<?php

use App\Services\JobRoles\RoleAssignments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indicador "Hallazgos por rol" (PLAN_RANKINGS.md, Bloque 12, fase 1-bis). Idempotente: crea solo lo que falta y
 * nunca borra ni pisa filas.
 *
 *   job_role_title_assignments  rol y nivel por título (clave de título, como la clasificación TI). Origen
 *                               "validacion" (los ≈ 1 000 títulos de la validación del catálogo, vista preliminar) o
 *                               "ia" (asignación del histórico con roles:classify-history, que reemplaza a la de
 *                               validación del mismo título).
 *   job_role_batches            lotes de la Batch API de la asignación del histórico (con el número → rol del prompt).
 *   job_role_batch_requests     peticiones de cada lote (número de línea → clave y título).
 *   indicator_facts.role_id     dimensión "rol" del precálculo (indicador "roles").
 *
 * Carga la muestra de validación (database/data/job_roles/validacion_v2.json) solo para los títulos que aún no tienen
 * asignación.
 *
 * php artisan migrate --path=database/migrations/2026_12_02_000001_create_job_role_assignment_tables.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('job_role_title_assignments')) {
            Schema::create('job_role_title_assignments', function (Blueprint $t) {
                $key = $t->char('title_key', 32)->primary();
                if (DB::getDriverName() === 'mysql') {
                    $key->charset('ascii')->collation('ascii_bin');      // como job_offers.title_key
                }
                $t->string('title', 500);
                $t->unsignedBigInteger('job_role_id')->nullable();          // null = ningún rol del catálogo encaja
                $t->enum('level', ['practicante', 'junior', 'semi_senior', 'senior', 'lider', 'sin_dato'])->default('sin_dato');
                $t->unsignedTinyInteger('confidence')->nullable();
                $t->string('other_role', 150)->nullable();                   // rol propuesto por la IA cuando no hay en el catálogo
                $t->enum('source', ['validacion', 'ia'])->default('ia');
                $t->string('model', 40)->nullable();
                $t->unsignedBigInteger('batch_id')->nullable();              // job_role_batches.id
                $t->timestamp('assigned_at')->nullable();
                $t->index('job_role_id');
                $t->index('source');
            });
        }

        if (! Schema::hasTable('job_role_batches')) {
            Schema::create('job_role_batches', function (Blueprint $t) {
                $t->id();
                $t->enum('status', ['preparando', 'enviado', 'completado', 'fallido', 'expirado', 'cancelado'])->default('preparando');
                $t->string('provider_status', 30)->nullable();
                $t->string('provider_batch_id', 80)->nullable();
                $t->string('input_file_id', 80)->nullable();
                $t->unsignedInteger('requests')->default(0);
                $t->unsignedInteger('items')->default(0);
                $t->unsignedInteger('applied')->default(0);
                $t->string('model', 40);
                $t->char('prompt_hash', 40);                                 // sha1 del prompt enviado (catálogo incluido)
                $t->json('role_numbers');                                    // número en el prompt => job_roles.id
                $t->unsignedInteger('tokens_in')->default(0);
                $t->unsignedInteger('tokens_cached')->default(0);
                $t->unsignedInteger('tokens_out')->default(0);
                $t->decimal('cost_usd', 10, 4)->default(0);
                $t->text('error')->nullable();
                $t->timestamp('submitted_at')->nullable();
                $t->timestamp('completed_at')->nullable();
                $t->timestamps();
                $t->index('status');
            });
        }

        if (! Schema::hasTable('job_role_batch_requests')) {
            Schema::create('job_role_batch_requests', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('batch_id');
                $t->string('custom_id', 40);
                $t->json('items');                                           // [[title_key, título], …] en el orden de las líneas
                $t->string('status', 16)->nullable();                        // aplicado | error
                $t->unique(['batch_id', 'custom_id']);
            });
        }

        if (Schema::hasTable('indicator_facts') && ! Schema::hasColumn('indicator_facts', 'role_id')) {
            try {
                DB::statement('ALTER TABLE indicator_facts ADD COLUMN role_id BIGINT UNSIGNED NULL, ALGORITHM=INSTANT');
            } catch (\Throwable) {
                DB::statement('ALTER TABLE indicator_facts ADD COLUMN role_id BIGINT UNSIGNED NULL');
            }
        }

        RoleAssignments::loadValidation(base_path(RoleAssignments::VALIDATION_FILE));
    }

    public function down(): void
    {
        Schema::dropIfExists('job_role_batch_requests');
        Schema::dropIfExists('job_role_batches');
        Schema::dropIfExists('job_role_title_assignments');
        if (Schema::hasTable('indicator_facts') && Schema::hasColumn('indicator_facts', 'role_id')) {
            DB::table('indicator_facts')->where('indicator', 'roles')->delete();
            DB::statement('ALTER TABLE indicator_facts DROP COLUMN role_id');
        }
    }
};
