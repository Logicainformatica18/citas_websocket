<?php

namespace App\Console\Commands\Scraping;

use App\Helpers\ComputrabajoHelper;
use App\Helpers\RegionHelper;
use App\Models\JobOffer;
use App\Services\ScraperRunService;
use App\Services\SourceStatusService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Symfony\Component\DomCrawler\Crawler;
use Throwable;

/**
 * Ofertas TI de Computrabajo por categoría y por búsquedas generales del puesto, con su detalle (descripción,
 * requerimientos y funciones). Complementa a los scrapers por tecnología/lenguaje, que solo encuentran avisos que
 * nombran una tecnología concreta: "Analista de soporte TI", "Ingeniero de redes", "Analista QA"...
 *
 *   - Categoría oficial del sitio: /empleos-de-informatica-y-telecom (Informática / Telecomunicaciones).
 *   - Búsquedas: /trabajo-de-{consulta}.
 *   - Solo crea ofertas nuevas (por URL canónica); una descarga del detalle por oferta nueva, con pausa.
 *   - La clasificación TI la hace después ai:classify (ti_status queda "pendiente" o heredado por título).
 *
 * No está en jobs:run-all. Respeta robots.txt (las rutas de listado y detalle no están excluidas).
 *   php artisan computrabajo:search-ti --country=pe --pages=40
 */
class ComputrabajoSearchTiCommand extends Command
{
    protected $signature = 'computrabajo:search-ti
        {--country=pe : Dominio del país (pe, mx, co, cl, ar…)}
        {--pages=40 : Páginas por listado (30 avisos por página)}
        {--queries=desarrollador,programador,analista-de-datos,soporte-ti,analista-qa,ciberseguridad,redes,analista-de-sistemas,ingeniero-de-sistemas : Búsquedas además de la categoría (separadas por coma)}
        {--no-category : Omitir la categoría Informática / Telecomunicaciones}
        {--max-new=3000 : Máximo de ofertas nuevas en la corrida}
        {--dry-run : Recorre los listados y cuenta, sin descargar el detalle ni guardar}';

    protected $description = 'Busca ofertas TI de Computrabajo por categoría y puesto, y guarda las nuevas con su descripción';

    private const COUNTRIES = ['pe' => 'Perú', 'mx' => 'México', 'co' => 'Colombia', 'cl' => 'Chile', 'ar' => 'Argentina',
        'ec' => 'Ecuador', 'uy' => 'Uruguay', 've' => 'Venezuela', 'bo' => 'Bolivia'];

