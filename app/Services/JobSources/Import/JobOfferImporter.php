<?php

namespace App\Services\JobSources\Import;

use App\Console\Commands\Traits\JobFilterTrait;
use App\Helpers\RegionHelper;
use App\Models\JobOffer;
use App\Services\AiClassification\TitleKey;
use App\Services\JobOffers\TitleExclusionMatcher;
use App\Services\Matching\OfferEntityLinker;
use App\Support\HtmlText;
use App\Support\JobFunctions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Guarda en job_offers una oferta normalizada por un adaptador de App\Services\JobSources (fase 2).
 *
 * Mismo flujo que los scrapers actuales:
 *   - filtro TI por título: lista negra de JobFilterTrait + palabra TI explícita o entidad del catálogo
 *     detectada (sin IA); la exclusión por palabras clave (job_title_exclusion_keywords) la aplica el
 *     modelo al crear (JobOffer::booted) y la clasificación TI con IA la hace después ai:classify
 *     (dentro de jobs:run-all), que hereda por title_key; el rol se asigna por title_key (Hallazgos por rol).
 *   - entidades: OfferEntityLinker (lenguajes, tecnologías, certificaciones) con el texto completo.
 *   - descripción completa en description (texto con párrafos y viñetas), requisitos en requirements y
 *     funciones con JobFunctions, desde la creación; si la oferta ya existía sin descripción, se completa.
 *
 * Deduplicación: misma fuente + external_id; misma URL (índice único); y entre fuentes, misma empresa
 * (normalizada) + mismo title_key + fecha de publicación a ±DEDUP_DAYS días.
 */
final class JobOfferImporter
{
    use JobFilterTrait;

    public const DEDUP_DAYS = 10;

    /** requirements y functions son TEXT (64 KB). */
    private const TEXT_MAX_BYTES = 60000;

    private const ENTITY_TYPES = ['languages', 'technologies', 'certifications'];

    /** @var array<string, int> */
    public array $stats = ['insertadas' => 0, 'completadas' => 0, 'existentes' => 0, 'duplicadas' => 0, 'no_ti' => 0, 'excluidas' => 0, 'invalidas' => 0, 'con_descripcion' => 0];

    /** @var array<string, array{0: ?string, 1: ?string}> iso2 => [país, capital] y caché de búsquedas */
    private array $geoCache = [];

    public function __construct(private readonly string $source, private readonly bool $dryRun = false)
    {
    }

    /** ¿Ya está guardada con descripción? (los adaptadores la omiten sin pedir su detalle) */
    public function known(string $externalId): bool
    {
        return JobOffer::where('source', $this->source)->where('external_id', $externalId)
            ->whereNotNull('description')->where('description', '!=', '')->exists();
    }

