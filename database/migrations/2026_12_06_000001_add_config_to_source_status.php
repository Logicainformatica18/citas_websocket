<?php

use App\Services\JobSources\Import\ImportableSources;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fuentes nuevas de ofertas (fase 2): configuración editable desde administración (Comandos Fuentes, /sources).
 *
 *   source_status.config   JSON nullable: límite por corrida, empresas de las ATS (Lever, Ashby, SmartRecruiters,
 *                          Workable), consultas (Bundesagentur, InfoJobs, Findwork)
 *
 * Crea además la fila de cada fuente aprobada que falte (Lever, Ashby, SmartRecruiters, Workable, Hireline,
 * Bundesagentur, Working Nomads, InfoJobs, Findwork) con su configuración inicial. No modifica filas existentes
 * ni borra datos. Idempotente.
 * php artisan migrate --path=database/migrations/2026_12_06_000001_add_config_to_source_status.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('source_status')) {
            return;
        }
        if (! Schema::hasColumn('source_status', 'config')) {
            Schema::table('source_status', function (Blueprint $table) {
                $table->json('config')->nullable();
            });
        }

        ImportableSources::ensureRows();
    }

    /** Solo quita la columna (las filas de las fuentes quedan; no se borran datos de ejecución). */
    public function down(): void
    {
        if (Schema::hasTable('source_status') && Schema::hasColumn('source_status', 'config')) {
            Schema::table('source_status', function (Blueprint $table) {
                $table->dropColumn('config');
            });
        }
    }
};