    public function handle(): int
    {
        $code = strtolower((string) $this->option('country'));
        $country = self::COUNTRIES[$code] ?? null;
        if ($country === null) {
            $this->error('País no soportado: ' . implode(', ', array_keys(self::COUNTRIES)));

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $maxNew = max(1, (int) $this->option('max-new'));
        $pages = max(1, (int) $this->option('pages'));

        $lists = [];
        if (! $this->option('no-category')) {
            $lists['categoria:informatica-y-telecom'] = 'empleos-de-informatica-y-telecom';
        }
        foreach (array_filter(array_map('trim', explode(',', (string) $this->option('queries')))) as $q) {
            $lists[str_replace('-', ' ', $q)] = 'trabajo-de-' . $q;
        }

        $run = $dry ? null : ScraperRunService::start('computrabajo:search-ti', 'Computrabajo', $code);
        $stats = ['vistos' => 0, 'conocidos' => 0, 'nuevos' => 0, 'con_descripcion' => 0, 'con_funciones' => 0, 'sin_detalle' => 0];
        $seen = [];

        try {
            foreach ($lists as $query => $path) {
                $this->info("▶ {$country}: {$path}");
                for ($p = 1; $p <= $pages && $stats['nuevos'] < $maxNew; $p++) {
                    $url = "https://{$code}.computrabajo.com/{$path}" . ($p > 1 ? "?p={$p}" : '');
                    $cards = $this->listing($url);
                    if ($cards === null) {
                        $this->warn("  página {$p}: sin respuesta");
                        break;
                    }
                    if ($cards === []) {
                        break;
                    }
                    $newOnPage = 0;
                    foreach ($cards as $card) {
                        if (isset($seen[$card['url']])) {
                            continue;
                        }
                        $seen[$card['url']] = true;
                        $stats['vistos']++;
                        if (JobOffer::where('source', 'Computrabajo')->where('url', $card['url'])->exists()) {
                            $stats['conocidos']++;
                            continue;
                        }
                        $newOnPage++;
                        if ($dry) {
                            $stats['nuevos']++;
                            continue;
                        }
                        $this->store($card, $query, $code, $country, $stats);
                        if ($stats['nuevos'] >= $maxNew) {
                            break;
                        }
                    }
                    $this->line("  página {$p}: " . count($cards) . " avisos, {$newOnPage} nuevos");
                    usleep(random_int(800000, 1600000));
                }
            }
        } catch (Throwable $e) {
            if ($run) {
                ScraperRunService::failed($run, $e);
            }
            throw $e;
        }

        if ($run) {
            ScraperRunService::success($run, $stats['vistos'], $stats['nuevos'], $stats['conocidos']);
            SourceStatusService::progress('Computrabajo', $stats['vistos'], $stats['nuevos'], $stats['conocidos']);
        }
        $this->table(['Resultado', 'Ofertas'], array_map(fn ($k, $v) => [$k, $v], array_keys($stats), $stats));

        return self::SUCCESS;
    }

    /** Avisos de una página de listado: [['title','company','url','city']], [] si no hay, null si falló. */
    private function listing(string $url): ?array
    {
        try {
            $res = Http::withHeaders(ComputrabajoHelper::HEADERS)->timeout(15)->retry(2, 2000, throw: false)->get($url);
        } catch (Throwable) {
            return null;
        }
        if (! $res->successful()) {
            return null;
        }
        $host = parse_url($url, PHP_URL_SCHEME) . '://' . parse_url($url, PHP_URL_HOST);
        $out = [];
        (new Crawler($res->body()))->filter('article[class*="box_offer"]')->each(function (Crawler $a) use (&$out, $host) {
            $link = $a->filter('h2 a');
            if ($link->count() === 0) {
                return;
            }
            $href = (string) $link->attr('href');
            $out[] = [
                'title' => trim($link->text()),
                'company' => $a->filter('p.fc_base a')->count() ? trim($a->filter('p.fc_base a')->text()) : null,
                'url' => ComputrabajoHelper::canonicalUrl(str_starts_with($href, 'http') ? $href : $host . $href),
            ];
        });

        return $out;
    }

    private function store(array $card, string $query, string $code, string $country, array &$stats): void
    {
        $detail = ComputrabajoHelper::fetchDetail($card['url']);
        $columns = ComputrabajoHelper::detailColumns($detail);
        $city = preg_match('/-en-([a-z-]+)-[A-Z0-9]+/', $card['url'], $m) ? ucwords(str_replace('-', ' ', $m[1])) : null;
        [$city, $lat, $lng] = ComputrabajoHelper::coords($city, $country, $code);

        JobOffer::create([
            'title' => mb_substr($card['title'], 0, 255),
            'company' => $card['company'],
            'country' => $country,
            'region' => RegionHelper::fromCountry($country),
            'city' => $city,
            'latitude' => $lat,
            'longitude' => $lng,
            'source' => 'Computrabajo',
            ...$columns,
            'search_query' => $query,
            'url' => $card['url'],
            'published_at' => now(),
        ]);

        $stats['nuevos']++;
        $stats['con_descripcion'] += ! empty($columns['description']) ? 1 : 0;
        $stats['con_funciones'] += ! empty($columns['functions']) ? 1 : 0;
        $stats['sin_detalle'] += empty($columns['description']) ? 1 : 0;
    }
}
