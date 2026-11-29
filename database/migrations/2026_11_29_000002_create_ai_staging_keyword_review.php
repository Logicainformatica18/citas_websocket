<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisión con IA de las ofertas excluidas por palabra clave (no_ti / keyword), agrupadas por título, SOLO para detectar
 * falsos positivos de las keywords (PLAN_RANKINGS.md, Bloque 11). Se llena con ai:classify-history --staging
 * --keyword-review. No cambia job_offers y ai:apply-staging no la usa: la usuaria decide si agrega excepciones.
 * Solo hace falta en la base donde se corre el staging (no en producción).
 *
 * php artisan migrate --path=database/migrations/2026_11_29_000002_create_ai_staging_keyword_review.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_staging_keyword_review')) {
            return;
        }
        Schema::create('ai_staging_keyword_review', function (Blueprint $t) {
            $t->char('title_key', 32)->charset('ascii')->collation('ascii_bin')->primary();
            $t->string('title', 500);                                  // título de ejemplo
            $t->unsignedBigInteger('exclusion_id')->nullable();        // job_title_exclusion_keywords.id más frecuente del título
            $t->string('pattern', 255)->nullable();                    // palabra clave que lo excluyó
            $t->unsignedInteger('offers')->default(0);                 // ofertas excluidas con ese título
            $t->enum('status', ['ti', 'no_ti', 'dudosa']);
            $t->boolean('depends_on_description')->default(false);
            $t->string('category', 60)->nullable();
            $t->string('reason', 300)->nullable();
            $t->unsignedTinyInteger('confidence')->nullable();
            $t->unsignedBigInteger('prompt_version_id')->nullable();
            $t->string('model', 40)->nullable();
            $t->unsignedBigInteger('batch_id')->nullable();
            $t->timestamp('classified_at')->nullable();
            $t->index(['status', 'offers']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_staging_keyword_review');
    }
};
