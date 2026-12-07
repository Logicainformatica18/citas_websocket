<?php

namespace App\Services\JobSources\Sources;

/**
 * Personio: feed XML público de cada cuenta (https://{cuenta}.jobs.personio.de/xml?language=en),
 * documentado para integrar la página de empleos. Trae la descripción por secciones (rol,
 * responsabilidades, requisitos), seniority y años de experiencia. Requiere conocer el slug de la cuenta.
 */
class PersonioSource extends AtsSource
{
    public function key(): string { return 'personio'; }
    public function name(): string { return 'Personio'; }
    public function region(): string { return 'Europa (empresas con equipos remotos)'; }
    public function descriptionMode(): string { return 'listing'; }

    public function access(): array
    {
        return [
            'type' => 'API libre (feed XML)',
            'key' => 'No (feed público por cuenta)',
            'limits' => 'Sin límite publicado; 1 llamada por cuenta. Pocas cuentas tienen el feed abierto (de 12 slugs probados, 2 responden)',
            'pagination' => 'No pagina: todos los avisos de la cuenta',
            'docs' => 'https://developer.personio.de/docs/retrieving-open-job-positions',
        ];
    }

    public function defaultCompanies(): array
    {
        return ['personio', 'pleo'];
    }

    protected function fetchCompany(string $company, string $query, ?string $country, int $remaining): array
    {
        $res = $this->get("https://{$company}.jobs.personio.de/xml", ['language' => 'en']);
        if (! $res || ! $res->ok()) {
            return [];
        }
        $xml = @simplexml_load_string($res->body(), 'SimpleXMLElement', LIBXML_NOCDATA);
        if (! $xml) {
            return [];
        }

        $out = [];
        foreach ($xml->position as $p) {
            if (count($out) >= $remaining) {
                break;
            }
            $title = trim((string) $p->name);
            if (preg_match('/\btest\b/i', $title) || ! $this->wanted($query, $title, (string) $p->department)) {
                continue;
            }
            $html = '';
            $functions = $requirements = null;
            foreach ($p->jobDescriptions->jobDescription ?? [] as $d) {
                $heading = trim((string) $d->name);
                $value = trim((string) $d->value);
                $html .= "<h3>{$heading}</h3>{$value}";
                if (preg_match('/responsib|what you.?ll do|tasks|aufgaben/i', $heading)) {
                    $functions = $value;
                } elseif (preg_match('/requir|qualification|profile|you need|you bring|profil/i', $heading)) {
                    $requirements = $value;
                }
            }
            $out[] = $this->offer([
                'external_id' => (string) $p->id,
                'title' => $title,
                'company' => (string) $p->subcompany ?: ucfirst($company),
                'location' => (string) $p->office ?: null,
                'published_at' => self::date((string) $p->createdAt),
                'url' => (string) $p->applyUrl ?: "https://{$company}.jobs.personio.de/job/{$p->id}",
                'experience_level' => trim((string) $p->seniority . ' ' . ((string) $p->yearsOfExperience ? "({$p->yearsOfExperience} años)" : '')) ?: null,
                'description' => $html ?: null,
                'description_full' => $html !== '',
                'functions_field' => $functions,
                'requirements_field' => $requirements,
            ]);
        }

        return $out;
    }
}
