<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/**
 * Torre.ai — API REST oficial (https://api.torre.ai/docs, OpenAPI en /v1/openapi.json).
 *   POST /v1/jobs/search   body {limit 1–20, onlyRemote, torreOnly, includeClosed, cursor}: sin búsqueda por palabra
 *   GET  /v1/jobs/{id}     ficha
 * Requiere API key personal (Bearer) y los resultados se ordenan según el perfil del dueño de la key.
 * Los endpoints antiguos (search.torre.co, torre.ai/api/…) ya no se usan: el primero rechaza toda consulta
 * y el robots.txt de torre.ai prohíbe /api/.
 */
class TorreSource extends JobSource
{
    protected int $pauseMs = 800;

    public function key(): string { return 'torre'; }
    public function name(): string { return 'Torre'; }
    public function region(): string { return 'LatAm y remoto global'; }
    public function descriptionMode(): string { return 'detail'; }

    public function access(): array
    {
        return [
            'type' => 'API con key',
            'key' => 'Sí: key personal en torre.ai/developer/api-keys (la guía pide no usar keys de terceros en integraciones institucionales). Guardar en Comandos Fuentes (/sources), fila "Torre"',
            'limits' => '429 con Retry-After; máx. 20 avisos por página; sin búsqueda por palabra (resultados personalizados al perfil de la key)',
            'pagination' => 'cursor (next_cursor / has_more)',
            'docs' => 'https://api.torre.ai/docs/workflows/find-jobs',
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $key = $this->storedKey();
        $headers = $key ? ['Authorization' => "Bearer {$key}"] : [];
        if (! $key) {
            $this->note('Sin key guardada: llamada anónima a la API oficial para ver la respuesta');
        }

        $res = $this->postJson('https://api.torre.ai/v1/jobs/search', ['limit' => min(20, $limit)], $headers);
        if (! $res || ! $res->ok()) {
            return [];
        }

        $out = [];
        foreach (array_slice($res->json('results') ?? $res->json('data') ?? [], 0, $limit) as $r) {
            $id = $r['id'] ?? null;
            $d = $id ? ($this->get("https://api.torre.ai/v1/jobs/{$id}", [], $headers)?->json() ?? []) : [];
            $text = $d['description'] ?? $r['summary'] ?? null;
            $out[] = $this->offer([
                'external_id' => $id,
                'title' => $d['title'] ?? $r['title'] ?? $r['objective'] ?? null,
                'company' => $d['organization']['name'] ?? $r['organization']['name'] ?? null,
                'location' => $d['location'] ?? $r['location'] ?? null,
                'published_at' => self::date($d['createdAt'] ?? $r['createdAt'] ?? null),
                'url' => $d['url'] ?? ($id ? "https://torre.ai/post/{$id}" : null),
                'modality' => ($d['remote'] ?? $r['remote'] ?? false) ? 'Remote' : null,
                'description' => is_string($text) ? $text : null,
                'description_full' => isset($d['description']),
            ]);
        }

        return $out;
    }
}
