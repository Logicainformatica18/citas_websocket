<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deduplicación de vacantes entre regiones y fuentes, sin borrar filas.
 *
 *   job_offers.vacancy_key       CHAR(32) NULL: empresa normalizada + título sin sufijos de región
 *                                ("- US Remote", "- EMEA Remote", "- LatAm", "(Remote)") — App\Services\JobOffers\VacancyKey
 *   job_offers.duplicate_of_id   BIGINT UNSIGNED NULL: oferta canónica; las filas marcadas no cuentan en los
 *                                indicadores (IndicatorScope) pero siguen en el módulo Empleos
 *   idx_jo_vacancy_key           (vacancy_key)
 *
 * Idempotente. Columnas: job_offers tiene un índice FULLTEXT, así que MySQL no admite INSTANT ni INPLACE y
 * reconstruye la tabla UNA vez (las dos columnas en el mismo ALTER; en local ~1-4 min; bloquea escrituras:
 * correrla con los scrapers detenidos, igual que 2026_11_25_000004). Índice INPLACE, LOCK=NONE.
 * El histórico se completa con php artisan job-offers:mark-duplicates (también dentro de jobs:run-all).
 * php artisan migrate --path=database/migrations/2026_12_07_000001_add_vacancy_dedup_to_job_offers.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        $add = [];
        if (! Schema::hasColumn('job_offers', 'vacancy_key')) {
            $add[] = 'ADD COLUMN vacancy_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL';
        }
        if (! Schema::hasColumn('job_offers', 'duplicate_of_id')) {
            $add[] = 'ADD COLUMN duplicate_of_id BIGINT UNSIGNED NULL';
        }
        if ($add !== []) {
            DB::statement('ALTER TABLE job_offers ' . implode(', ', $add));
        }
        if (! $this->indexExists('idx_jo_vacancy_key')) {
            DB::statement('ALTER TABLE job_offers ADD INDEX idx_jo_vacancy_key (vacancy_key), ALGORITHM=INPLACE, LOCK=NONE');
        }
    }

    /** Quita las columnas (las marcas se pierden; ninguna oferta se borra). */
    public function down(): void
    {
        if ($this->indexExists('idx_jo_vacancy_key')) {
            DB::statement('ALTER TABLE job_offers DROP INDEX idx_jo_vacancy_key, ALGORITHM=INPLACE, LOCK=NONE');
        }
        $drop = array_values(array_filter(['vacancy_key', 'duplicate_of_id'], fn ($c) => Schema::hasColumn('job_offers', $c)));
        if ($drop !== []) {
            DB::statement('ALTER TABLE job_offers ' . implode(', ', array_map(fn ($c) => "DROP COLUMN {$c}", $drop)));
        }
    }

    private function indexExists(string $name): bool
    {
        return DB::table('information_schema.statistics')->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'job_offers')->where('index_name', $name)->exists();
    }
};
