<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indicador "Requisitos y funciones": catálogo canónico (docs/produccion/nuevos_indicadores/
 * 05_requisitos_funciones_propuesta.md, §5.1). Idempotente: crea solo lo que falta; no toca job_offers.
 *
 *   requirement_items            elemento canónico: requisito (técnico, blando, formación, experiencia, idioma,
 *                                certificación, otro) o función (por familia de roles). Lo propone la IA a partir de
 *                                las frases extraídas y lo revisa I+D por Excel.
 *   requirement_item_aliases     frase normalizada (hash) → elemento.
 *   requirement_item_competency  elemento ↔ competencia ISIL (pestaña Funciones → competencias; vacía por ahora).
 *
 * php artisan migrate --path=database/migrations/2026_12_09_000001_create_requirement_catalog_tables.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('requirement_items')) {
            Schema::create('requirement_items', function (Blueprint $t) {
                $t->id();
                $t->string('slug', 160)->unique();
                $t->string('name', 200);
                $t->enum('class', ['requisito', 'funcion']);
                $t->string('type', 20);                                        // tecnologia | conocimiento | certificacion | dominio | otro | blando | idioma | funcion
                $t->string('family', 80)->nullable();                       // familia de roles (solo funciones)
                $t->string('entity_type', 30)->nullable();                  // technologies | languages | certifications | methodologies
                $t->unsignedBigInteger('entity_id')->nullable();
                $t->enum('status', ['propuesto', 'aprobado', 'descartado'])->default('propuesto');
                $t->string('review_note', 500)->nullable();
                $t->string('reviewed_by', 120)->nullable();
                $t->timestamp('reviewed_at')->nullable();
                $t->timestamps();
                $t->index(['class', 'type']);
                $t->index('family');
            });
        }

        if (! Schema::hasTable('requirement_item_aliases')) {
            Schema::create('requirement_item_aliases', function (Blueprint $t) {
                $t->char('alias_hash', 40)->primary();                      // sha1(clase|tipo|frase normalizada)
                $t->string('alias', 300);
                $t->enum('class', ['requisito', 'funcion']);
                $t->string('type', 20);
                $t->string('family', 80)->nullable();
                $t->unsignedBigInteger('item_id')->nullable();
                $t->enum('origin', ['ia', 'manual', 'regla'])->default('ia');
                $t->unsignedInteger('offers')->default(0);                  // ofertas que la usan (para priorizar la revisión)
                $t->timestamps();
                $t->index('item_id');
            });
        }

        if (! Schema::hasTable('requirement_item_competency')) {
            Schema::create('requirement_item_competency', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('item_id');
                $t->unsignedBigInteger('competency_id');
                $t->enum('origin', ['regla', 'ia', 'manual'])->default('ia');
                $t->boolean('reviewed')->default(false);
                $t->timestamps();
                $t->unique(['item_id', 'competency_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('requirement_item_competency');
        Schema::dropIfExists('requirement_item_aliases');
        Schema::dropIfExists('requirement_items');
    }
};
