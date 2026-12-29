<?php

namespace App\Services\Requirements;

use App\Services\Indicators\Facts\CareerRankingFacts;
use App\Services\JobRoles\RoleAssignments;
use App\Services\JobRoles\TiTitles;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Qué ofertas se extraen (05_requisitos_funciones_propuesta.md, §3.3 y decisiones del 2026-12-08):
 *
 *   - ofertas TI (TiTitles: sin no_ti ni dudosas) con rol del catálogo, sin duplicate_of_id;
 *   - con TEXTO COMPLETO: el texto que se enviaría (RequirementExtractor::inputText) tiene ≥ 1 000 caracteres.
 *     Los extractos de Adzuna/Jooble no van;
 *   - una por vacante (vacancy_key) y semestre;
 *   - tope de 200 por rol y semestre; Perú y LatAm siempre completos (no cuentan para el tope), después el resto
 *     al azar con semilla fija (reproducible).
 */
class RequirementSample
{
    public const CAP = 200;

    private const LATAM = ['méxico', 'mexico', 'brazil', 'brasil', 'br', 'chile', 'colombia', 'argentina', 'paraguay', 'venezuela',
        'ecuador', 'bolivia', 'nicaragua', 'uruguay', 'el salvador', 'latinoamérica', 'guatemala', 'panamá', 'panama', 'cuba',
        'costa rica', 'honduras', 'república dominicana', 'puerto rico'];

    /** pe | latam | resto */
    public static function scope(?string $country): string
    {
        $c = mb_strtolower(trim((string) $country));
        if (in_array($c, ['peru', 'perú', 'pe'], true)) {
            return 'pe';
        }

        return in_array($c, self::LATAM, true) ? 'latam' : 'resto';
    }

    /**
     * Candidatas con texto completo de los semestres indicados.
     *
     * @param  list<array{0: int, 1: string}>  $semesters  [[2026, 's2'], …]
     * @return list<array{id: int, role_id: int, sem: string, scope: string, source: string, country: ?string, title: string, vacancy: string, chars: int, lang: string}>
     */
    public static function candidates(array $semesters, bool $skipExtracted = true): array
    {
        $map = RoleAssignments::map();
        TiTitles::usesStaging();
        // Solo se saltan las extraídas con la versión vigente del prompt: las de versiones anteriores se vuelven a extraer.
        $done = $skipExtracted ? DB::table('job_offer_extractions')->where('prompt_version', RequirementExtractor::VERSION)
            ->pluck('job_offer_id')->flip()->all() : [];
        $meta = [];
        foreach ($semesters as [$y, $p]) {
            [$from, $to] = CareerRankingFacts::range($y, $p);
            $pdo = DB::connection()->getPdo();
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            try {
                $st = $pdo->prepare("SELECT id, title, title_key, ti_status, country, source, vacancy_key FROM job_offers
                    WHERE published_at BETWEEN ? AND ? AND ti_status NOT IN ('no_ti', 'dudosa') AND duplicate_of_id IS NULL
                      AND COALESCE(CHAR_LENGTH(description), 0) + COALESCE(CHAR_LENGTH(requirements), 0) + COALESCE(CHAR_LENGTH(functions), 0) >= ?");
                $st->execute([$from, $to, RequirementExtractor::FULL_MIN]);
                while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                    if (isset($done[(int) $r['id']])) {
                        continue;
                    }
                    $key = TiTitles::key($r['title_key'], $r['title']);
                    if (! TiTitles::isTi((int) $r['id'], $r['ti_status'], $key)) {
                        continue;
                    }
                    $m = RoleAssignments::match($map, $key, $r['title'], (int) $r['id']);
                    if ($m === null) {
                        continue;
                    }
                    $meta[(int) $r['id']] = ['id' => (int) $r['id'], 'role_id' => $m[0], 'sem' => "{$y}-{$p}", 'scope' => self::scope($r['country']),
                        'source' => (string) $r['source'], 'country' => $r['country'], 'title' => (string) $r['title'],
                        'vacancy' => $r['vacancy_key'] ?: 'id' . $r['id']];
                }
                $st->closeCursor();
            } finally {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            }
        }

        // Largo real del texto que se enviaría (sin repeticiones) e idioma aproximado
        $out = [];
        foreach (array_chunk(array_keys($meta), 500) as $chunk) {
            foreach (DB::table('job_offers')->whereIn('id', $chunk)->get(['id', 'description', 'requirements', 'functions']) as $o) {
                $text = RequirementExtractor::inputText($o->description, $o->requirements, $o->functions);
                $chars = mb_strlen($text);
                if ($chars < RequirementExtractor::FULL_MIN) {
                    continue;
                }
                $out[] = $meta[$o->id] + ['chars' => $chars, 'lang' => self::guessLang($text)];
            }
        }

        return $out;
    }

