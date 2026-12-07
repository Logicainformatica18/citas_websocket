<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/** The Muse public API (https://www.themuse.com/developers/api/v2). */
class TheMuseSource extends JobSource
{
    public function key(): string { return 'themuse'; }
    public function name(): string { return 'The Muse'; }
    public function region(): string { return 'EE. UU. principalmente; algunos remotos / flexibles'; }
    public function descriptionMode(): string { return 'listing'; }

    public function access(): array
    {
        return [
            'type' => 'API libre',
            'key' => 'Opcional (sube el límite de 500 a 3 600 peticiones/hora)',
            'limits' => '500 peticiones/hora sin key',
            'pagination' => 'page (20 avisos por página)',
            'docs' => 'https://www.themuse.com/developers/api/v2',
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $params = ['page' => 1, 'category' => 'Software Engineering', 'descending' => 'true'];
        if ($key = $this->storedKey()) {
            $params['api_key'] = $key;
        }
        $res = $this->get('https://www.themuse.com/api/public/jobs', $params);
        if (! $res || ! $res->ok()) {
            if ($res?->status() === 404) {
                $this->note('404 en /api/public/jobs: la API pública parece retirada o movida');
            }

            return [];
        }
        $out = [];
        foreach (array_slice($res->json('results') ?? [], 0, $limit) as $j) {
            $out[] = $this->offer([
                'external_id' => $j['id'] ?? null, 'title' => $j['name'] ?? null, 'company' => $j['company']['name'] ?? null,
                'location' => collect($j['locations'] ?? [])->pluck('name')->implode(' / '), 'published_at' => self::date($j['publication_date'] ?? null),
                'url' => $j['refs']['landing_page'] ?? null, 'experience_level' => collect($j['levels'] ?? [])->pluck('name')->implode(', '),
                'description' => $j['contents'] ?? null, 'description_full' => true,
            ]);
        }

        return $out;
    }
}
