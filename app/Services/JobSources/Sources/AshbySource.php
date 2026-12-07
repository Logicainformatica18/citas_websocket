<?php

namespace App\Services\JobSources\Sources;

/** Ashby Job Posting API: https://developers.ashbyhq.com/docs/public-job-posting-api (pública, sin key). */
class AshbySource extends AtsSource
{
    public function key(): string { return 'ashby'; }
    public function name(): string { return 'Ashby'; }
    public function region(): string { return 'Global (empresas con contratación en LatAm / remota)'; }
    public function descriptionMode(): string { return 'listing'; }

    public function access(): array
    {
        return [
            'type' => 'API libre',
            'key' => 'No',
            'limits' => 'Sin límite publicado; una llamada por empresa',
            'pagination' => 'No pagina: devuelve todos los avisos publicados de la empresa',
            'docs' => 'https://developers.ashbyhq.com/docs/public-job-posting-api',
        ];
    }

    /** LatAm primero (Truelogic, Addi, Toku, Kueski, Duna, Félix); luego remotas globales. */
    public function defaultCompanies(): array
    {
        return ['truelogic', 'addi', 'toku', 'kueski', 'duna', 'felix', 'ramp', 'supabase', 'replit', 'linear', 'posthog', 'zapier'];
    }

    protected function fetchCompany(string $company, string $query, ?string $country, int $remaining): array
    {
        $res = $this->get("https://api.ashbyhq.com/posting-api/job-board/{$company}", ['includeCompensation' => 'true']);
        if (! $res || ! $res->ok()) {
            return [];
        }

        $out = [];
        foreach ($res->json('jobs') ?? [] as $j) {
            if (count($out) >= $remaining) {
                break;
            }
            if (($j['isListed'] ?? true) === false || $this->isKnown($j['id'] ?? null) || ! $this->wanted($query, $j['title'] ?? null, $j['department'] ?? null, $j['team'] ?? null)) {
                continue;
            }
            $jobCountry = $j['address']['postalAddress']['addressCountry'] ?? null;
            if (! self::countryMatches($country, $jobCountry, $j['location'] ?? null)) {
                continue;
            }

            $out[] = $this->offer([
                'external_id' => $j['id'] ?? null,
                'title' => $j['title'] ?? null,
                'company' => ucfirst($company),
                'location' => $j['location'] ?? null,
                'country' => $jobCountry,
                'published_at' => self::date($j['publishedAt'] ?? null),
                'url' => $j['jobUrl'] ?? null,
                'modality' => ($j['isRemote'] ?? false) ? 'Remote' : ($j['workplaceType'] ?? null),
                'salary' => $j['compensation']['compensationTierSummary'] ?? null,
                'description' => $j['descriptionHtml'] ?? $j['descriptionPlain'] ?? null,
                'description_full' => true,
            ]);
        }

        return $out;
    }
}
