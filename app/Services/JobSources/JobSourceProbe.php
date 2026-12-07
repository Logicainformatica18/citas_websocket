<?php

namespace App\Services\JobSources;

use App\Console\Commands\Traits\JobFilterTrait;
use App\Services\JobOffers\TitleExclusionMatcher;
use App\Support\FunctionsSection;
use App\Support\HtmlText;
use App\Support\JobFunctions;
use Throwable;

/**
 * Mide una fuente sin escribir en la base: conexión, volumen, TI por título (filtro de palabras clave
 * actual, sin IA), cobertura de campos y calidad de la descripción (completa / extracto, secciones de
 * funciones y requisitos).
 */
class JobSourceProbe
{
    use JobFilterTrait;

    public const FIELDS = [
        'title' => 'Título', 'company' => 'Empresa', 'location' => 'Ubicación / país', 'published_at' => 'Fecha',
        'url' => 'URL', 'modality' => 'Modalidad', 'salary' => 'Salario', 'experience_level' => 'Seniority', 'description' => 'Descripción',
    ];

    /** Encabezados de funciones (lista amplia pedida; FunctionsSection es la heurística estricta que usa el importador). */
    private const FUNCTIONS_HEADINGS = '(?:funciones|responsabilidades|tus tareas|tareas|qué harás|que harás|actividades|responsibilities|what you.?ll do|what you will do|what you.?ll be doing|what you.?ll build|what you will build|duties|your role|the role|aufgaben|deine aufgaben|ihre aufgaben|das erwartet dich|was dich erwartet|tätigkeiten)';

    private const REQUIREMENTS_HEADINGS = '(?:requisitos|requerimientos|perfil|conocimientos|experiencia requerida|formación|lo que buscamos|qué buscamos|que buscamos|buscamos|qué necesitas|requirements?|what we require|minimum qualifications|qualifications|what you.?ll bring|what you bring|who you are|about you|what we.?re looking for|what you need|you.?ll need|must.?have|nice to have|skills|you have|profil|qualifikation\w*|anforderungen|das bringst du mit|was du mitbringst|was sie mitbringen|das bringen sie mit)';

    /** Descripción con menos caracteres de texto plano que esto se considera extracto. */
    public const FULL_MIN_CHARS = 700;

    private ?TitleExclusionMatcher $exclusions = null;

    public function __construct()
    {
        try {
            $this->exclusions = TitleExclusionMatcher::tableExists() ? TitleExclusionMatcher::active() : null;
        } catch (Throwable) {
            $this->exclusions = null;
        }
    }

    /**
     * @return array<string, mixed> métricas de la corrida
     */
    public function run(JobSource $source, string $query, ?string $country, int $limit): array
    {
        $source->reset();
        $started = microtime(true);
        $error = null;

        try {
            $offers = $source->search($query, $country, $limit);
        } catch (Throwable $e) {
            $offers = [];
            $error = mb_substr($e->getMessage(), 0, 200);
        }

        $calls = $source->calls();
        $first = $calls[0] ?? null;
        $blocked = collect($calls)->pluck('blocked')->filter()->first();
        $n = count($offers);

        $tech = $techStrict = 0;
        $filled = array_fill_keys(array_keys(self::FIELDS), 0);
        $lengths = [];
        $full = $withFunctions = $withFunctionsStrict = $withRequirements = $withBoth = 0;

        foreach ($offers as $o) {
            $title = (string) ($o['title'] ?? '');
            $isTech = $title !== '' && $this->isTechRelated($title) && ! $this->excluded($title);
            $tech += $isTech ? 1 : 0;
            $techStrict += ($isTech && TitleExclusionMatcher::hasTiWord($title)) ? 1 : 0;

            foreach (array_keys(self::FIELDS) as $f) {
                $value = $f === 'location' ? ($o['location'] ?? $o['country'] ?? null) : ($o[$f] ?? null);
                $filled[$f] += ($value !== null && $value !== '') ? 1 : 0;
            }

            $plain = self::plain($o['description'] ?? null);
            $len = $plain === null ? 0 : mb_strlen($plain);
            if ($len > 0) {
                $lengths[] = $len;
            }
            $isFull = $o['description_full'] ?? null;
            $isFull = $isFull === null ? $len >= self::FULL_MIN_CHARS : ($isFull && $len >= 200);
            $full += $isFull ? 1 : 0;

            $fn = ($o['functions_field'] ?? null) !== null || self::hasHeading($plain, self::FUNCTIONS_HEADINGS);
            $fnStrict = ($o['functions_field'] ?? null) !== null || FunctionsSection::extract($o['description'] ?? null) !== null;
            $req = ($o['requirements_field'] ?? null) !== null || self::hasHeading($plain, self::REQUIREMENTS_HEADINGS);
            $withFunctions += $fn ? 1 : 0;
            $withFunctionsStrict += $fnStrict ? 1 : 0;
            $withRequirements += $req ? 1 : 0;
            $withBoth += ($fn && $req) ? 1 : 0;
        }

        $pct = fn (int $x) => $n > 0 ? round(100 * $x / $n) : 0;

        return [
            'key' => $source->key(),
            'name' => $source->name(),
            'region' => $source->region(),
            'access' => $source->access(),
            'description_mode' => $source->descriptionMode(),
            'query' => $query,
            'country' => $country,
            'limit' => $limit,
            'connected' => $first !== null && $first['status'] >= 200 && $first['status'] < 400,
            'first_status' => $first['status'] ?? 0,
            'first_ms' => $first['ms'] ?? 0,
            'blocked' => $blocked,
            'requests' => count($calls),
            'statuses' => collect($calls)->countBy('status')->all(),
            'seconds' => round(microtime(true) - $started, 1),
            'error' => $error ?? collect($calls)->pluck('error')->filter()->first(),
            'offers' => $n,
            'tech' => $tech,
            'tech_strict' => $techStrict,
            'fields_pct' => array_map($pct, $filled),
            'desc_avg' => $lengths === [] ? 0 : (int) round(array_sum($lengths) / count($lengths)),
            'full_pct' => $pct($full),
            'functions_pct' => $pct($withFunctions),
            'functions_strict_pct' => $pct($withFunctionsStrict),
            'requirements_pct' => $pct($withRequirements),
            'both_pct' => $pct($withBoth),
            'notes' => $source->notes(),
            'samples' => array_slice($offers, 0, 10),
        ];
    }

    private function excluded(string $title): bool
    {
        return $this->exclusions !== null && ! $this->exclusions->isEmpty() && $this->exclusions->excludedBy($title) !== null;
    }

    public static function plain(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }
        $plain = HtmlText::toPlain(JobFunctions::asHtml($html));

        return $plain === null ? null : trim($plain);
    }

    /** Hay una línea corta que empieza con uno de los encabezados (con o sin ":" y numeración). */
    private static function hasHeading(?string $plain, string $headings): bool
    {
        if ($plain === null) {
            return false;
        }

        // 1) encabezado en su propia línea; 2) encabezado en línea seguido de ":" (texto sin saltos: "…Responsabilidades y funciones: Diseñar…")
        return (bool) preg_match('~^\W{0,4}(?:\d+[.)]\s*)?(?:[\w\s]{0,20}\s)?' . $headings . '\b[^\n]{0,60}$~imu', $plain)
            || (bool) preg_match('~(?:^|[.!?¡¿]\s*)' . $headings . '\b[^.:\n]{0,40}:~iu', $plain);
    }
}
