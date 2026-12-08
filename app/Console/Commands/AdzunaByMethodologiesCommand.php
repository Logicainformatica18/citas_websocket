<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Methodology;
use App\Models\JobOffer;
use App\Models\MethodologyMetric;
use App\Models\City;
use Carbon\Carbon;
use App\Helpers\RegionHelper;
use App\Services\ScraperRunService;
   use App\Models\MarketEntity;
    use App\Services\SourceStatusService;
use App\Support\OfferText;
class AdzunaByMethodologiesCommand extends Command
{
    protected $signature = 'adzuna:methodologies {--country=us} {--pages=1}';
    protected $description = '🌐 Importa ofertas laborales desde Adzuna por metodología, con geolocalización, modalidad y métricas diarias.';

    protected $stats = [
        'api_hits' => 0,
        'fallback' => 0,
        'mapped' => 0,
        'skipped' => 0,
    ];

    protected $capitalMap = [
        // 🌎 América
        'us' => ['city' => 'Washington D.C.', 'lat' => 38.8951, 'lng' => -77.0364, 'country' => 'United States'],
        'ca' => ['city' => 'Ottawa', 'lat' => 45.4215, 'lng' => -75.6997, 'country' => 'Canada'],
        'mx' => ['city' => 'Ciudad de México', 'lat' => 19.4326, 'lng' => -99.1332, 'country' => 'Mexico'],
        'br' => ['city' => 'Brasilia', 'lat' => -15.7939, 'lng' => -47.8828, 'country' => 'Brazil'],

        // 🌍 Europa
        'es' => ['city' => 'Madrid', 'lat' => 40.4168, 'lng' => -3.7038, 'country' => 'Spain'],
        'fr' => ['city' => 'París', 'lat' => 48.8566, 'lng' => 2.3522, 'country' => 'France'],
        'de' => ['city' => 'Berlín', 'lat' => 52.5200, 'lng' => 13.4050, 'country' => 'Germany'],
        'it' => ['city' => 'Roma', 'lat' => 41.9028, 'lng' => 12.4964, 'country' => 'Italy'],
        'gb' => ['city' => 'Londres', 'lat' => 51.5074, 'lng' => -0.1278, 'country' => 'United Kingdom'],
        'nl' => ['city' => 'Ámsterdam', 'lat' => 52.3676, 'lng' => 4.9041, 'country' => 'Netherlands'],
        'ch' => ['city' => 'Berna', 'lat' => 46.9480, 'lng' => 7.4474, 'country' => 'Switzerland'],
        'pl' => ['city' => 'Varsovia', 'lat' => 52.2297, 'lng' => 21.0122, 'country' => 'Poland'],

        // 🌏 Asia
        'in' => ['city' => 'Nueva Delhi', 'lat' => 28.6139, 'lng' => 77.2090, 'country' => 'India'],
        'sg' => ['city' => 'Singapur', 'lat' => 1.3521, 'lng' => 103.8198, 'country' => 'Singapore'],

        // 🌍 África
        'za' => ['city' => 'Pretoria', 'lat' => -25.7461, 'lng' => 28.1881, 'country' => 'South Africa'],

        // 🌏 Oceanía
        'au' => ['city' => 'Sídney', 'lat' => -33.8688, 'lng' => 151.2093, 'country' => 'Australia'],
        'nz' => ['city' => 'Wellington', 'lat' => -41.2865, 'lng' => 174.7762, 'country' => 'New Zealand'],

        // 🌐 Remoto
        'remote' => ['city' => 'Remoto', 'lat' => 0.0000, 'lng' => 0.0000, 'country' => 'Remote'],
    ];

public function handle()
{
$source = 'adzuna_methodologies';
    /* =====================================================
       0. REGISTRAR EJECUCIÓN DEL SCRAPER
    ===================================================== */
    $run = ScraperRunService::start(
        $this->signature,
        'Adzuna',
        'methodologies'
    );
     $baseUrl = config(
        'services.adzuna.base_url',
        'https://api.adzuna.com/v1/api/jobs'
    );

SourceStatusService::start(
    source: $source,
    runId: $run->id,
    config: [],
    apiUrl: $baseUrl
);
    $totalFoundAll = 0;
    $totalInsertedAll = 0;
    $totalSkippedAll = 0;

    /* =====================================================
       1. PARÁMETROS
    ===================================================== */

    $country = strtolower($this->option('country'));
    $pages   = (int) $this->option('pages');

    $appId  = config('services.adzuna.app_id');
    $appKey = config('services.adzuna.app_key');

   
    /* =====================================================
       2. METODOLOGÍAS DESDE market_entities
    ===================================================== */

   $methodologies = MarketEntity::where('entity_type','methodology')
    ->orderBy('id')
    ->get();
$this->info("Total metodologías encontradas: " . $methodologies->count());
    $this->info("🌍 Iniciando importación desde Adzuna...");

    /* =====================================================
       3. LOOP PRINCIPAL
    ===================================================== */

    foreach ($methodologies as $entity)
    {
        $this->info("Iterando metodología ID {$entity->id} - {$entity->name}");
        $marketEntityId = $entity->id;
        $mName = $entity->name;

        $this->warn("\n💡 Procesando metodología: {$mName}");

        /* =====================
           asegurar registro en methodologies
        ===================== */

      $methodology = $this->getMethodologyFromMarketEntity($marketEntityId, $mName);

if(!$methodology){
    $this->warn("⚠ Metodología {$mName} no existe en tabla methodologies — se usará solo market_entity");
}

        $mId = $methodology->id;

        $totalFound = 0;
        $totalNew = 0;
        $totalDuplicates = 0;
        $totalUnmapped = 0;

        $countries = [];
        $modalities = [];

        for ($page = 1; $page <= $pages; $page++)
        {
            $url = "{$baseUrl}/{$country}/search/{$page}"
                . "?app_id={$appId}&app_key={$appKey}"
                . "&results_per_page=100"
                . "&what=" . urlencode($mName);

            try {

                $response = Http::timeout(25)->get($url);

                if ($response->failed()) {
                    $this->error("❌ Error API (página {$page})");
                    continue;
                }

                $results = $response->json('results') ?? [];

                $totalFound += count($results);
                $totalFoundAll += count($results);

                foreach ($results as $job)
                {
                    $title   = $job['title'] ?? 'N/A';
                    $company = $job['company']['display_name'] ?? null;
                    $desc    = strtolower($job['description'] ?? '');

                    $loc = strtolower(
                        ($job['location']['display_name'] ?? '') . ' ' . $title
                    );

                    $urlJob = $job['redirect_url'] ?? null;

                    $modality = $this->detectModality($loc,$desc);

                    $area = $job['location']['area'] ?? [];

                    $city        = $area[1] ?? ($area[0] ?? null);
                    $countryName = $area[0] ?? null;

                    $isoToName = [
                        'DE'=>'Alemania','FR'=>'Francia','ES'=>'España',
                        'IT'=>'Italia','GB'=>'Reino Unido','US'=>'Estados Unidos',
                        'CA'=>'Canadá','BR'=>'Brasil','MX'=>'México',
                        'IN'=>'India','SG'=>'Singapur','NL'=>'Países Bajos',
                        'PL'=>'Polonia','BE'=>'Bélgica','CH'=>'Suiza',
                        'ZA'=>'Sudáfrica','NZ'=>'Nueva Zelanda',
                        'AU'=>'Australia','PT'=>'Portugal'
                    ];

                    $countryCode = strtoupper($countryName ?? $country);

                    $countryFull = $isoToName[$countryCode]
                        ?? ucfirst(strtolower($countryCode));

                    [$city,$latitude,$longitude] =
                        $this->getCoordsFromCountry(
                            $city,
                            strtolower($countryCode)
                        );

                    if (!$latitude || !$longitude)
                    {
                        if (isset($this->capitalMap[strtolower($countryCode)]))
                        {
                            $cap = $this->capitalMap[strtolower($countryCode)];

                            $city      = $cap['city'];
                            $latitude  = $cap['lat'];
                            $longitude = $cap['lng'];

                            $this->stats['fallback']++;
                        }
                        else
                        {
                            $this->stats['skipped']++;
                            $totalUnmapped++;
                            $totalSkippedAll++;
                            continue;
                        }
                    }

                    $existing = JobOffer::where(
                        'external_id',
                        $job['id'] ?? null
                    )->first();

                    if ($existing)
                    {
                        $existing->methodologies()->syncWithoutDetaching([
                            $mId => [
                                'market_entity_id' => $marketEntityId
                            ]
                        ]);

                        OfferText::fill($existing, $job['description'] ?? '');
                        $totalDuplicates++;
                        $totalSkippedAll++;
                        continue;
                    }

                    $region = RegionHelper::fromCountry($countryFull);

                    $offerText = OfferText::text($job['description'] ?? '');
                    $offer = JobOffer::create([
                        'title' => $title,
                        'company' => $company,
                        'country' => $countryFull,
                        'city' => $city,
                        'latitude' => $latitude,
                        'longitude' => $longitude,
                        'modality' => $modality,
                        'salary_min' => $job['salary_min'] ?? null,
                        'salary_max' => $job['salary_max'] ?? null,
                        'currency' => $job['salary_currency'] ?? 'USD',
                        'compensation_type' =>
                            $job['contract_time']
                            ?? $job['contract_type'],
                        'experience_level' =>
                            $this->extractExperience($desc),
                        'education_level' =>
                            $this->extractEducation($desc),
                        'certifications' =>
                            $this->extractCertifications($desc),
                        'skills' =>
                            $this->extractSkills($desc),
                        'requirements' =>
                            strip_tags($job['description'] ?? null),
                        'description' => $offerText,
                        'source' => 'Adzuna',
                        'external_id' => $job['id'] ?? null,
                        'url' => $urlJob,
                        'search_query' => $mName,
                        'published_at' =>
                            isset($job['created'])
                                ? Carbon::parse($job['created'])
                                : now(),
                        'region' => $region,
                    ] + OfferText::functions($offerText));

                    $offer->methodologies()->syncWithoutDetaching([
                        $mId => [
                            'market_entity_id' => $marketEntityId
                        ]
                    ]);

                    $totalNew++;
                    $totalInsertedAll++;

                    $countries[$countryFull] =
                        ($countries[$countryFull] ?? 0) + 1;

                    $modalities[$modality] =
                        ($modalities[$modality] ?? 0) + 1;
                }

                sleep(1.2);

            } catch (\Throwable $e) {

                Log::error("⚠️ {$mName}: {$e->getMessage()}");

                ScraperRunService::failed($run,$e);
SourceStatusService::failed(
    source: $source,
    runId: $run->id,
    e: $e,
    durationSeconds: now()->diffInSeconds($run->created_at)
);
              continue;
            }
        }

        MethodologyMetric::updateOrCreate(
        [
            'market_entity_id' => $marketEntityId,
            'run_date' => now()->toDateString(),
            'source' => 'Adzuna',
        ],
        [
            'methodology_id' => $mId,
            'methodology_name' => $mName,
            'jobs_found_count' => $totalFound,
            'jobs_new_count'   => $totalNew,
            'countries_breakdown' => $countries,
            'modality_breakdown'  => $modalities,
        ]
        );

        $this->info("✅ {$mName}: {$totalNew} nuevas | 🌍 {$totalFound} encontradas");
        SourceStatusService::progress(
    $source,
    $totalFoundAll,
    $totalInsertedAll,
    $totalSkippedAll
);
    }

    ScraperRunService::success(
        $run,
        $totalFoundAll,
        $totalInsertedAll,
        $totalSkippedAll
    );
SourceStatusService::success(
    source: $source,
    runId: $run->id,
    found: $totalFoundAll,
    inserted: $totalInsertedAll,
    skipped: $totalSkippedAll,
    durationSeconds: now()->diffInSeconds($run->created_at)
);
    $this->info("🎯 Proceso completado correctamente");

    return Command::SUCCESS;
}
    protected function detectModality(string $location, string $description): string
    {
        $text = strtolower($location . ' ' . $description);

        // 🌐 REMOTO
        if (
            str_contains($text, 'remote') ||
            str_contains($text, 'work from home') ||
            str_contains($text, 'home office') ||
            str_contains($text, 'teletrabajo') ||
            str_contains($text, 'anywhere') ||
            str_contains($text, 'fully remote')
        ) {
            return 'remote';
        }

        // 🔀 HÍBRIDO
        if (
            str_contains($text, 'hybrid') ||
            str_contains($text, 'híbrido') ||
            str_contains($text, 'mixto') ||
            str_contains($text, 'mix')
        ) {
            return 'hybrid';
        }

        // 🏢 PRESENCIAL (SOLO SI ES EXPLÍCITO)
        if (
            str_contains($text, 'on-site') ||
            str_contains($text, 'onsite') ||
            str_contains($text, 'presencial') ||
            str_contains($text, 'in office') ||
            str_contains($text, 'office based') ||
            str_contains($text, 'en oficina')
        ) {
            return 'presencial';
        }

        // ❓ NO PRECISA
        return 'no_precisa';
    }


