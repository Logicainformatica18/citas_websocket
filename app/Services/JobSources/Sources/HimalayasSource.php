<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/** Himalayas: https://himalayas.app/api (feed JSON público de empleos remotos; pide atribución y enlace). */
class HimalayasSource extends JobSource
{
    public function key(): string { return 'himalayas'; }
    public function name(): string { return 'Himalayas'; }
    public function region(): string { return 'Remoto global (restricciones por país en cada aviso)'; }
    public function descriptionMode(): string { return 'listing'; }

    public function access(): array
    {
        return [
            'type' => 'API libre',
            'key' => 'No',
            'limits' => 'Máx. 20 avisos por llamada; uso razonable; atribución con enlace al aviso',
            'pagination' => 'cursor (nextCursor) — offset obsoleto',
            'docs' => 'https://himalayas.app/api',
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $out = [];
        $cursor = null;
        $pages = 0;

        // El feed no busca por palabra: se recorre por páginas y se filtra por título / categorías
        while (count($out) < $limit && $pages < 8) {
            $params = ['limit' => 20] + ($cursor ? ['cursor' => $cursor] : []);
            $res = $this->get('https://himalayas.app/jobs/api', $params);
            $pages++;
            if (! $res || ! $res->ok()) {
                break;
            }
            foreach ($res->json('jobs') ?? [] as $j) {
                if (count($out) >= $limit) {
                    break;
                }
                $cats = implode(' ', array_merge($j['categories'] ?? [], $j['parentCategories'] ?? []));
                if (! self::matchesQuery($query, $j['title'] ?? null, $cats) && ! str_contains(strtolower($cats), 'engineer')) {
                    continue;
                }
                $restrict = $j['locationRestrictions'] ?? [];
                if ($country && $restrict !== [] && ! self::matchesQuery($country, implode(' ', $restrict))) {
                    continue;
                }
                $out[] = $this->offer([
                    'external_id' => $j['guid'] ?? null,
                    'title' => $j['title'] ?? null,
                    'company' => $j['companyName'] ?? null,
                    'location' => $restrict === [] ? 'Remote (worldwide)' : 'Remote: ' . implode(', ', $restrict),
                    'country' => $restrict[0] ?? null,
                    'published_at' => self::fromTimestamp($j['pubDate'] ?? null),
                    'url' => $j['guid'] ?? $j['applicationLink'] ?? null,
                    'modality' => 'Remote',
                    'salary' => self::salary($j['minSalary'] ?? null, $j['maxSalary'] ?? null, $j['currency'] ?? null, $j['salaryPeriod'] ?? null),
                    'experience_level' => $j['seniority'] ?? null,
                    'description' => $j['description'] ?? null,
                    'description_full' => true,
                ]);
            }
            $cursor = $res->json('nextCursor');
            if (! $cursor) {
                break;
            }
        }

        return $out;
    }
}