    /**
     * @param  array<string, mixed>  $o  oferta de JobSource::offer()
     * @return string resultado: insertada | completada | existente | duplicada | no_ti | excluida | invalida
     */
    public function import(array $o, string $searchQuery): string
    {
        $title = trim((string) ($o['title'] ?? ''));
        if ($title === '' || empty($o['external_id'])) {
            return $this->count('invalidas', 'invalida');
        }

        $html = (string) ($o['description'] ?? '');
        $description = $this->text($html);
        $requirementsSection = $this->text($o['requirements_field'] ?? null);
        $body = OfferEntityLinker::body($html, $o['requirements_field'] ?? null, $o['functions_field'] ?? null);

        // Entidades del catálogo que menciona la oferta (también deciden si es TI cuando el título es ambiguo)
        $entities = [];
        foreach (self::ENTITY_TYPES as $type) {
            $entities[$type] = array_keys(OfferEntityLinker::for($type)->match($title, $body));
        }
        $hasEntities = array_filter($entities) !== [];

        if (! $this->isTechRelated($title) || (! TitleExclusionMatcher::hasTiWord($title) && ! $hasEntities)) {
            return $this->count('no_ti', 'no_ti');
        }

        // funciones: el campo propio de la fuente (Lever "lists", SmartRecruiters jobDescription) o la sección de la descripción
        $functions = ($o['functions_field'] ?? null) !== null
            ? JobFunctions::fromField($o['functions_field'], null)
            : JobFunctions::fromDescription($html);
        if (($functions['functions'] ?? null) === null && ($o['functions_field'] ?? null)) {
            $functions = JobFunctions::fromDescription($html);
        }
        $requirements = $requirementsSection ?? ($description !== null ? $this->cut(OfferEntityLinker::plain($html)) : null);

        // 1) misma fuente
        $existing = JobOffer::where('source', $this->source)->where('external_id', (string) $o['external_id'])->first();
        if ($existing) {
            return $this->refresh($existing, $description, $requirements, $functions, $entities, 'existentes', 'existente');
        }

        // 2) misma URL (índice único) o 3) misma oferta publicada por otra fuente
        $published = $this->date($o['published_at'] ?? null);
        $duplicate = (! empty($o['url']) ? JobOffer::where('url', $o['url'])->first() : null)
            ?? $this->crossSourceDuplicate($title, $o['company'] ?? null, $published);
        if ($duplicate) {
            return $this->refresh($duplicate, $description, $requirements, $functions, $entities, 'duplicadas', 'duplicada');
        }

        [$country, $iso, $city, $lat, $lng] = $this->geo($o['country'] ?? null, $o['location'] ?? null, $o['modality'] ?? null);

        if ($this->dryRun) {
            $this->stats['con_descripcion'] += $description !== null ? 1 : 0;

            return $this->count('insertadas', 'insertada');
        }

        $offer = JobOffer::create([
            'title' => mb_substr($title, 0, 255),
            'company' => $o['company'] ? mb_substr((string) $o['company'], 0, 255) : null,
            'country' => $country,
            'region' => $country ? RegionHelper::fromCountry($country) : null,
            'city' => $city,
            'latitude' => $lat,
            'longitude' => $lng,
            'modality' => self::modality($o['modality'] ?? null, $o['location'] ?? null),
            'experience_level' => self::experience($o['experience_level'] ?? null, $title),
            'salary_min' => $o['salary_min'] ?? null,
            'salary_max' => $o['salary_max'] ?? null,
            'currency' => $o['currency'] ? mb_substr((string) $o['currency'], 0, 10) : null,
            'description' => $description,
            'requirements' => $requirements,
            ...$functions,
            'source' => $this->source,
            'external_id' => mb_substr((string) $o['external_id'], 0, 255),
            'url' => $o['url'] ? mb_substr((string) $o['url'], 0, 255) : null,
            'search_query' => mb_substr($searchQuery, 0, 255),
            'published_at' => $published ?? now(),
        ]);

        // la exclusión por título (modelo) cancela el guardado: save() devuelve false y no hay id
        if (! $offer->exists) {
            return $this->count('excluidas', 'excluida');
        }

        $this->attach($offer, $entities);
        $this->stats['con_descripcion'] += $description !== null ? 1 : 0;

        return $this->count('insertadas', 'insertada');
    }

    /** Oferta ya guardada: completa descripción, requisitos y funciones vacíos y asocia las entidades. */
    private function refresh(JobOffer $offer, ?string $description, ?string $requirements, array $functions, array $entities, string $stat, string $result): string
    {
        if ($this->dryRun) {
            return $this->count($stat, $result);
        }
        $changes = [];
        if ($description !== null && trim((string) $offer->description) === '') {
            $changes['description'] = $description;
        }
        if ($requirements !== null && trim((string) $offer->requirements) === '') {
            $changes['requirements'] = $requirements;
        }
        if ($changes) {
            $offer->forceFill($changes)->save();
        }
        $filled = JobFunctions::fillMissing($offer, $functions);
        $this->attach($offer, $entities);

        return $changes || $filled ? $this->count('completadas', 'completada') : $this->count($stat, $result);
    }

