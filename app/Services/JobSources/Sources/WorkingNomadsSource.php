<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/** Working Nomads: feed JSON público (https://www.workingnomads.com/api/exposed_jobs/). */
class WorkingNomadsSource extends JobSource
{
    public function key(): string { return 'workingnomads'; }
    public function name(): string { return 'Working Nomads'; }
    public function region(): string { return 'Remoto global (incluye LATAM)'; }
    public function descriptionMode(): string { return 'listing'; }

    public function access(): array
    {
        return [
            'type' => 'API libre',
            'key' => 'No',
            'limits' => 'Feed único (~1 MB); una llamada por corrida basta',
            'pagination' => 'No: devuelve los avisos vigentes',
            'docs' => 'https://www.workingnomads.com/api/exposed_jobs/ (sin documentación formal)',
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $res = $this->get('https://www.workingnomads.com/api/exposed_jobs/', [], [], 40);
        if (! $res || ! $res->ok() || ! is_array($res->json())) {
            return [];
        }

        $out = [];
        foreach ($res->json() as $j) {
            if (count($out) >= $limit) {
                break;
            }
            $isDev = in_array($j['category_name'] ?? '', ['Development', 'Systems Administration', 'Data'], true);
            if (! $isDev && ! self::matchesQuery($query, $j['title'] ?? null, $j['tags'] ?? null)) {
                continue;
            }
            if ($this->isKnown($j['url'] ?? null) || ($country && ! empty($j['location']) && ! self::matchesQuery($country, $j['location']))) {
                continue;
            }
            $out[] = $this->offer([
                'external_id' => $j['url'] ?? null,
                'title' => $j['title'] ?? null,
                'company' => $j['company_name'] ?? null,
                'location' => $j['location'] ?? 'Remote',
                'published_at' => self::date($j['pub_date'] ?? null),
                'url' => $j['url'] ?? null,
                'modality' => 'Remote',
                'description' => $j['description'] ?? null,
                'description_full' => true,
            ]);
        }

        return $out;
    }
}
