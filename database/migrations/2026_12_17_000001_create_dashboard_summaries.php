<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Totalizador de /dashboard: cifras y desgloses ya calculados (SummaryFacts, indicators:refresh-all --only=resumen).
 * Una fila por alcance: 'actual' (semestre en curso) y 'total' (todo el histórico). Idempotente.
 *
 * php artisan migrate --path=database/migrations/2026_12_17_000001_create_dashboard_summaries.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dashboard_summaries')) {
            Schema::create('dashboard_summaries', function (Blueprint $t) {
                $t->string('scope', 10)->primary();
                $t->unsignedSmallInteger('year')->nullable();   // semestre de 'actual'
                $t->char('period', 2)->nullable();
                $t->longText('payload');                        // JSON
                $t->dateTime('calculated_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_summaries');
    }
};
