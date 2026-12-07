<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/** Findwork.dev: https://findwork.dev/developers/ (token gratuito al registrarse). */
class FindworkSource extends JobSource
{
    public function key(): string { return 'findwork'; }
    public function name(): string { return 'Findwork'; }
    public function region(): string { return 'Global / remoto (tecnología)'; }
    public function descriptionMode(): string { return 'listing'; }

    public function access(): array
    {
        return [
            'type' => 'API con key',
            'key' => 'Sí: token gratuito (cuenta en findwork.dev → API). Guardar en Comandos Fuentes (/sources), fila "Findwork", campo API key',
            'limits' => 'Según el plan del token (uso no comercial gratuito)',
            'pagination' => 'page (next / previous)',
            'docs' => 'https://findwork.dev/developers/',
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $token = $this->storedKey();
        if (! $token) {
            $this->note('Sin token guardado: llamada anónima para ver la respuesta');
        }
        $params = ['search' => $query, 'sort_by' => 'relevance'] + ($country ? ['location' => $country] : []);
        $res = $this->get('https://findwork.dev/api/jobs/', $params, $token ? ['Authorization' => "Token {$token}"] : []);
        if (! $res || ! $res->ok()) {
            return [];
        }
        $out = [];
        foreach ($res->json('results') ?? [] as $j) {
            if (count($out) >= $limit) {
                break;
            }
            if ($this->isKnown($j['id'] ?? null)) {
                continue;
            }
            $out[] = $this->offer([
                'external_id' => $j['id'] ?? null, 'title' => $j['role'] ?? null, 'company' => $j['company_name'] ?? null,
                'location' => $j['location'] ?? null, 'published_at' => self::date($j['date_posted'] ?? null), 'url' => $j['url'] ?? null,
                'modality' => ($j['remote'] ?? false) ? 'Remote' : null, 'experience_level' => null,
                'description' => $j['text'] ?? null, 'description_full' => null,
            ]);
        }

        return $out;
    }
}
