<?php

use App\Services\JobRoles\RoleCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de roles del mercado TI (indicador "Hallazgos por rol", PLAN_RANKINGS.md Bloque 12) y su historial de
 * cambios. Idempotente: crea solo lo que falta y carga la propuesta inicial (database/data/job_roles/catalogo_v1.json)
 * solo si el catálogo está vacío. Nunca borra ni pisa filas.
 *
 * php artisan migrate --path=database/migrations/2026_12_01_000001_create_job_roles_tables.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('job_roles')) {
            Schema::create('job_roles', function (Blueprint $t) {
                $t->id();
                $t->string('slug', 80)->unique();
                $t->string('name', 150);
                $t->string('family', 80);
                // carrera: tiene carrera principal; emergente: ninguna carrera ISIL lo cubre ("Oportunidad emergente");
                // transversal: lo ejerce cualquier perfil TI (instructor, practicante sin especialidad…), no es emergente
                $t->enum('kind', ['carrera', 'emergente', 'transversal'])->default('carrera');
                $t->unsignedBigInteger('career_id')->nullable();       // careers.id (principal)
                $t->unsignedBigInteger('career2_id')->nullable();      // careers.id (secundaria u afín)
                $t->string('description', 500)->nullable();            // qué hace (lo lee la IA y la revisión)
                $t->text('examples')->nullable();                      // títulos de ejemplo separados por "; "
                $t->string('rationale', 500)->nullable();              // por qué esa carrera (competencias)
                $t->json('tech_position_ids')->nullable();             // semilla: ids de tech_positions
                $t->enum('status', ['propuesto', 'aprobado', 'rechazado'])->default('propuesto');
                $t->boolean('active')->default(true);                  // rechazado = inactivo (nunca se borra)
                $t->unsignedSmallInteger('sort')->default(0);
                $t->string('review_note', 500)->nullable();
                $t->string('reviewed_by', 150)->nullable();
                $t->timestamp('reviewed_at')->nullable();
                $t->timestamps();
                $t->index(['active', 'career_id']);
            });
        }

        if (! Schema::hasTable('job_role_changes')) {
            Schema::create('job_role_changes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('job_role_id');
                $t->string('field', 40);                                // creado / name / career_id / status / …
                $t->text('old_value')->nullable();
                $t->text('new_value')->nullable();
                $t->enum('source', ['semilla', 'excel', 'pantalla', 'consola'])->default('excel');
                $t->string('user', 150)->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index('job_role_id');
            });
        }

        RoleCatalog::seedIfEmpty(base_path('database/data/job_roles/catalogo_v1.json'));
    }

    public function down(): void
    {
        Schema::dropIfExists('job_role_changes');
        Schema::dropIfExists('job_roles');
    }
};
