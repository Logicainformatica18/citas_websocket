<?php

use App\Services\Vera\VeraViews;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fuente única de "oferta TI válida" y vistas que usa VERA. Idempotente; no modifica ninguna tabla existente.
 *   valid_ti_offers   ofertas que cuentan, con su rol (la llena indicators:refresh-all --only=ofertas_validas)
 *   valid_ti_associations  qué tecnología, lenguaje, certificación o metodología pide cada una (mismo paso)
 *   vera_sql_backups  SQL original de lo que cambia vera:use-valid-views
 *   vera_*            vistas (requieren el permiso CREATE VIEW)
 *
 * php artisan migrate --path=database/migrations/2026_12_17_000003_create_valid_ti_offers_and_vera_views.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('valid_ti_offers')) {
            Schema::create('valid_ti_offers', function (Blueprint $t) {
                $t->unsignedBigInteger('job_offer_id')->primary();
                $t->unsignedBigInteger('job_role_id')->nullable()->index();
                $t->string('level', 20)->nullable();
                $t->char('semester', 7)->nullable()->index();   // 2026-s2, por fecha de publicación
            });
        }
        if (! Schema::hasColumn('valid_ti_offers', 'semester')) {
            Schema::table('valid_ti_offers', fn (Blueprint $t) => $t->char('semester', 7)->nullable()->index());
        }
        if (! Schema::hasTable('valid_ti_associations')) {
            Schema::create('valid_ti_associations', function (Blueprint $t) {
                $t->enum('entity_type', ['language', 'technology', 'certification', 'methodology']);
                $t->unsignedBigInteger('pivot_id');              // id en language_job, technology_job…
                $t->unsignedBigInteger('job_offer_id');
                $t->unsignedBigInteger('market_entity_id');
                $t->unsignedBigInteger('catalog_id')->nullable();   // language_id, technology_id…
                $t->primary(['entity_type', 'pivot_id']);
                $t->index(['entity_type', 'job_offer_id', 'market_entity_id'], 'idx_vta_offer');
                $t->index(['entity_type', 'market_entity_id', 'job_offer_id'], 'idx_vta_entity');
                $t->index(['entity_type', 'catalog_id', 'job_offer_id'], 'idx_vta_catalog');
            });
        }
        if (! Schema::hasTable('vera_sql_backups')) {
            Schema::create('vera_sql_backups', function (Blueprint $t) {
                $t->id();
                $t->enum('target', ['training', 'widget']);
                $t->unsignedBigInteger('target_id');
                $t->longText('before');                       // SQL (training) o data_source completo (widget)
                $t->text('before_options')->nullable();       // opciones del widget, si se quitó un filtro con etiquetas antiguas
                $t->longText('after')->nullable();
                $t->enum('status', ['migrado', 'revisar']);   // revisar = no se pudo pasar a las vistas; queda igual
                $t->string('message', 500)->nullable();
                $t->timestamps();
                $t->unique(['target', 'target_id']);
            });
        }
        if (! Schema::hasColumn('vera_sql_backups', 'before_options')) {
            Schema::table('vera_sql_backups', fn (Blueprint $t) => $t->text('before_options')->nullable());
        }
        VeraViews::create();
    }

    public function down(): void
    {
        VeraViews::drop();
        Schema::dropIfExists('vera_sql_backups');
        Schema::dropIfExists('valid_ti_associations');
        Schema::dropIfExists('valid_ti_offers');
    }
};
