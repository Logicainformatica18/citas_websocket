<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/**
 * Bundesagentur für Arbeit — Jobsuche API (https://jobsuche.api.bund.dev/).
 * Clave pública documentada: X-API-Key: jobboerse-jobsuche.
 */
class ArbeitsagenturSource extends JobSource
{
    public function key(): string { return 'arbeitsagentur'; }
    public function name(): string { return 'Bundesagentur für Arbeit'; }
    public function region(): string { return 'Alemania'; }
    public function descriptionMode(): string { return 'detail'; }

    public function access(): array
    {
        return [
            'type' => 'API libre',
            'key' => 'Clave pública fija documentada (X-API-Key: jobboerse-jobsuche)',
            'limits' => 'Sin límite ni términos publicados; 1 listado + 1 ficha por aviso',
            'pagination' => 'page / size (máx. 100)',
            'docs' => 'https://github.com/bundesAPI/jobsuche-api (no oficial)',
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $headers = ['X-API-Key' => 'jobboerse-jobsuche'];
        // v4 /jobs responde 403 desde 2026; el listado vigente es v6 (misma clave pública)
        $res = $this->get('https://rest.arbeitsagentur.de/jobboerse/jobsuche-service/pc/v6/jobs', ['was' => $query, 'size' => min(100, $limit), 'page' => 1], $headers);
        if (! $res || ! $res->ok()) {
            $this->note('La API respondió ' . ($res?->status() ?? 'sin respuesta') . ' con la clave pública documentada');

            return [];
        }
        $out = [];
        $noText = 0;
        foreach (array_slice($res->json('ergebnisliste') ?? [], 0, $limit) as $j) {
            $ref = $j['referenznummer'] ?? null;
            // ficha: /pc/v4/jobdetails/{base64(referenznummer)} → stellenangebotsBeschreibung (texto completo).
            // Los avisos replicados de otras bolsas (externeURL) no tienen ficha (404) y se quedan sin texto.
            $detail = $ref ? $this->get('https://rest.arbeitsagentur.de/jobboerse/jobsuche-service/pc/v4/jobdetails/' . base64_encode($ref), [], $headers) : null;
            $d = $detail?->ok() ? $detail->json() : [];
            $text = $d['stellenangebotsBeschreibung'] ?? null;
            $noText += $text ? 0 : 1;
            $addr = $j['stellenlokationen'][0]['adresse'] ?? [];
            $out[] = $this->offer([
                'external_id' => $ref, 'title' => $j['stellenangebotsTitel'] ?? $j['hauptberuf'] ?? null, 'company' => $j['firma'] ?? null,
                'location' => $addr['ort'] ?? null, 'country' => ucfirst(strtolower($addr['land'] ?? 'Deutschland')),
                'published_at' => self::date($j['datumErsteVeroeffentlichung'] ?? null),
                'url' => $j['externeURL'] ?? ($ref ? "https://www.arbeitsagentur.de/jobsuche/jobdetail/{$ref}" : null),
                'modality' => ($j['homeofficemoeglich'] ?? false) ? 'Hybrid / Home office' : null,
                'description' => $text ? nl2br(htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8')) : null,
                'description_full' => (bool) $text,
            ]);
        }
        if ($noText > 0) {
            $this->note("{$noText} avisos sin ficha propia (replicados de otra bolsa vía externeURL): sin descripción");
        }
        $this->note('Interfaz documentada por la comunidad (bundesAPI); la BA no publica una API oficial. Algunos avisos solo enlazan a otra bolsa (externeUrl) y no traen texto');

        return $out;
    }
}
