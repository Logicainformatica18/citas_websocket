<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/**
 * Hacker News "Ask HN: Who is hiring?" (hilo mensual del usuario whoishiring) vía la API de Algolia.
 * Cada comentario de primer nivel es un aviso en texto libre; la convención es una primera línea
 * "Empresa | Puesto | Ubicación | REMOTE/ONSITE | salario".
 */
class HackerNewsSource extends JobSource
{
    public function key(): string { return 'hackernews'; }
    public function name(): string { return 'HN Who is hiring'; }
    public function region(): string { return 'Global (EE. UU. y Europa sobre todo; muchos remotos)'; }
    public function descriptionMode(): string { return 'listing'; }

    public function access(): array
    {
        return [
            'type' => 'API libre',
            'key' => 'No',
            'limits' => 'Algolia HN: ~10 000 peticiones/hora por IP; 1 hilo al mes (~400–600 avisos)',
            'pagination' => 'Un hilo por mes; /items/{id} trae todos los comentarios',
            'docs' => 'https://hn.algolia.com/api',
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $res = $this->get('https://hn.algolia.com/api/v1/search_by_date', ['tags' => 'story,author_whoishiring', 'hitsPerPage' => 10]);
        $story = collect($res?->json('hits') ?? [])->first(fn ($h) => str_contains(strtolower($h['title'] ?? ''), 'who is hiring'));
        if (! $story) {
            $this->note('No se encontró el hilo mensual "Who is hiring?"');

            return [];
        }
        $this->note("Hilo: {$story['title']} (id {$story['objectID']})");

        $thread = $this->get("https://hn.algolia.com/api/v1/items/{$story['objectID']}", [], [], 40);
        $out = [];
        foreach ($thread?->json('children') ?? [] as $c) {
            if (count($out) >= $limit) {
                break;
            }
            $text = $c['text'] ?? null;
            if (! $text) {
                continue;
            }
            $first = trim(strip_tags(html_entity_decode(preg_split('~<p>~i', $text)[0], ENT_QUOTES | ENT_HTML5)));
            $parts = array_map('trim', explode('|', $first));
            if (count($parts) < 2) {
                continue; // no sigue la convención: no se puede separar empresa / puesto
            }
            if (! self::matchesQuery($query, $first) && ! preg_match('/engineer|developer|data|devops|sre|software|backend|frontend|full.?stack/i', $first)) {
                continue;
            }
            $location = collect($parts)->first(fn ($p) => preg_match('/remote|onsite|hybrid|,|\b[A-Z]{2}\b/i', $p) && $p !== $parts[0]);
            $salary = collect($parts)->first(fn ($p) => preg_match('/[$€£]\s?\d|\d+k/i', $p));
            if ($country && $location && ! self::matchesQuery($country, $location)) {
                continue;
            }
            $out[] = $this->offer([
                'external_id' => $c['id'] ?? null,
                'title' => $parts[1],
                'company' => $parts[0],
                'location' => $location,
                'published_at' => self::date($c['created_at'] ?? null),
                'url' => isset($c['id']) ? "https://news.ycombinator.com/item?id={$c['id']}" : null,
                'modality' => preg_match('/remote/i', $first) ? 'Remote' : (preg_match('/hybrid/i', $first) ? 'Hybrid' : (preg_match('/onsite|on-site/i', $first) ? 'On-site' : null)),
                'salary' => $salary,
                'description' => $text,
                'description_full' => true,
            ]);
        }

        return $out;
    }
}