    private function crossSourceDuplicate(string $title, ?string $company, ?Carbon $published): ?JobOffer
    {
        $key = TitleKey::key($title);
        $companyKey = self::companyKey($company);
        $prefix = explode(' ', $companyKey)[0];
        if ($key === '' || mb_strlen($prefix) < 2) {
            return null;
        }
        [$from, $to] = [($published ?? now())->copy()->subDays(self::DEDUP_DAYS), ($published ?? now())->copy()->addDays(self::DEDUP_DAYS)];

        // Candidatos por empresa (índice idx_jo_company, prefijo) y fecha. title_key solo existe en las ofertas
        // creadas desde que se agregó la columna: para el histórico se calcula desde el título.
        return JobOffer::where('company', 'like', addcslashes($prefix, '%_\\') . '%')
            ->where('source', '!=', $this->source)
            ->where(fn ($q) => $q->whereBetween('published_at', [$from, $to])
                ->orWhere(fn ($q) => $q->whereNull('published_at')->whereBetween('created_at', [$from, $to])))
            ->limit(2000)
            ->get()
            ->first(fn (JobOffer $o) => self::companyKey($o->company) === $companyKey
                && ($o->title_key ?: TitleKey::key($o->title)) === $key);
    }

    /** "Bosch Group GmbH" → "bosch group"; "Kavak.com, Inc." → "kavak"; "Banbajío S.A. de C.V." → "banbajío". */
    public static function companyKey(?string $company): string
    {
        $c = mb_strtolower(trim((string) $company));
        $c = preg_replace('/\.(com|io|ai|co)\b/u', '', $c) ?? $c;
        $c = preg_replace('/\b(s\.?\s?a\.?\s?p\.?\s?i\.?|s\.?\s?a\.?\s?c\.?|s\.?\s?a\.?|s\.?\s?de\s?r\.?\s?l\.?|s\.?\s?l\.?)(\s+de\s+c\.?\s?v\.?)?(?=\s|,|$)/u', ' ', $c) ?? $c;
        $c = preg_replace('/\b(inc|llc|ltd|limited|gmbh|ag|se|kg|co|corp|corporation|sas|sapi|plc|bv|oy|ab)\b\.?/u', ' ', $c) ?? $c;
        $c = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $c) ?? $c;

