<?php

namespace App\Services\JobRoles;

use App\Services\AiClassification\TitleKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ¿La oferta es TI? para Hallazgos por rol (y su costo y asignación): job_offers.ti_status = ti. Si la base aún no
 * tiene el histórico aplicado (copia local con el resultado en staging, Bloque 11), una oferta "pendiente" toma la
 * decisión del staging de la clasificación (ai_staging_offer_results por oferta o ai_staging_title_results por
 * título). Las dudosas NO cuentan (decisión 8, 2026-12-01). Mapas en memoria, una vez por proceso.
 */
final class TiTitles
{
    private static ?bool $staging = null;

    private static ?bool $unapplied = null;

    /** @var array<string, string> title_key => ti | no_ti | dudosa */
    private static array $titles = [];

    /** @var array<int, string> job_offer_id => ti | no_ti | dudosa */
    private static array $offers = [];

    public static function usesStaging(): bool
    {
        if (self::$staging === null) {
            // Histórico sin aplicar = quedan pendientes hasta el corte del histórico. Antes se miraba si existía
            // alguna oferta "ti": en la copia local, ai:classify de lo nuevo escribe "ti" y apagaba el staging de
            // todo el histórico.
            self::$staging = self::historyUnapplied();
            if (self::$staging) {
                foreach (DB::table('ai_staging_title_results')->select('title_key', 'status')->cursor() as $r) {
                    self::$titles[$r->title_key] = $r->status;
                }
                self::$offers = DB::table('ai_staging_offer_results')->pluck('status', 'job_offer_id')->all();
            }
        }

        return self::$staging;
    }

    /**
     * ¿El histórico está clasificado en staging pero sin aplicar a job_offers? Solo en la copia local: en producción se
     * aplicó (ai:apply-staging deja apply_status) y vale siempre job_offers.ti_status. No carga los mapas.
     */
    public static function historyUnapplied(): bool
    {
        if (self::$unapplied === null) {
            $maxId = fn () => \App\Services\AiClassification\AiSettings::historyMaxId('offers');
            self::$unapplied = Schema::hasTable('ai_staging_title_results') && DB::table('ai_staging_title_results')->exists()
                && ! DB::table('ai_staging_offer_results')->whereNotNull('apply_status')->exists()
                && (($id = $maxId()) > 0
                    ? DB::table('job_offers')->where('id', '<=', $id)->where('ti_status', 'pendiente')->exists()
                    : ! DB::table('job_offers')->where('ti_status', 'ti')->exists());
        }

        return self::$unapplied;
    }

    /** Clave del título (la guardada o calculada). */
    public static function key(?string $titleKey, ?string $title): string
    {
        return $titleKey ?: TitleKey::key($title);
    }

    /** true si la oferta cuenta como TI (no dudosa). */
    public static function isTi(int $id, ?string $tiStatus, string $key): bool
    {
        if ($tiStatus === 'pendiente' && self::usesStaging()) {
            return (self::$offers[$id] ?? self::$titles[$key] ?? null) === 'ti';
        }

        return $tiStatus === 'ti';
    }

    /** Para pruebas o después de aplicar el staging. */
    public static function reset(): void
    {
        self::$staging = self::$unapplied = null;
        self::$titles = [];
        self::$offers = [];
    }
}
