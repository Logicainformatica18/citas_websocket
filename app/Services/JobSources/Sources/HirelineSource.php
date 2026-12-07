<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/**
 * Hireline (México y Colombia, solo tecnología). Sin API pública: listado HTML paginado
 * (/mx/empleos?page=N, permitido por robots.txt; la búsqueda ?k= y /api/v1/* están prohibidas)
 * y ficha de cada aviso con JSON-LD JobPosting (schema.org), que trae la descripción completa.
 */
class HirelineSource extends JobSource
{
    protected int $pauseMs = 1500;

    public function key(): string { return 'hireline'; }
    public function name(): string { return 'Hireline'; }
    public function region(): string { return 'México (y Colombia: /co/empleos)'; }
    public function descriptionMode(): string { return 'detail'; }

    public function access(): array
    {
        return [
            'type' => 'Scraping',
            'key' => 'No',
            'limits' => 'Sin API; robots.txt permite /mx/empleos?page=N y las fichas; prohíbe ?k= y /api/v1/*. Pausa de 1,5 s',
            'pagination' => 'page=N (~30 páginas en /mx/empleos)',
            'docs' => 'https://hireline.io/robots.txt',
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $cc = in_array(strtolower((string) ($country ?? $this->config('country'))), ['co'], true) ? 'co' : 'mx';

        // robots.txt se lee en cada corrida: si prohíbe el listado o las fichas, no se pide nada más
        $robots = $this->robots();
        if (! self::allowed($robots['disallow'], "/{$cc}/empleos?page=2") || ! self::allowed($robots['disallow'], "/{$cc}/empleos/ejemplo/1")) {
            $this->note('robots.txt prohíbe el listado o las fichas: corrida cancelada');

            return [];
        }
        if ($robots['delay'] > 0) {
            $this->pauseMs = max($this->pauseMs, (int) ($robots['delay'] * 1000));
        }

        $pages = max(1, min(10, (int) $this->config('pages', 3)));
        $links = [];
        for ($page = 1; $page <= $pages && count($links) < $limit * 3; $page++) {
            $res = $this->get("https://hireline.io/{$cc}/empleos", $page > 1 ? ['page' => $page] : []);
            if (! $res || ! $res->ok()) {
                break;
            }
            preg_match_all('~https://hireline\.io/' . $cc . '/empleos/[a-z0-9-]+/\d+~', $res->body(), $m);
            // las fichas ya guardadas con descripción no se vuelven a pedir
            $new = array_filter($m[0], fn ($u) => ! $this->isKnown(preg_match('~/(\d+)$~', $u, $id) ? $id[1] : null));
            $links = array_values(array_unique(array_merge($links, $new)));
            if (count($links) >= $limit) {
                break;
            }
        }
        if (strtolower($query) !== 'developer') {
            $this->note('Sin búsqueda por palabra (robots.txt prohíbe ?k=): se toma el listado general, que ya es solo de tecnología');
        }

        $out = [];
        foreach (array_slice($links, 0, $limit) as $url) {
            $res = $this->get($url);
            $job = $res?->ok() ? self::jobPosting($res->body()) : null;
            if (! $job) {
                continue;
            }
            $addr = $job['jobLocation']['address'] ?? [];
            $value = $job['baseSalary']['value'] ?? [];
            preg_match('~/(\d+)$~', $url, $id);
            $out[] = $this->offer([
                'external_id' => $id[1] ?? $url,
                'title' => $job['title'] ?? null,
                'company' => $job['hiringOrganization']['name'] ?? null,
                'location' => trim(($addr['addressLocality'] ?? '') . ', ' . ($addr['addressRegion'] ?? ''), ', '),
                'country' => $addr['addressCountry'] ?? ($job['applicantLocationRequirements'][0]['name'] ?? ($cc === 'co' ? 'Colombia' : 'México')),
                'published_at' => self::date($job['datePosted'] ?? null),
                'url' => $url,
                'modality' => ($job['jobLocationType'] ?? null) === 'TELECOMMUTE' ? 'Remote' : null,
                'salary' => self::salary($value['minValue'] ?? null, $value['maxValue'] ?? null, $job['baseSalary']['currency'] ?? null, $value['unitText'] ?? null),
                'salary_min' => $value['minValue'] ?? null,
                'salary_max' => $value['maxValue'] ?? null,
                'currency' => $job['baseSalary']['currency'] ?? null,
                'experience_level' => is_string($job['experienceRequirements'] ?? null) ? $job['experienceRequirements'] : null,
                // el JSON-LD trae el texto sin etiquetas ni saltos; la ficha HTML conserva párrafos, títulos y listas
                'description' => self::bodyHtml($res->body()) ?? $job['description'] ?? null,
                'description_full' => true,
            ]);
        }

        return $out;
    }

    /**
     * Reglas de robots.txt para "User-agent: *" (Disallow y Crawl-delay).
     *
     * @return array{disallow: array<int, string>, delay: float}
     */
    private function robots(): array
    {
        $res = $this->get('https://hireline.io/robots.txt');
        $out = ['disallow' => [], 'delay' => 0.0];
        if (! $res || ! $res->ok()) {
            return $out;
        }
        $applies = false;
        $prevWasAgent = false;
        foreach (preg_split('/\R/', $res->body()) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if (! str_contains($line, ':')) {
                continue;
            }
            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);
            if ($field === 'user-agent') {
                $applies = $prevWasAgent ? ($applies || $value === '*') : $value === '*';
                $prevWasAgent = true;

                continue;
            }
            $prevWasAgent = false;
            if ($applies && $field === 'disallow' && $value !== '') {
                $out['disallow'][] = $value;
            } elseif ($applies && $field === 'crawl-delay' && is_numeric($value)) {
                $out['delay'] = (float) $value;
            }
        }

        return $out;
    }

    /** ¿La ruta queda fuera de todas las reglas Disallow? (admite * y $) */
    public static function allowed(array $disallow, string $path): bool
    {
        foreach ($disallow as $rule) {
            $regex = '~^' . str_replace(['\*', '\$'], ['.*', '$'], preg_quote($rule, '~')) . '~';
            if (preg_match($regex, $path)) {
                return false;
            }
        }

        return true;
    }

    /** Cuerpo HTML de la descripción en la ficha (bloque "ul-disc overflow-wrap"). */
    public static function bodyHtml(string $html): ?string
    {
        if (! preg_match('~<div class="[^"]*ul-disc overflow-wrap[^"]*">(.*?)</div>\s*(?:<div class="h-px|</div>)~is', $html, $m)) {
            return null;
        }
        $body = trim($m[1]);

        return mb_strlen(strip_tags($body)) > 100 ? $body : null;
    }

    /** Primer bloque JSON-LD de tipo JobPosting de una página. */
    public static function jobPosting(string $html): ?array
    {
        preg_match_all('~<script[^>]+application/ld\+json[^>]*>(.*?)</script>~is', $html, $m);
        foreach ($m[1] as $raw) {
            $data = json_decode(trim($raw), true);
            foreach (isset($data['@type']) ? [$data] : ($data['@graph'] ?? (is_array($data) ? $data : [])) as $node) {
                if (is_array($node) && ($node['@type'] ?? null) === 'JobPosting') {
                    return $node;
                }
            }
        }

        return null;
    }
}
