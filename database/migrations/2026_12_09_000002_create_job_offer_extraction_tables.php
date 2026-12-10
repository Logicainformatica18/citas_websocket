<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indicador "Requisitos y funciones": extracción con IA por oferta (05_requisitos_funciones_propuesta.md, §3 y §5.1).
 * Idempotente: crea solo lo que falta; no toca job_offers.
 *
 *   job_offer_extractions        una fila por oferta extraída: JSON validado, años, formación, idioma del texto,
 *                                origen (muestra de validación, histórico o diario), lote y costo.
 *   job_offer_requirements       oferta ↔ frase (función o requisito) en español, obligatorio/deseable, nivel
 *                                (idiomas) y elemento canónico cuando ya está agrupada.
 *   requirement_batches          lotes de la Batch API (histórico y diario), como job_role_batches.
 *   requirement_batch_requests   peticiones de cada lote (línea → ofertas).
 *
 * php artisan migrate --path=database/migrations/2026_12_09_000002_create_job_offer_extraction_tables.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('job_offer_extractions')) {
            Schema::create('job_offer_extractions', function (Blueprint $t) {
                $t->unsignedBigInteger('job_offer_id')->primary();
                $t->char('text_hash', 40);                                  // texto normalizado enviado: reutilización
                $t->unsignedBigInteger('role_id')->nullable();              // rol de la oferta al extraer
                $t->string('lang', 8)->nullable();                          // idioma original según la IA
                $t->unsignedSmallInteger('text_chars')->default(0);
                $t->boolean('sufficient')->default(true);                   // la IA juzgó el texto suficiente
                $t->unsignedTinyInteger('years_min')->nullable();
                $t->unsignedTinyInteger('years_max')->nullable();
                $t->boolean('years_required')->nullable();
                $t->string('education_level', 30)->nullable();
                $t->string('education_area', 150)->nullable();
                $t->boolean('education_required')->nullable();
                $t->json('payload');                                        // JSON validado de la IA
                $t->enum('origin', ['muestra', 'historico', 'diario', 'reutilizada'])->default('historico');
                $t->enum('status', ['staging', 'aplicado', 'error'])->default('staging');
                $t->unsignedBigInteger('batch_id')->nullable();             // requirement_batches.id (null = llamada directa)
                $t->string('model', 40)->nullable();
                $t->string('prompt_version', 20)->nullable();
                $t->timestamps();
                $t->index('text_hash');
                $t->index(['status', 'origin']);
            });
        }

        if (! Schema::hasTable('job_offer_requirements')) {
            Schema::create('job_offer_requirements', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('job_offer_id');
                $t->enum('class', ['requisito', 'funcion']);
                $t->string('type', 20);                                     // tecnico | blando | formacion | experiencia | idioma | certificacion | otro | funcion
                $t->string('text', 300);                                    // frase en español, como la devolvió la IA
                $t->char('alias_hash', 40);
                $t->boolean('required')->nullable();                        // 1 obligatorio · 0 deseable
                $t->string('level', 30)->nullable();                        // idiomas: A1…C2 / basico…nativo
                $t->unsignedBigInteger('item_id')->nullable();              // requirement_items.id cuando ya está agrupada
                $t->enum('origin', ['ia', 'pivote', 'regla'])->default('ia');
                $t->index('job_offer_id');
                $t->index('alias_hash');
                $t->index('item_id');
            });
        }

        if (! Schema::hasTable('requirement_batches')) {
            Schema::create('requirement_batches', function (Blueprint $t) {
                $t->id();
                $t->enum('origin', ['historico', 'diario'])->default('historico');
                $t->enum('status', ['preparando', 'enviado', 'completado', 'fallido', 'expirado', 'cancelado'])->default('preparando');
                $t->string('provider_status', 30)->nullable();
                $t->string('provider_batch_id', 80)->nullable();
                $t->string('input_file_id', 80)->nullable();
                $t->unsignedInteger('requests')->default(0);
                $t->unsignedInteger('items')->default(0);
                $t->unsignedInteger('applied')->default(0);
                $t->string('model', 40);
                $t->string('prompt_version', 20);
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

        if (! Schema::hasTable('requirement_batch_requests')) {
            Schema::create('requirement_batch_requests', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('batch_id');
                $t->string('custom_id', 40);
                $t->json('items');                                          // [[job_offer_id, text_hash, role_id, chars], …] en el orden del mensaje
                $t->string('status', 16)->nullable();                       // aplicado | error
                $t->unique(['batch_id', 'custom_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('requirement_batch_requests');
        Schema::dropIfExists('requirement_batches');
        Schema::dropIfExists('job_offer_requirements');
        Schema::dropIfExists('job_offer_extractions');
    }
};