    protected function getCoordsFromCountry(?string $city, ?string $countryCode)
    {
        if ($city && strtolower($city) !== 'remote') {
            $foundCity = City::whereRaw('LOWER(city_ascii) = ?', [strtolower($city)])
                ->when($countryCode, fn($q) => $q->whereRaw('LOWER(iso2) = ?', [strtolower($countryCode)]))
                ->first();

            if ($foundCity) {
                $this->stats['mapped']++;
                return [$foundCity->city, $foundCity->lat, $foundCity->lng];
            }

            [$lat, $lng] = $this->getCoords($city, $countryCode);
            if ($lat && $lng) {
                $this->stats['api_hits']++;
                return [$city, $lat, $lng];
            }
        }

        return [$city, null, null];
    }

    protected function getCoords(?string $city, ?string $country)
    {
        try {
            $res = Http::withHeaders(['User-Agent' => 'LaravelJobScraper/1.0'])
                ->timeout(10)
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => "{$city}, {$country}",
                    'format' => 'json',
                    'limit' => 1,
                ]);

            if ($res->ok() && count($res->json()) > 0) {
                $data = $res->json()[0];
                return [(float) $data['lat'], (float) $data['lon']];
            }
        } catch (\Throwable $th) {
            Log::warning("🌍 Error geocodificando {$city}, {$country}: " . $th->getMessage());
        }

        return [null, null];
    }
    // 🧩 Extrae nivel de experiencia
    protected function extractExperience(string $text): ?string
    {
        $t = strtolower($text);
        return match (true) {
            str_contains($t, 'senior') || str_contains($t, 'sr.') => 'senior',
            str_contains($t, 'mid-level') || str_contains($t, 'semi senior') => 'mid',
            str_contains($t, 'junior') || str_contains($t, 'jr.') => 'junior',
            default => null,
        };
    }

    // 🎓 Detecta nivel educativo
    protected function extractEducation(string $text): ?string
    {
        $t = strtolower($text);
        return match (true) {
            str_contains($t, 'bachelor') || str_contains($t, 'licenciatura') => 'bachelor',
            str_contains($t, 'master') || str_contains($t, 'maestría') => 'master',
            str_contains($t, 'phd') || str_contains($t, 'doctorado') => 'phd',
            str_contains($t, 'technical') || str_contains($t, 'tecnico') => 'technical',
            default => null,
        };
    }

    // 🏅 Busca certificaciones comunes
    protected function extractCertifications(string $text): ?string
    {
        $t = strtolower($text);
        $found = [];

        foreach (['aws', 'azure', 'google cloud', 'scrum', 'pmp', 'cisco', 'ccna', 'itil'] as $cert) {
            if (str_contains($t, $cert))
                $found[] = strtoupper($cert);
        }

        return !empty($found) ? implode(', ', $found) : null;
    }

    // 🧩 Extrae habilidades técnicas
    protected function extractSkills(string $text): ?string
    {
        $t = strtolower($text);
        $skills = [];

        foreach (['python', 'java', 'php', 'laravel', 'react', 'vue', 'sql', 'docker', 'aws', 'git', 'node'] as $skill) {
            if (str_contains($t, $skill))
                $skills[] = strtoupper($skill);
        }

        return !empty($skills) ? implode(', ', $skills) : null;
    }
protected function getMethodologyFromMarketEntity($marketEntityId, $methodologyName)
{
    return Methodology::firstOrCreate(
        ['market_entity_id' => $marketEntityId],
        ['name' => $methodologyName]
    );
}
}
