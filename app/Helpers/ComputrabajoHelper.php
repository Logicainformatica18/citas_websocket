<?php

namespace App\Helpers;

use App\Models\City;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Utilidades comunes a los comandos de Computrabajo.
 */
class ComputrabajoHelper
{
    /** Coordenadas ya resueltas en este proceso, por "iso2|ciudad". */
    private static array $coordsCache = [];

    private static float $lastNominatimCall = 0.0;

    /**
     * URL canónica de una oferta: sin fragmento (#lc=ListOffers-…, que cambia en
     * cada búsqueda), sin parámetros y sin barra final.
     */
    public static function canonicalUrl(string $url): string
    {
        $url = explode('#', $url, 2)[0];
        $url = explode('?', $url, 2)[0];

        return rtrim($url, '/');
    }

    /**
     * Ubica la ciudad solo dentro del país del dominio ($code = iso2, p. ej. "mx").
     * Primero en el catálogo cities; si no está, en Nominatim restringido al país.
     * Si no la encuentra, devuelve coordenadas vacías: nunca las de otro país.
     *
     * @return array{0: ?string, 1: ?float, 2: ?float} [ciudad, lat, lng]
     */
    public static function coords(?string $city, string $country, string $code): array
    {
        if (!$city || strtolower($city) === 'remote') {
            return [$city, null, null];
        }

        $key = strtolower($code) . '|' . mb_strtolower($city);

        return self::$coordsCache[$key] ??= self::lookup($city, $country, $code);
    }

    private static function lookup(string $city, string $country, string $code): array
    {
        $found = City::whereRaw('LOWER(city_ascii) = ?', [strtolower($city)])
            ->whereRaw('LOWER(iso2) = ?', [strtolower($code)])
            ->orderByDesc('population')
            ->first();

        if ($found) {
            return [$found->city, (float) $found->lat, (float) $found->lng];
        }

        $geo = self::geocode($city, $country, $code);

        return [$city, $geo['lat'] ?? null, $geo['lng'] ?? null];
    }