    /**
     * Aplica una vacante por semestre y el tope por rol y semestre (Perú y LatAm completos).
     *
     * @return list<array> las seleccionadas
     */
    public static function cap(array $candidates, int $cap = self::CAP, int $seed = 20261208, array $done = []): array
    {
        // $done (job_offer_id => true): ya extraídas. Cuentan para el tope y van primero (en la vacante y en el grupo), así
        // el tope no se vuelve a llenar con ofertas nuevas al importar extracciones de otro entorno o al día siguiente.
        $byGroup = [];
        foreach ($candidates as $c) {
            $g = $c['role_id'] . '|' . $c['sem'];
            $rank = ['pe' => 0, 'latam' => 1, 'resto' => 2][$c['scope']];
            $prio = isset($done[$c['id']]) ? 0 : 1;
            $v = $c['vacancy'];
            if (! isset($byGroup[$g][$v]) || [$byGroup[$g][$v]['_prio'], $byGroup[$g][$v]['_rank']] > [$prio, $rank]) {
                $byGroup[$g][$v] = $c + ['_rank' => $rank, '_prio' => $prio, '_rnd' => crc32($seed . '|' . $c['id'])];
            }
        }
        $out = [];
        foreach ($byGroup as $list) {
            usort($list, fn ($a, $b) => [$a['_rank'], $a['_prio'], $a['_rnd']] <=> [$b['_rank'], $b['_prio'], $b['_rnd']]);
            $rest = 0;
            foreach ($list as $c) {
                if ($c['_rank'] === 2 && $rest++ >= $cap) {
                    continue;
                }
                unset($c['_rank'], $c['_prio'], $c['_rnd']);
                $out[] = $c;
            }
        }

        return $out;
    }

    /** Idioma aproximado por palabras frecuentes (solo para estratificar la muestra). */
    public static function guessLang(string $t): string
    {
        static $sw = [
            'es' => ['de', 'la', 'que', 'el', 'en', 'y', 'los', 'para', 'con', 'del', 'las', 'experiencia', 'conocimientos'],
            'en' => ['the', 'and', 'to', 'of', 'you', 'with', 'for', 'our', 'experience', 'will', 'we', 'team', 'your'],
            'de' => ['und', 'der', 'die', 'das', 'mit', 'für', 'wir', 'sie', 'du', 'ein', 'eine', 'zu', 'von', 'erfahrung'],
            'pt' => ['e', 'para', 'com', 'que', 'uma', 'não', 'você', 'experiência', 'em', 'os', 'na', 'dos'],
            'fr' => ['et', 'les', 'des', 'pour', 'vous', 'une', 'nous', 'avec', 'dans', 'le', 'expérience', 'sur'],
        ];
        $w = array_count_values(preg_split('/[^\p{L}]+/u', mb_strtolower(mb_substr($t, 0, 1500)), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $best = 'otro';
        $bs = 2;
        foreach ($sw as $l => $list) {
            $s = 0;
            foreach ($list as $x) {
                $s += $w[$x] ?? 0;
            }
            if ($s > $bs) {
                $bs = $s;
                $best = $l;
            }
        }

        return $best;
    }
}
