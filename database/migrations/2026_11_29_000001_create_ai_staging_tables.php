<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clasificación con IA en STAGING (PLAN_RANKINGS.md, Bloque 11): el histórico se clasifica en una copia local de
 * producción SIN tocar job_offers ni entity_trends; los resultados quedan en estas tablas, se revisan, se exportan
 * con mysqldump y en producción ai:apply-staging los cruza con la base en vivo.
 *
 *   ai_staging_prompt_versions  copia de las versiones de prompt usadas (id = id LOCAL de ai_prompt_versions);
 *                               production_version_id lo completa ai:apply-staging al cargarlas en producción
 *   ai_staging_title_results    decisión por título (clave normalizada, como ai_title_classifications)
 *   ai_staging_offer_results    decisiones por oferta (títulos genéricos y segunda pasada con la descripción, y la
 *                               regla "genérico sin descripción"); title = título exacto para verificar que es la
 *                               misma oferta en producción
 *   ai_staging_trend_results    decisiones por reporte de tendencia (reglas e IA), con la URL para verificar
 *   ai_batches.staging          el lote es de staging (el --collect normal nunca lo aplica a job_offers)
 *   ai_classification_settings.staging_submitted_at  se ejecutó ai:classify-history --staging --submit
 *
 * Idempotente. php artisan migrate --path=database/migrations/2026_11_29_000001_create_ai_staging_tables.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_staging_prompt_versions')) {
            Schema::create('ai_staging_prompt_versions', function (Blueprint $t) {
                $t->unsignedBigInteger('id')->primary();              // id LOCAL de ai_prompt_versions
                $t->string('kind', 20);                               // offers | trends
                $t->unsignedInteger('version');                       // número de versión en la base local
                $t->mediumText('body');
                $t->char('body_md5', 32)->charset('ascii')->collation('ascii_bin');
                $t->string('model', 40);
                $t->string('note', 500)->nullable();
                $t->boolean('was_active')->default(false);            // activa en local al copiarla
                $t->unsignedBigInteger('production_version_id')->nullable();
                $t->timestamp('copied_at')->nullable();
                $t->timestamp('loaded_at')->nullable();               // cargada / encontrada en producción
            });
        }

        if (! Schema::hasTable('ai_staging_title_results')) {
            Schema::create('ai_staging_title_results', function (Blueprint $t) {
                $t->char('title_key', 32)->charset('ascii')->collation('ascii_bin')->primary();
                $t->string('title', 500);                             // título de ejemplo
                $t->enum('status', ['ti', 'no_ti', 'dudosa']);
                $t->boolean('depends_on_description')->default(false);
                $t->string('category', 60)->nullable();
                $t->string('reason', 300)->nullable();
                $t->unsignedTinyInteger('confidence')->nullable();
                $t->unsignedBigInteger('prompt_version_id')->nullable();   // id local (ai_staging_prompt_versions.id)
                $t->string('model', 40)->nullable();
                $t->unsignedTinyInteger('pass')->default(1);          // 1 = pasada por título
                $t->unsignedBigInteger('batch_id')->nullable();
                $t->timestamp('classified_at')->nullable();
                $t->timestamp('applied_at')->nullable();              // cargada como decisión del título en producción
                $t->index('status');
            });
        }

        if (! Schema::hasTable('ai_staging_offer_results')) {
            Schema::create('ai_staging_offer_results', function (Blueprint $t) {
                $t->unsignedBigInteger('job_offer_id')->primary();
                $t->string('title', 255)->collation('utf8mb4_bin');   // título exacto (se compara en producción)
                $t->char('title_key', 32)->charset('ascii')->collation('ascii_bin')->nullable();
                $t->enum('status', ['ti', 'no_ti', 'dudosa']);
                $t->string('category', 60)->nullable();
                $t->string('reason', 300)->nullable();
                $t->unsignedTinyInteger('confidence')->nullable();
                $t->unsignedBigInteger('prompt_version_id')->nullable();
                $t->string('model', 40)->nullable();
                $t->enum('origin', ['ia', 'regla']);                 // regla = genérico sin descripción (dudosa sin llamada)
                $t->unsignedTinyInteger('pass')->default(1);          // 0 regla · 1 título genérico · 2 segunda pasada
                $t->unsignedBigInteger('batch_id')->nullable();
                $t->timestamp('classified_at')->nullable();
                $t->string('apply_status', 16)->nullable();           // aplicada | no_coincide | ya_clasificada
                $t->timestamp('applied_at')->nullable();
                $t->index('status');
            });
        }

        if (! Schema::hasTable('ai_staging_trend_results')) {
            Schema::create('ai_staging_trend_results', function (Blueprint $t) {
                $t->unsignedBigInteger('entity_trend_id')->primary();
                $t->unsignedBigInteger('market_entity_id')->nullable();
                $t->text('source_url')->nullable();                   // se compara con entity_trends.source_url
                $t->enum('status', ['relevante', 'ruido', 'dudosa']);
                $t->string('category', 60)->nullable();
                $t->string('reason', 300)->nullable();
                $t->unsignedTinyInteger('confidence')->nullable();
                $t->unsignedBigInteger('prompt_version_id')->nullable();
                $t->string('model', 40)->nullable();
                $t->enum('origin', ['regla', 'ia']);
                $t->unsignedBigInteger('batch_id')->nullable();
                $t->timestamp('classified_at')->nullable();
                $t->string('apply_status', 16)->nullable();
                $t->timestamp('applied_at')->nullable();
                $t->index(['status', 'origin']);
            });
        }

        if (Schema::hasTable('ai_batches') && ! Schema::hasColumn('ai_batches', 'staging')) {
            Schema::table('ai_batches', function (Blueprint $t) {
                $t->boolean('staging')->default(false)->after('purpose');
                $t->index(['status', 'staging'], 'idx_ai_batches_status_staging');
            });
        }

        if (Schema::hasTable('ai_classification_settings') && ! Schema::hasColumn('ai_classification_settings', 'staging_submitted_at')) {
            Schema::table('ai_classification_settings', function (Blueprint $t) {
                $t->timestamp('staging_submitted_at')->nullable()->after('history_submitted_at');
            });
        }
    }

    public function down(): void
    {
        foreach (['ai_staging_trend_results', 'ai_staging_offer_results', 'ai_staging_title_results', 'ai_staging_prompt_versions'] as $table) {
            Schema::dropIfExists($table);
        }
        if (Schema::hasColumn('ai_batches', 'staging')) {
            Schema::table('ai_batches', function (Blueprint $t) {
                $t->dropIndex('idx_ai_batches_status_staging');
                $t->dropColumn('staging');
            });
        }
        if (Schema::hasColumn('ai_classification_settings', 'staging_submitted_at')) {
            Schema::table('ai_classification_settings', fn (Blueprint $t) => $t->dropColumn('staging_submitted_at'));
        }
    }
};