    /**
     * Consulta Nominatim restringido al país ($code = iso2), respetando su política
     * de uso: como máximo una petición por segundo.
     *
     * @return array{lat: float, lng: float, display_name: string}|null
     */
    public static function geocode(string $city, string $country, string $code): ?array
    {
        try {
            $wait = 1.0 - (microtime(true) - self::$lastNominatimCall);
            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }
            self::$lastNominatimCall = microtime(true);

            $res = Http::withHeaders(['User-Agent' => 'ObservatorioISIL/1.0'])
                ->timeout(10)
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q'            => "{$city}, {$country}",
                    'countrycodes' => strtolower($code),
                    'format'       => 'json',
                    'limit'        => 1,
                ]);

            if ($res->ok() && count($res->json()) > 0) {
                $data = $res->json()[0];

                return ['lat' => (float) $data['lat'], 'lng' => (float) $data['lon'], 'display_name' => $data['display_name'] ?? ''];
            }
        } catch (\Throwable $th) {
            Log::warning("⚠️ Error Nominatim {$city} ({$code}): " . $th->getMessage());
        }

        return null;
    }

    /**
     * Cabeceras de navegador. Con un User-Agent corto ("Mozilla/5.0") el detalle de la oferta responde 403
     * (comprobado el 2026-12-01); el listado responde 200 con cualquiera.
     */
    public const HEADERS = [
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'Accept-Language' => 'es-ES,es;q=0.9,en;q=0.8',
    ];

    /** @var array<string, array> detalle por URL (una descarga por oferta y proceso) */
    private static array $detailCache = [];

    /**
     * Descripción de la página de detalle de una oferta (texto plano). Una descarga por URL y proceso.
     * Devuelve "" si falla. Se mantiene por compatibilidad: los comandos usan fetchDetail().
     */
    public static function fetchDescription(string $url): string
    {
        return (string) (self::fetchDetail($url)['description'] ?? '');
    }

    /**
     * Detalle de una oferta: descripción (con sus saltos de línea), la lista "Requerimientos" (educación,
     * experiencia…), funciones del puesto si la descripción tiene una sección reconocible (FunctionsSection) y
     * los datos que se pueden leer de la lista. Una descarga por URL y proceso, con una pausa corta para no
     * saturar el sitio. Si falla, todo queda en null.
     *
     * @return array{description: ?string, requirements: ?string, education_level: ?string, experience_level: ?string,
     *               skills: ?string, functions: ?string, functions_headline: ?string, functions_origin: ?string, http_status: ?int}
     */
    public static function fetchDetail(string $url): array
    {
        $url = self::canonicalUrl($url);
        if (array_key_exists($url, self::$detailCache)) {
            return self::$detailCache[$url];
        }
        $detail = self::parseDetail(null);
        try {
            $response = Http::withHeaders(self::HEADERS)->timeout(20)->get($url);
            $detail = $response->ok() ? self::parseDetail($response->body()) : $detail;
            $detail['http_status'] = $response->status();
            if (! $response->ok()) {
                Log::warning('Computrabajo: el detalle de la oferta no respondió 200', ['url' => $url, 'status' => $response->status()]);
            }
        } catch (\Throwable $e) {
            Log::warning('Computrabajo: error al leer el detalle', ['url' => $url, 'error' => $e->getMessage()]);
        }
        usleep(random_int(300000, 800000));

        return self::$detailCache[$url] = $detail;
    }

    /**
     * Lee el HTML del detalle (estructura vigente desde 2026: div[div-link="oferta"] con la descripción en
     * párrafos p.mbB y la lista "Requerimientos" en ul.disc). Si la página usa la estructura antigua
     * (.description_offer .t_word_wrap), la toma como descripción.
     */
    public static function parseDetail(?string $html): array
    {
        $detail = [
            'description' => null, 'requirements' => null, 'education_level' => null, 'experience_level' => null,
            'skills' => null, 'functions' => null, 'functions_headline' => null, 'functions_origin' => null, 'http_status' => null,
        ];
        if ($html === null || $html === '') {
            return $detail;
        }
        $crawler = new \Symfony\Component\DomCrawler\Crawler($html);
        $root = $crawler->filter('[div-link="oferta"]');
        $paragraphs = [];
        $items = [];
        if ($root->count()) {
            $inRequirements = false;
            foreach ($root->first()->children() as $node) {
                $tag = strtolower($node->nodeName);
                $class = ' ' . ($node->getAttribute('class') ?? '') . ' ';
                $text = trim($node->textContent ?? '');
                if ($tag === 'p' && str_contains($class, ' fwB ') && preg_match('/^requerimientos/iu', $text)) {
                    $inRequirements = true;
                    continue;
                }
                if ($tag === 'p' && str_contains($class, ' fc_aux ')) {
                    continue;   // palabras clave y fecha de publicación
                }
                if ($tag === 'ul' && $inRequirements) {
                    foreach ($node->getElementsByTagName('li') as $li) {
                        $t = trim(preg_replace('/\s+/u', ' ', $li->textContent ?? '') ?? '');
                        if ($t !== '') {
                            $items[] = $t;
                        }
                    }
                    continue;
                }
                if ($tag === 'p' && ! $inRequirements) {
                    // Computrabajo muestra el texto con white-space: pre-line: los saltos de línea del HTML sí cuentan
                    $raw = str_replace(["\r\n", "\r", "\n"], '<br>', $node->ownerDocument->saveHTML($node));
                    $plain = \App\Support\HtmlText::toPlain($raw);
                    if ($plain !== null) {
                        $paragraphs[] = $plain;
                    }
                }
            }
        } else {
            $old = $crawler->filter('.description_offer .t_word_wrap');
            if ($old->count()) {
                $plain = \App\Support\HtmlText::toPlain($old->first()->html());
                if ($plain !== null) {
                    $paragraphs[] = $plain;
                }
            }
        }

        $detail['description'] = $paragraphs === [] ? null : implode("\n", $paragraphs);
        $detail['requirements'] = $items === [] ? null : implode("\n", $items);
        foreach ($items as $item) {
            if (preg_match('/^educaci[oó]n m[ií]nima:\s*(.+)$/iu', $item, $m)) {
                $detail['education_level'] = mb_substr(trim($m[1]), 0, 255);
            } elseif (preg_match('/^conocimientos:\s*(.+)$/iu', $item, $m)) {
                $detail['skills'] = trim($m[1]);
            } elseif (preg_match('/\bexperiencia\b/iu', $item) && $detail['experience_level'] === null) {
                $detail['experience_level'] = mb_substr($item, 0, 255);
            }
        }
        $functions = \App\Support\JobFunctions::fromDescription($detail['description']);
        foreach (['functions', 'functions_headline', 'functions_origin'] as $k) {
            $detail[$k] = $functions[$k] ?? null;
        }

        return $detail;
    }

    /** Columnas de job_offers que se llenan con el detalle (solo las que tienen valor). */
    public static function detailColumns(?array $detail): array
    {
        if ($detail === null) {
            return [];
        }
        $cols = [];
        foreach (['description', 'requirements', 'education_level', 'experience_level', 'skills', 'functions', 'functions_headline', 'functions_origin'] as $k) {
            if (($detail[$k] ?? null) !== null && $detail[$k] !== '') {
                $cols[$k] = $detail[$k];
            }
        }

        return $cols;
    }
}
