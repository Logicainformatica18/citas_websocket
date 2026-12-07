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

    /** LatAm primero (Despegar tiene avisos en Perú); luego empresas globales con mucho volumen TI. */
    public function defaultCompanies(): array
    {
        return ['despegar', 'kavak', 'fintual', 'tala', 'toku', 'toptal', 'palantir', 'spotify', 'zoox'];
    }

    protected function fetchCompany(string $company, string $query, ?string $country, int $remaining): array
    {
        $params = ['mode' => 'json'];
        if ($country) { // Lever filtra por país (ISO-2) en el servidor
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
            if ($this->isKnown($j['id'] ?? null) || ! $this->wanted($query, $title, $j['categories']['team'] ?? null)) {
                continue;
            }

            // Lever separa la descripción en apertura + cuerpo + listas (Responsibilities, Requirements…) + adicional
            $lists = '';
            $functions = $requirements = null;
            foreach ($j['lists'] ?? [] as $list) {
                $heading = trim(strip_tags($list['text'] ?? ''));
                $lists .= "\n<h3>{$heading}</h3>" . ($list['content'] ?? '');
                // encabezados en inglés, español y portugués (Despegar, Kavak, Fintual publican en es/pt)
                if (preg_match('/requir|qualification|who you are|you have|you bring|looking for|what you need|you.?ll need|skills|requisitos|perfil|buscamos|necesitas|valoramos|valorizamos|diferencia|nice to have|experience/iu', $heading)) {
                    $requirements ??= $list['content'] ?? null;
                } elseif (preg_match('/responsib|what you.?ll (do|be doing|work on)|what you will do|duties|in this role|day.to.day|your impact|funciones|responsabilidades|desaf[ií]os|impacto|qu[ée] har[áa]s|tareas|atividades|o que voc[êe] vai fazer|gera impacto/iu', $heading)) {
                    $functions ??= $list['content'] ?? null;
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
                'salary_min' => $j['salaryRange']['min'] ?? null,
                'salary_max' => $j['salaryRange']['max'] ?? null,
                'currency' => $j['salaryRange']['currency'] ?? null,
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
