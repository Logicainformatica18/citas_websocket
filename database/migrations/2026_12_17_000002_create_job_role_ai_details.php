<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hallazgos por rol: detalle de cada rol redactado con IA (qué hace, cómo lo cubre ISIL o por qué no, propuesta de
 * carrera). Una fila por rol. Idempotente.
 *
 *   ai      lo que escribió la IA (se reemplaza al regenerar)
 *   manual  solo los campos que editó I+D; tienen prioridad y nunca se sobrescriben al regenerar
 *
 * php artisan migrate --path=database/migrations/2026_12_17_000002_create_job_role_ai_details.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('job_role_ai_details')) {
            Schema::create('job_role_ai_details', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('job_role_id')->unique();
                $t->json('ai');
                $t->json('manual')->nullable();
                $t->json('snapshot');                       // datos con que se generó (para saber si cambiaron)
                $t->string('model', 60);
                $t->string('prompt_version', 20);
                $t->unsignedInteger('tokens_in')->default(0);
                $t->unsignedInteger('tokens_out')->default(0);
                $t->decimal('cost_usd', 10, 6)->default(0);
                $t->dateTime('generated_at');
                $t->string('generated_by', 150)->nullable();   // administrador que lo pidió; null = proceso
                $t->string('edited_by', 150)->nullable();
                $t->dateTime('edited_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_role_ai_details');
    }
};
