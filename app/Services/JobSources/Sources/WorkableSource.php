<?php

namespace App\Services\JobSources\Sources;

/**
 * Workable: widget público de cada cuenta (apply.workable.com/api/v1/widget/accounts/{cuenta}?details=true).
 * Es el mismo JSON que alimenta el widget de empleos que las empresas incrustan en su web.
 */
class WorkableSource extends AtsSource
{
    public function key(): string { return 'workable'; }
    public function name(): string { return 'Workable'; }
    public function region(): string { return 'Global (consultoras con equipos en LatAm)'; }
    public function descriptionMode(): string { return 'detail'; }

    public function access(): array
    {
        return [
            'type' => 'API libre',
            'key' => 'No (widget público por cuenta)',
            'limits' => 'Sin límite publicado; 1 llamada por cuenta + 1 por aviso (detalle v2 con requisitos y beneficios)',
            'pagination' => 'No pagina: todos los avisos de la cuenta',
            'docs' => 'https://help.workable.com/hc/en-us/articles/115012771647 (widget de empleos)',
        ];
    }

    /**
     * Cuentas que respondieron con avisos en la fase 1. Workable limita (429) a quien consulta cuentas
     * inexistentes: agregar solo slugs comprobados (el de apply.workable.com/{cuenta}).
     */
    public function defaultCompanies(): array
    {
        return ['azumo', 'jobsity', 'toptal', 'huggingface'];
    }

    protected function fetchCompany(string $company, string $query, ?string $country, int $remaining): array
    {
        $res = $this->get("https://apply.workable.com/api/v1/widget/accounts/{$company}", ['details' => 'true']);
        if (! $res || ! $res->ok()) {
            return [];
        }

        $out = [];
        $seen = [];
        foreach ($res->json('jobs') ?? [] as $j) {
            if (count($out) >= $remaining) {
                break;
            }
            // el widget repite el aviso una vez por ubicación (mismo shortcode)
            if (isset($seen[$j['shortcode'] ?? '']) || ! $this->wanted($query, $j['title'] ?? null, $j['function'] ?? null, $j['department'] ?? null)) {
                continue;
            }
            $seen[$j['shortcode'] ?? ''] = true;
            $loc = $j['locations'][0] ?? [];
            if (! self::countryMatches($country, $loc['countryCode'] ?? null, $j['country'] ?? null) || $this->isKnown($j['shortcode'] ?? null)) {
                continue;
            }

            // El widget trae solo el cuerpo; el detalle v2 separa descripción, requisitos y beneficios
            $detail = isset($j['shortcode']) ? $this->get("https://apply.workable.com/api/v2/accounts/{$company}/jobs/{$j['shortcode']}") : null;
            $d = $detail?->ok() ? $detail->json() : [];
            $html = ($d['description'] ?? $j['description'] ?? '')
                . (! empty($d['requirements']) ? '<h3>Requirements</h3>' . $d['requirements'] : '')
                . (! empty($d['benefits']) ? '<h3>Benefits</h3>' . $d['benefits'] : '');

            $out[] = $this->offer([
                'external_id' => $j['shortcode'] ?? null,
                'title' => $j['title'] ?? null,
                'company' => $res->json('name') ?? $company,
                'location' => trim(($j['city'] ?? '') . ', ' . ($j['country'] ?? ''), ', '),
                'country' => $loc['countryCode'] ?? $j['country'] ?? null,
                'published_at' => self::date($j['published_on'] ?? null),
                'url' => $j['url'] ?? null,
                'modality' => $d['workplace'] ?? (filter_var($j['telecommuting'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 'Remote' : null),
                'experience_level' => $j['experience'] ?? null,
                'description' => $html ?: null,
                'description_full' => $html !== '',
                'requirements_field' => $d['requirements'] ?? null,
            ]);
        }

        return $out;
    }
}
