<?php

namespace App\Services\JobOffers;

use App\Services\AiClassification\TitleKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Clave de vacante para la deduplicación (job_offers.vacancy_key): empresa normalizada + título sin los
 * sufijos o prefijos de región / modalidad que las empresas agregan al publicar la misma vacante en varias
 * regiones ("Software Engineer - US Remote", "Software Engineer - EMEA Remote", "Software Engineer (LatAm)").
 *
 * No reemplaza title_key: esa clave agrupa títulos para la clasificación con IA y no incluye la empresa.
 */
final class VacancyKey
{
    /** Palabras de región, modalidad o zona horaria (además de los países de la tabla cities). */
    private const REGION_WORDS = [
        'remote', 'remoto', 'remota', 'fully remote', 'remote first', 'remote-first', 'hybrid', 'híbrido', 'hibrido', 'onsite', 'on-site', 'on site',
        'in office', 'office', 'presencial', 'teletrabajo', 'home office', 'anywhere', 'worldwide', 'global', 'international', 'distributed',
        'emea', 'apac', 'apj', 'amer', 'amers', 'americas', 'latam', 'latin america', 'latinoamérica', 'latinoamerica', 'lat am', 'north america',
        'south america', 'central america', 'na', 'noram', 'europe', 'eu', 'europa', 'eea', 'dach', 'nordics', 'benelux', 'cee', 'mena', 'asia',
        'asia pacific', 'anz', 'us', 'u.s.', 'usa', 'u.s.a.', 'united states', 'uk', 'u.k.', 'gb', 'canada', 'mexico', 'méxico', 'brasil', 'españa',
        'deutschland', 'perú', 'west coast', 'east coast', 'est', 'pst', 'cst', 'mst', 'cet', 'cest', 'gmt', 'utc', 'brt', 'art',
        'timezone', 'time zone', 'timezones', 'time zones', 'tz', 'hours', 'only', 'based', 'region', 'regions', 'friendly', 'overlap',
        'and', 'or', 'y', 'o', 'e', 'in', 'from', 'within', 'any', 'location', 'locations', 'multiple', 'various', 'other',
    ];

    /** Separadores de segmento en el título: " - ", " – ", " — ", " | ", ":", ",", "/", paréntesis y corchetes. */
    private const SEGMENTS = '~\s+[-–—|]\s+|\s*[|:,/]\s*|\s*[\(\)\[\]]\s*~u';

    private static ?string $regionRegex = null;

    /** md5(empresa normalizada | título sin región); '' si falta la empresa o el título. */
    public static function key(?string $company, ?string $title): string
    {
        $c = self::company($company);
        $t = TitleKey::normalize(self::stripRegion((string) $title));

        return $c === '' || $t === '' ? '' : md5($c . '|' . $t);
    }

    /** Título sin los segmentos que solo nombran regiones, países o modalidad. */
    public static function stripRegion(string $title): string
    {
        $parts = preg_split(self::SEGMENTS, trim($title), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $kept = array_values(array_filter($parts, fn ($p) => ! self::isRegionSegment($p)));
        // si todo era región (p. ej. "Remote"), se deja el título original
        if ($kept === []) {
            return trim($title);
        }

        return trim(implode(' ', $kept));
    }

    /** "US Remote", "EMEA (Remote)", "LatAm", "Remote - Americas", "Spain or Portugal" → true. */
    public static function isRegionSegment(string $segment): bool
    {
        $s = mb_strtolower(trim($segment));
        if ($s === '') {
            return true;
        }
        $rest = preg_replace(self::regionRegex(), ' ', $s) ?? $s;

        return trim(preg_replace('/[\s\-–—&+.]+/u', ' ', $rest) ?? $rest) === '';
    }

    /** "Bosch Group GmbH" → "bosch group"; "Kavak.com, Inc." → "kavak"; "Banbajío S.A. de C.V." → "banbajío". */
    public static function company(?string $company): string
    {
        $c = mb_strtolower(trim((string) $company));
        $c = preg_replace('/\.(com|io|ai|co)\b/u', '', $c) ?? $c;
        $c = preg_replace('/\b(s\.?\s?a\.?\s?p\.?\s?i\.?|s\.?\s?a\.?\s?c\.?|s\.?\s?a\.?|s\.?\s?de\s?r\.?\s?l\.?|s\.?\s?l\.?)(\s+de\s+c\.?\s?v\.?)?(?=\s|,|$)/u', ' ', $c) ?? $c;
        $c = preg_replace('/\b(inc|llc|ltd|limited|gmbh|ag|se|kg|co|corp|corporation|sas|sapi|plc|bv|oy|ab)\b\.?/u', ' ', $c) ?? $c;
        $c = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $c) ?? $c;

        return trim(preg_replace('/\s+/u', ' ', $c) ?? $c);
    }

    /** Alternativa con las palabras de región y los países de la tabla cities (inglés), más largas primero. */
    private static function regionRegex(): string
    {
        if (self::$regionRegex !== null) {
            return self::$regionRegex;
        }
        $words = self::REGION_WORDS;
        try {
            if (Schema::hasTable('cities')) {
                foreach (DB::table('cities')->distinct()->pluck('country') as $country) {
                    $words[] = mb_strtolower((string) $country);
                }
            }
        } catch (Throwable) {
            // sin tabla de ciudades: solo la lista fija
        }
        $words = array_values(array_unique(array_filter($words, fn ($w) => $w !== '')));
        usort($words, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        return self::$regionRegex = '~(?<![\p{L}\p{N}])(?:' . implode('|', array_map(fn ($w) => preg_quote($w, '~'), $words)) . ')(?![\p{L}\p{N}])~u';
    }
}
