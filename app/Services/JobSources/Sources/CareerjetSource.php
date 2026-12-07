<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/** Careerjet: API de afiliados (https://www.careerjet.com/partners/api/). */
class CareerjetSource extends JobSource
{
    private const LOCALES = ['pe' => 'es_PE', 'mx' => 'es_MX', 'co' => 'es_CO', 'cl' => 'es_CL', 'ar' => 'es_AR', 'es' => 'es_ES', 'us' => 'en_US'];

    public function key(): string { return 'careerjet'; }
    public function name(): string { return 'Careerjet'; }
    public function region(): string { return 'Global (incluye Perú, es_PE)'; }
    public function descriptionMode(): string { return 'excerpt'; }

    public function access(): array
    {
        return [
            'type' => 'API con key',
            'key' => 'Sí: alta como afiliado en careerjet.com/partners (affid) y dominio de origen declarado. Guardar el affid en Comandos Fuentes (/sources), fila "Careerjet"',
            'limits' => 'Según acuerdo de afiliado; exige user_ip, user_agent y Referer del sitio que muestra los avisos',
            'pagination' => 'page / pagesize (máx. 99)',
            'docs' => 'https://www.careerjet.com/partners/api/',
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $affid = $this->storedKey();
        if (! $affid) {
            $this->note('Sin affid de afiliado: llamada anónima para ver la respuesta');
        }
        $params = ['locale_code' => self::LOCALES[strtolower($country ?? 'pe')] ?? 'es_PE', 'keywords' => $query, 'pagesize' => min(99, $limit),
            'user_ip' => '127.0.0.1', 'user_agent' => self::USER_AGENT] + ($affid ? ['affid' => $affid] : []);
        $res = $this->get('http://public.api.careerjet.net/search', $params);
        if (! $res || ! $res->ok()) {
            $this->note('Respuesta: ' . mb_substr((string) $res?->body(), 0, 160));

            return [];
        }
        $out = [];
        foreach (array_slice($res->json('jobs') ?? [], 0, $limit) as $j) {
            $out[] = $this->offer([
                'external_id' => $j['url'] ?? null, 'title' => $j['title'] ?? null, 'company' => $j['company'] ?? null,
                'location' => $j['locations'] ?? null, 'published_at' => self::date($j['date'] ?? null), 'url' => $j['url'] ?? null,
                'salary' => $j['salary'] ?? null, 'description' => $j['description'] ?? null, 'description_full' => false,
            ]);
        }

        return $out;
    }
}
