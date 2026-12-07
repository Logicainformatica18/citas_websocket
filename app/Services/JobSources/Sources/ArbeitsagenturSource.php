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
    public function name(): string { return 'Bundesagentur'; } // job_offers.source (Bundesagentur für Arbeit)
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

    /**
     * Una consulta de la API (was=…). La importación recorre las consultas configuradas (config "queries")
     * hasta el límite de la corrida (config "limit", 50 por defecto).
     */
    public function search(string $query, ?string $country, int $limit): array
    {
        $headers = ['X-API-Key' => 'jobboerse-jobsuche'];
        $out = [];
        $noText = 0;

        // listado v6 (v4 /jobs responde 403 desde 2026); hasta 3 páginas para saltar lo ya guardado
        for ($page = 1; $page <= 3 && count($out) < $limit; $page++) {
            $res = $this->get('https://rest.arbeitsagentur.de/jobboerse/jobsuche-service/pc/v6/jobs', ['was' => $query, 'size' => 50, 'page' => $page], $headers);
            if (! $res || ! $res->ok()) {
                if ($page === 1) {
                    $this->note('La API respondió ' . ($res?->status() ?? 'sin respuesta') . ' con la clave pública documentada');
                }
                break;
            }
            $list = $res->json('ergebnisliste') ?? [];
            foreach ($list as $j) {
                if (count($out) >= $limit) {
                    break;
                }
                $ref = $j['referenznummer'] ?? null;
                if ($this->isKnown($ref)) {
                    continue;
                }
                // ficha: /pc/v4/jobdetails/{base64(referenznummer)} → stellenangebotsBeschreibung (texto completo).
                // Los avisos replicados de otras bolsas (externeURL) a veces no tienen ficha (404) y quedan sin texto.
                $detail = $ref ? $this->get('https://rest.arbeitsagentur.de/jobboerse/jobsuche-service/pc/v4/jobdetails/' . base64_encode($ref), [], $headers) : null;
                $d = $detail?->ok() ? $detail->json() : [];
                $text = $d['stellenangebotsBeschreibung'] ?? null;
                $noText += $text ? 0 : 1;
                $addr = $j['stellenlokationen'][0]['adresse'] ?? [];
                $out[] = $this->offer([
                    'external_id' => $ref, 'title' => $j['stellenangebotsTitel'] ?? $j['hauptberuf'] ?? null, 'company' => $j['firma'] ?? null,
                    'location' => $addr['ort'] ?? null, 'country' => 'DE',
                    'published_at' => self::date($j['datumErsteVeroeffentlichung'] ?? null),
                    'url' => $j['externeURL'] ?? ($ref ? "https://www.arbeitsagentur.de/jobsuche/jobdetail/{$ref}" : null),
                    'modality' => ($j['homeofficemoeglich'] ?? false) ? 'Hybrid / Home office' : null,
                    'description' => $text ? nl2br(htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8')) : null,
                    'description_full' => (bool) $text,
                ]);
            }
            if (count($list) < 50) {
                break;
            }
        }
        if ($noText > 0) {
            $this->note("{$noText} avisos sin ficha propia (replicados de otra bolsa vía externeURL): sin descripción");
        }

        return $out;
    }
}
