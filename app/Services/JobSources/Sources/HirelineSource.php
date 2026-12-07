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
        $cc = in_array(strtolower((string) $country), ['co'], true) ? 'co' : 'mx';
        $links = [];
        for ($page = 1; $page <= 3 && count($links) < $limit; $page++) {
            $res = $this->get("https://hireline.io/{$cc}/empleos", $page > 1 ? ['page' => $page] : []);
            if (! $res || ! $res->ok()) {
                break;
            }
            preg_match_all('~https://hireline\.io/' . $cc . '/empleos/[a-z0-9-]+/\d+~', $res->body(), $m);
            $links = array_values(array_unique(array_merge($links, $m[0])));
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
                'experience_level' => is_string($job['experienceRequirements'] ?? null) ? $job['experienceRequirements'] : null,
                // el JSON-LD trae el texto sin etiquetas ni saltos; la ficha HTML conserva párrafos, títulos y listas
                'description' => self::bodyHtml($res->body()) ?? $job['description'] ?? null,
                'description_full' => true,
            ]);
        }

        return $out;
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
