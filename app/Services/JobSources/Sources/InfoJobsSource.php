<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/** InfoJobs (España): https://developer.infojobs.net/ (OAuth client id / secret gratuitos). */
class InfoJobsSource extends JobSource
{
    public function key(): string { return 'infojobs'; }
    public function name(): string { return 'InfoJobs'; }
    public function region(): string { return 'España'; }
    public function descriptionMode(): string { return 'detail'; }

    public function access(): array
    {
        return [
            'type' => 'API con key',
            'key' => 'Sí: registrar una aplicación en developer.infojobs.net (client id + secret). Guardar "clientId:clientSecret" en Comandos Fuentes (/sources), fila "InfoJobs"',
            'limits' => 'Según condiciones de la aplicación registrada',
            'pagination' => 'page / maxResults (máx. 50)',
            'docs' => 'https://developer.infojobs.net/documentation/operation/offer-list-9.xhtml',
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $cred = $this->storedKey();
        if (! $cred) {
            $this->note('Sin credenciales guardadas: llamada anónima para ver la respuesta');
        }
        $headers = $cred ? ['Authorization' => 'Basic ' . base64_encode($cred)] : [];
        $res = $this->get('https://api.infojobs.net/api/9/offer', ['q' => $query, 'maxResults' => min(50, $limit)], $headers);
        if (! $res || ! $res->ok()) {
            return [];
        }
        $out = [];
        foreach ($res->json('offers') ?? [] as $j) {
            if (count($out) >= $limit) {
                break;
            }
            if ($this->isKnown($j['id'] ?? null)) {
                continue;
            }
            $detail = $this->get("https://api.infojobs.net/api/7/offer/{$j['id']}", [], $headers);
            $out[] = $this->offer([
                'external_id' => $j['id'] ?? null, 'title' => $j['title'] ?? null, 'company' => $j['author']['name'] ?? null,
                'location' => $j['city'] ?? null, 'country' => 'España', 'published_at' => self::date($j['published'] ?? null),
                'url' => $j['link'] ?? null, 'modality' => $j['teleworking']['value'] ?? null, 'salary' => $j['salaryDescription'] ?? null,
                'experience_level' => $j['experienceMin']['value'] ?? null,
                'description' => $detail?->json('description'), 'description_full' => (bool) $detail?->json('description'),
                'requirements_field' => $detail?->json('minRequirements'),
            ]);
        }

        return $out;
    }
}
