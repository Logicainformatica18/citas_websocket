<?php

namespace App\Services\JobSources\Sources;

/** Lever Postings API: https://github.com/lever/postings-api (pública, sin key). */
class LeverSource extends AtsSource
{
    public function key(): string { return 'lever'; }
    public function name(): string { return 'Lever'; }
    public function region(): string { return 'Global (empresas con sede o equipos en LatAm)'; }
    public function descriptionMode(): string { return 'listing'; }

    public function access(): array
    {
        return [
            'type' => 'API libre',
            'key' => 'No',
            'limits' => 'Sin límite publicado; uso razonable (una llamada por empresa)',
            'pagination' => 'skip / limit; sin límite devuelve todos los avisos de la empresa',
            'docs' => 'https://github.com/lever/postings-api',
        ];
    }

    public function companies(): array
    {
        return ['kavak', 'yuno', 'palantir', 'spotify', 'plaid', 'mistral', 'zoox', 'whoop'];
    }

    protected function fetchCompany(string $company, string $query, ?string $country, int $remaining): array
    {
        $params = ['mode' => 'json'];
        if ($country) {
            $params['country'] = strtoupper($country);
        }
        $res = $this->get("https://api.lever.co/v0/postings/{$company}", $params);
        if (! $res || ! $res->ok() || ! is_array($res->json())) {
            return [];
        }

        $out = [];
        foreach ($res->json() as $j) {
            if (count($out) >= $remaining) {
                break;
            }
            $title = $j['text'] ?? null;
            if (! $this->wanted($query, $title, $j['categories']['team'] ?? null)) {
                continue;
            }

            // Lever separa la descripción en apertura + cuerpo + listas (Responsibilities, Requirements…) + adicional
            $lists = '';
            $functions = $requirements = null;
            foreach ($j['lists'] ?? [] as $list) {
                $heading = trim(strip_tags($list['text'] ?? ''));
                $lists .= "\n<h3>{$heading}</h3>" . ($list['content'] ?? '');
                if (preg_match('/responsib|what you.?ll do|duties|funciones|responsabilidades/i', $heading)) {
                    $functions = $list['content'] ?? null;
                } elseif (preg_match('/requir|qualification|who you are|you have|you bring|looking for|what you need|you.?ll need|skills|requisitos|perfil|buscamos|necesitas|experience/i', $heading)) {
                    $requirements = $list['content'] ?? null;
                }
            }
            $html = ($j['description'] ?? '') . $lists . ($j['additional'] ?? '');

            $out[] = $this->offer([
                'external_id' => $j['id'] ?? null,
                'title' => $title,
                'company' => ucfirst($company),
                'location' => $j['categories']['location'] ?? null,
                'country' => $j['country'] ?? null,
                'published_at' => self::fromTimestamp($j['createdAt'] ?? null, true),
                'url' => $j['hostedUrl'] ?? null,
                'modality' => $j['workplaceType'] ?? null,
                'salary' => isset($j['salaryRange']) ? self::salary($j['salaryRange']['min'] ?? null, $j['salaryRange']['max'] ?? null, $j['salaryRange']['currency'] ?? null, $j['salaryRange']['interval'] ?? null) : null,
                'experience_level' => null,
                'description' => $html,
                'description_full' => true,
                'functions_field' => $functions,
                'requirements_field' => $requirements,
            ]);
        }

        return $out;
    }
}
