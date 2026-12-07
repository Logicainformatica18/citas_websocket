<?php

namespace App\Services\JobSources\Sources;

/**
 * SmartRecruiters Posting API: https://developers.smartrecruiters.com/docs/posting-api (pública, sin key).
 * El listado no trae descripción: se pide el detalle de cada aviso (jobAd.sections).
 */
class SmartRecruitersSource extends AtsSource
{
    public function key(): string { return 'smartrecruiters'; }
    public function name(): string { return 'SmartRecruiters'; }
    public function region(): string { return 'Global; filtro por país (q=, country=)'; }
    public function descriptionMode(): string { return 'detail'; }

    public function access(): array
    {
        return [
            'type' => 'API libre',
            'key' => 'No',
            'limits' => 'Sin límite publicado; 1 llamada de listado + 1 por aviso (detalle)',
            'pagination' => 'offset / limit (máx. 100 por página)',
            'docs' => 'https://developers.smartrecruiters.com/docs/posting-api',
        ];
    }

    /**
     * Slugs verificados el 2026-12-06 (sensibles a mayúsculas). Con ":países" se pide solo LatAm:
     * Bosch tiene avisos en Perú (7) y México (165); Experian en Brasil, Colombia y Chile.
     */
    public function defaultCompanies(): array
    {
        return ['BoschGroup:pe,mx,co,cl,br', 'Experian:co,cl,br', 'Sutherland:co,mx', 'Endava:ar,co', 'Wise:br', 'Stefanini1'];
    }

    protected function fetchCompany(string $company, string $query, ?string $country, int $remaining): array
    {
        $params = ['limit' => 100];
        if ($country) {
            $params['country'] = strtolower($country);
        }
        // hasta 3 páginas de 100: con los avisos ya guardados omitidos, la corrida avanza a los nuevos
        $postings = [];
        for ($offset = 0; $offset < 300; $offset += 100) {
            $res = $this->get("https://api.smartrecruiters.com/v1/companies/{$company}/postings", $params + ['offset' => $offset]);
            if (! $res || ! $res->ok()) {
                break;
            }
            $page = $res->json('content') ?? [];
            array_push($postings, ...$page);
            if (count($page) < 100 || $offset + 100 >= (int) $res->json('totalFound', 0)) {
                break;
            }
        }

        $out = [];
        foreach ($postings as $j) {
            if (count($out) >= $remaining) {
                break;
            }
            if ($this->isKnown($j['id'] ?? null) || ! $this->wanted($query, $j['name'] ?? null, $j['function']['label'] ?? null)) {
                continue;
            }

            $detail = $this->get("https://api.smartrecruiters.com/v1/companies/{$company}/postings/{$j['id']}");
            $sections = $detail?->ok() ? ($detail->json('jobAd.sections') ?? []) : [];
            $html = '';
            foreach (['companyDescription', 'jobDescription', 'qualifications', 'additionalInformation'] as $s) {
                if (! empty($sections[$s]['text'])) {
                    $html .= '<h3>' . ($sections[$s]['title'] ?? $s) . '</h3>' . $sections[$s]['text'];
                }
            }
            $loc = $j['location'] ?? [];

            $out[] = $this->offer([
                'external_id' => $j['id'] ?? null,
                'title' => $j['name'] ?? null,
                'company' => $j['company']['name'] ?? $company,
                'location' => $loc['fullLocation'] ?? trim(($loc['city'] ?? '') . ', ' . ($loc['country'] ?? ''), ', '),
                'country' => isset($loc['country']) ? strtoupper($loc['country']) : null,
                'published_at' => self::date($j['releasedDate'] ?? null),
                'url' => $detail?->json('postingUrl') ?? "https://jobs.smartrecruiters.com/{$company}/{$j['id']}",
                'modality' => ($loc['remote'] ?? false) ? 'Remote' : (($loc['hybrid'] ?? false) ? 'Hybrid' : 'On-site'),
                'experience_level' => $j['experienceLevel']['label'] ?? null,
                'description' => $html ?: null,
                'description_full' => $html !== '',
                // en SmartRecruiters "jobDescription" es la descripción del puesto (la empresa y los requisitos van aparte)
                'functions_field' => $sections['jobDescription']['text'] ?? null,
                'requirements_field' => $sections['qualifications']['text'] ?? null,
            ]);
        }

        return $out;
    }
}
