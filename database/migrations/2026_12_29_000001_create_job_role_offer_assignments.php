<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hallazgos por rol: rol por OFERTA para los títulos genéricos ("Senior Engineer", TitleKey::isGeneric()), que la IA
 * decide con la descripción (RoleOfferAssigner). Los demás títulos siguen en job_role_title_assignments. Idempotente.
 *
 * php artisan migrate --path=database/migrations/2026_12_29_000001_create_job_role_offer_assignments.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('job_role_offer_assignments')) {
            Schema::create('job_role_offer_assignments', function (Blueprint $t) {
                $t->unsignedBigInteger('job_offer_id')->primary();
                $t->string('title', 500);
                $t->unsignedBigInteger('job_role_id')->nullable();          // null = ningún rol del catálogo encaja
                $t->enum('level', ['practicante', 'junior', 'semi_senior', 'senior', 'lider', 'sin_dato'])->default('sin_dato');
                $t->unsignedTinyInteger('confidence')->nullable();
                $t->string('other_role', 150)->nullable();                   // rol propuesto por la IA cuando no hay en el catálogo
                $t->string('model', 40)->nullable();
                $t->timestamp('assigned_at')->nullable();
                $t->index('job_role_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_role_offer_assignments');
    }
};
