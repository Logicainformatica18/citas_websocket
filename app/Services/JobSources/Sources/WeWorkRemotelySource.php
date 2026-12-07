<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/** We Work Remotely: feeds RSS públicos por categoría (https://weworkremotely.com/remote-job-rss-feed). */
class WeWorkRemotelySource extends JobSource
{
    private const FEEDS = [
        'remote-programming-jobs', 'remote-back-end-programming-jobs', 'remote-front-end-programming-jobs',
        'remote-full-stack-programming-jobs', 'remote-devops-sysadmin-jobs',
    ];

    public function key(): string { return 'weworkremotely'; }
    public function name(): string { return 'We Work Remotely'; }
    public function region(): string { return 'Remoto global'; }
    public function descriptionMode(): string { return 'listing'; }

    public function access(): array
    {
        return [
            'type' => 'RSS',
            'key' => 'No',
            'limits' => 'Feed estático; actualizar 1–2 veces al día; enlazar al aviso original',
            'pagination' => 'No: cada feed trae los avisos vigentes de la categoría',
            'docs' => 'https://weworkremotely.com/remote-job-rss-feed',
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $out = [];
        foreach (self::FEEDS as $feed) {
            if (count($out) >= $limit) {
                break;
            }
            $res = $this->get("https://weworkremotely.com/categories/{$feed}.rss");
            if (! $res || ! $res->ok()) {
                continue;
            }
            $xml = @simplexml_load_string($res->body(), 'SimpleXMLElement', LIBXML_NOCDATA);
            foreach ($xml?->channel?->item ?? [] as $item) {
                if (count($out) >= $limit) {
                    break;
                }
                // título "Empresa: Puesto"
                [$company, $title] = array_pad(explode(':', (string) $item->title, 2), 2, null);
                if ($title === null) {
                    [$company, $title] = [null, $company];
                }
                $region = (string) ($item->region ?? '');
                if ($country && $region !== '' && ! self::matchesQuery($country, $region) && ! str_contains(strtolower($region), 'anywhere')) {
                    continue;
                }
                $url = (string) $item->link;
                $out[] = $this->offer([
                    'external_id' => (string) ($item->guid ?: $url),
                    'title' => $title,
                    'company' => $company,
                    'location' => $region ?: 'Remote',
                    'country' => null,
                    'published_at' => self::date((string) $item->pubDate),
                    'url' => $url,
                    'modality' => 'Remote',
                    'salary' => null,
                    'experience_level' => null,
                    'description' => (string) $item->description,
                    'description_full' => true,
                ]);
            }
        }

        return array_values(array_unique($out, SORT_REGULAR));
    }
}
