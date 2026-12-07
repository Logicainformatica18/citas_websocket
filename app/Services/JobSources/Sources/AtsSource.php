<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobOffers\TitleExclusionMatcher;
use App\Services\JobSources\JobSource;

/**
 * ATS con API pública por empresa (Lever, Ashby, SmartRecruiters, Workable): se recorre una lista de
 * empresas tecnológicas con presencia en Perú / LatAm o contratación remota.
 *
 * La lista se edita en administración (Comandos Fuentes → fila de la fuente → Empresas); cada línea es
 * "slug" o "slug:pe,mx,co" (solo avisos de esos países). Sin configuración se usa defaultCompanies().
 *
 * Las ATS no buscan por palabra: se queda con los avisos cuyo título contiene la consulta o una
 * palabra TI (TitleExclusionMatcher::hasTiWord), para no medir avisos de ventas o RR. HH.
 */
abstract class AtsSource extends JobSource
{
    /** @return array<int, string> lista inicial (slug o slug:países) */
    abstract public function defaultCompanies(): array;

    /** @return array<int, array<string, mixed>> ofertas normalizadas de una empresa */
    abstract protected function fetchCompany(string $company, string $query, ?string $country, int $remaining): array;

    /** @return array<int, string> líneas configuradas (o la lista inicial) */
    public function companies(): array
    {
        $configured = $this->config('companies');
        if (is_string($configured)) {
            $configured = preg_split('/[\r\n;]+/', $configured); // una empresa por línea; la coma separa países
        }
        $list = is_array($configured) ? $configured : $this->defaultCompanies();

        return array_values(array_filter(array_map(fn ($c) => trim((string) $c), $list), fn ($c) => $c !== '' && ! str_starts_with($c, '#')));
    }

    /**
     * "BoschGroup:pe,mx" → ['BoschGroup', ['pe', 'mx']]; "kavak" → ['kavak', [null]].
     *
     * @return array{0: string, 1: array<int, ?string>}
     */
    public static function parseEntry(string $entry): array
    {
        [$slug, $countries] = array_pad(explode(':', $entry, 2), 2, '');
        $codes = array_values(array_filter(array_map(fn ($c) => strtolower(trim($c)), explode(',', $countries)), fn ($c) => preg_match('/^[a-z]{2}$/', $c)));

        return [trim($slug), $codes ?: [null]];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $out = [];
        $empty = [];

        foreach ($this->companies() as $entry) {
            if (count($out) >= $limit) {
                break;
            }
            [$company, $countries] = self::parseEntry($entry);
            if ($company === '') {
                continue;
            }
            $before = count($out);
            foreach ($country ? [strtolower($country)] : $countries as $cc) {
                if (count($out) >= $limit) {
                    break;
                }
                array_push($out, ...$this->fetchCompany($company, $query, $cc, $limit - count($out)));
                if ($this->lastBlocked() === '429 límite de uso') {
                    $this->note("La API respondió 429 (límite de uso) en {$company}: se detiene la corrida");
                    break 2;
                }
            }
            if (count($out) === $before) {
                $empty[] = $company;
            }
        }

        if ($empty !== []) {
            $this->note('Empresas sin avisos TI nuevos (o slug inexistente): ' . implode(', ', $empty));
        }

        return array_slice($out, 0, $limit);
    }

    protected function wanted(string $query, ?string $title, ?string ...$more): bool
    {
        return self::matchesQuery($query, $title, ...$more) || ($title !== null && TitleExclusionMatcher::hasTiWord($title));
    }

    /** País del aviso (código o nombre) contra el filtro ISO-2 de la línea. */
    protected static function countryMatches(?string $filter, ?string ...$values): bool
    {
        if ($filter === null) {
            return true;
        }
        $names = ['pe' => 'peru|perú|lima', 'mx' => 'mexico|méxico|cdmx', 'co' => 'colombia|bogot|medell', 'cl' => 'chile|santiago',
            'ar' => 'argentin|buenos aires', 'br' => 'brazil|brasil|são paulo|sao paulo', 'uy' => 'uruguay|montevideo', 'ec' => 'ecuador|quito',
            'bo' => 'bolivia', 'cr' => 'costa rica', 'py' => 'paraguay', 'es' => 'spain|españa|madrid|barcelona', 'us' => 'united states|usa'];
        foreach ($values as $v) {
            $v = mb_strtolower(trim((string) $v));
            if ($v === '') {
                continue;
            }
            if ($v === $filter || (isset($names[$filter]) && preg_match('/' . $names[$filter] . '/u', $v))) {
                return true;
            }
        }

        return false;
    }
}
