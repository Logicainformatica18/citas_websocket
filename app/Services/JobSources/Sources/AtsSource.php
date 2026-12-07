<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobOffers\TitleExclusionMatcher;
use App\Services\JobSources\JobSource;

/**
 * ATS con API pública por empresa (Lever, Ashby, SmartRecruiters, Workable): se recorre una lista de
 * empresas tecnológicas con presencia en Perú / LatAm o contratación remota.
 *
 * Las ATS no buscan por palabra: se queda con los avisos cuyo título contiene la consulta o una
 * palabra TI (TitleExclusionMatcher::hasTiWord), para no medir avisos de ventas o RR. HH.
 */
abstract class AtsSource extends JobSource
{
    /** @return array<int, string> identificadores de empresa en la ATS */
    abstract public function companies(): array;

    /** @return array<int, array<string, mixed>> ofertas normalizadas de una empresa */
    abstract protected function fetchCompany(string $company, string $query, ?string $country, int $remaining): array;

    public function search(string $query, ?string $country, int $limit): array
    {
        $out = [];
        $empty = [];

        foreach ($this->companies() as $company) {
            if (count($out) >= $limit) {
                break;
            }
            $found = $this->fetchCompany($company, $query, $country, $limit - count($out));
            if ($found === []) {
                $empty[] = $company;
            }
            array_push($out, ...$found);
        }

        if ($empty !== []) {
            $this->note('Empresas sin avisos TI que coincidan (o slug inexistente): ' . implode(', ', $empty));
        }

        return array_slice($out, 0, $limit);
    }

    protected function wanted(string $query, ?string $title, ?string ...$more): bool
    {
        return self::matchesQuery($query, $title, ...$more) || ($title !== null && TitleExclusionMatcher::hasTiWord($title));
    }
}