        return trim(preg_replace('/\s+/u', ' ', $c) ?? $c);
    }

    private function attach(JobOffer $offer, array $entities): void
    {
        foreach ($entities as $type => $ids) {
            if ($ids) {
                OfferEntityLinker::for($type)->attach($offer, $ids);
            }
        }
    }

    /* ---------------------------------------------------------------- texto */

    /** HTML o texto → texto plano con párrafos y viñetas (null si queda vacío). */
    private function text(?string $html): ?string
    {
        $plain = HtmlText::toPlain(JobFunctions::asHtml($html));

        return $plain === null || trim($plain) === '' ? null : $this->cut(trim($plain));
    }

    private function cut(string $s): string
    {
        return strlen($s) > self::TEXT_MAX_BYTES ? mb_strcut($s, 0, self::TEXT_MAX_BYTES, 'UTF-8') : $s;
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return is_string($value) && trim($value) !== '' ? Carbon::parse($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function count(string $stat, string $result): string
    {
        $this->stats[$stat]++;

        return $result;
    }

    /* ------------------------------------------------------------ geografía */

    /**
     * País (nombre en inglés de la tabla cities, como la mayoría de las fuentes), ISO-2, ciudad y coordenadas.
     * Remoto sin país → "Remote" sin coordenadas. Ciudad desconocida → capital del país.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string, 3: ?float, 4: ?float}
     */
    private function geo(?string $country, ?string $location, ?string $modality): array
    {
        $iso = $this->iso($country);
        $parts = array_values(array_filter(array_map('trim', preg_split('/[,|\/(\)·–-]+/u', (string) $location) ?: [])));
        if ($iso === null) {
            foreach (array_reverse($parts) as $p) {
                if ($iso = $this->iso($p)) {
                    break;
                }
            }
        }
        if ($iso === null) {
            $remote = preg_match('/remot|anywhere|worldwide|latam|global/i', $location . ' ' . $modality);

            return [$remote ? 'Remote' : null, null, null, null, null];
        }

        $name = $this->countryName($iso);
        foreach ($parts as $p) {
            if (mb_strlen($p) < 3 || preg_match('/remot|hybrid|híbrido|anywhere|latam/i', $p)) {
                continue;
            }
            $city = DB::table('cities')->where('iso2', $iso)->where('city_ascii', \Illuminate\Support\Str::ascii($p))->orderByDesc('population')->first(['city', 'lat', 'lng']);
            if ($city) {
                return [$name, $iso, $city->city, (float) $city->lat, (float) $city->lng];
            }
        }
        $capital = $this->geoCache["cap:{$iso}"] ??= DB::table('cities')->where('iso2', $iso)->where('capital', 'primary')->orderByDesc('population')->first(['city', 'lat', 'lng']);

        return [$name, $iso, $capital->city ?? null, isset($capital->lat) ? (float) $capital->lat : null, isset($capital->lng) ? (float) $capital->lng : null];
    }

    private const COUNTRY_ALIASES = [
        'usa' => 'US', 'united states' => 'US', 'estados unidos' => 'US', 'uk' => 'GB', 'united kingdom' => 'GB', 'reino unido' => 'GB',
        'méxico' => 'MX', 'mexico' => 'MX', 'cdmx' => 'MX', 'perú' => 'PE', 'peru' => 'PE', 'españa' => 'ES', 'spain' => 'ES',
        'deutschland' => 'DE', 'alemania' => 'DE', 'germany' => 'DE', 'brasil' => 'BR', 'brazil' => 'BR', 'colombia' => 'CO',
        'chile' => 'CL', 'argentina' => 'AR', 'uruguay' => 'UY', 'ecuador' => 'EC', 'bolivia' => 'BO', 'paraguay' => 'PY',
        'costa rica' => 'CR', 'canada' => 'CA', 'canadá' => 'CA', 'france' => 'FR', 'francia' => 'FR', 'portugal' => 'PT',
        'netherlands' => 'NL', 'países bajos' => 'NL', 'poland' => 'PL', 'india' => 'IN', 'ireland' => 'IE', 'italy' => 'IT',
        'switzerland' => 'CH', 'schweiz' => 'CH', 'austria' => 'AT', 'österreich' => 'AT', 'singapore' => 'SG', 'australia' => 'AU',
    ];

    private function iso(?string $value): ?string
    {
        $v = mb_strtolower(trim((string) $value));
        if ($v === '' || mb_strlen($v) > 40) {
            return null;
        }
        if (array_key_exists("iso:{$v}", $this->geoCache)) {
            return $this->geoCache["iso:{$v}"];
        }
        $iso = self::COUNTRY_ALIASES[$v] ?? null;
        if ($iso === null && preg_match('/^[a-z]{2}$/', $v)) {
            $iso = DB::table('cities')->where('iso2', strtoupper($v))->exists() ? strtoupper($v) : null;
        }
        if ($iso === null && mb_strlen($v) > 3) {
            $iso = DB::table('cities')->whereRaw('LOWER(country) = ?', [$v])->value('iso2');
        }

        return $this->geoCache["iso:{$v}"] = $iso;
    }

    private function countryName(string $iso): ?string
    {
        return $this->geoCache["name:{$iso}"] ??= DB::table('cities')->where('iso2', $iso)->value('country');
    }

    /* ------------------------------------------------- modalidad y seniority */

    /** Valores de job_offers.modality que ya usan los scrapers: remote | hybrid | presencial | no_precisa. */
    public static function modality(?string $modality, ?string $location): string
    {
        $t = mb_strtolower($modality . ' ' . $location);

        return match (true) {
            (bool) preg_match('/hybrid|híbrid|home office|mixto/u', $t) => 'hybrid',
            (bool) preg_match('/remot|telecommut|anywhere|teletrabajo/u', $t) => 'remote',
            (bool) preg_match('/on.?site|in.?office|presencial|office/u', $t) => 'presencial',
            default => 'no_precisa',
        };
    }

    /** senior | mid | junior (como extractExperience() de los scrapers actuales) o null. */
    public static function experience(?string $level, string $title): ?string
    {
        foreach ([$level, $title] as $t) {
            $t = mb_strtolower((string) $t);
            if (preg_match('/\b(senior|sr\.?|lead|principal|staff|head|director|líder|lider)\b/u', $t)) {
                return 'senior';
            }
            if (preg_match('/\b(mid|middle|intermediate|semi.?senior|ssr|experienced)\b/u', $t)) {
                return 'mid';
            }
            if (preg_match('/\b(junior|jr\.?|entry|trainee|intern|internship|practicante|graduate|werkstudent|praktikum)\b/u', $t)) {
                return 'junior';
            }
        }

        return null;
    }
}
