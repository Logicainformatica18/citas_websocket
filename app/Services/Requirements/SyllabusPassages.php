<?php

namespace App\Services\Requirements;

use App\Services\AiClassification\Cost;
use App\Services\AiClassification\OpenAiClient;
use App\Services\JobRoles\IsilCourses;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sílabos de ISIL en fragmentos, para buscar dónde se enseña un requisito o una función (RequirementCoverage).
 *
 * Zonas: "proposito" (nombre del curso, sumilla, competencia y logros: lo central) y "temario" (sesiones). Los datos
 * generales, la metodología, la evaluación y las referencias no entran: un libro citado no prueba que algo se enseñe.
 * Búsqueda mixta: por palabra (nombre, variantes y sinónimos) y por significado (embeddings, guardados en
 * storage/app/requirements y recalculados solo si cambian los sílabos).
 */
final class SyllabusPassages
{
    public const EMBED_MODEL = 'text-embedding-3-small';

    private const DIMENSIONS = 256;

    private const MAX_CHARS = 420;

    private const CACHE = 'requirements/cobertura_vectores.json';

    /** Nombres distintos de lo mismo. Cada grupo se busca completo. */
    private const SYNONYMS = [
        ['git', 'github', 'gitlab', 'bitbucket', 'control de versiones', 'control de versión', 'versionamiento', 'version control'],
        ['gcp', 'google cloud', 'google cloud platform'],
        ['aws', 'amazon web services', 'amazon web service'],
        ['azure', 'microsoft azure'],
        ['ci/cd', 'cicd', 'integración continua', 'entrega continua', 'despliegue continuo', 'continuous integration'],
        ['machine learning', 'aprendizaje automático', 'aprendizaje de máquina', 'aprendizaje supervisado'],
        ['deep learning', 'aprendizaje profundo', 'redes neuronales'],
        ['inteligencia artificial', 'artificial intelligence'],
        ['llm', 'llms', 'modelos de lenguaje', 'large language models', 'ia generativa', 'inteligencia artificial generativa'],
        ['prompt engineering', 'ingeniería de prompts', 'diseño de prompts'],
        ['rest api', 'api rest', 'apis rest', 'rest apis', 'servicios rest', 'restful'],
        ['microservicios', 'microservices'],
        ['contenedores', 'containers', 'docker'],
        ['infraestructura como código', 'infrastructure as code', 'iac'],
        ['etl', 'extracción, transformación y carga', 'elt'],
        ['power bi', 'powerbi'],
        ['pruebas unitarias', 'unit testing', 'test unitario'],
        ['pruebas automatizadas', 'automatización de pruebas', 'test automation'],
        ['bases de datos', 'base de datos', 'databases'],
        ['metodologías ágiles', 'metodología ágil', 'agile', 'scrum'],
        ['javascript', 'java script'], ['node.js', 'nodejs', 'node js'], ['react', 'react.js', 'reactjs'],
        ['angular', 'angular.js', 'angularjs'], ['vue', 'vue.js', 'vuejs'], ['.net', 'asp.net', '.net core'],
        ['postgresql', 'postgres'], ['sql server', 'microsoft sql server'], ['kubernetes', 'k8s'],
        ['active directory', 'directorio activo'], ['gobernanza de datos', 'gobierno de datos', 'data governance'],
        ['visualización de datos', 'data visualization', 'dashboards', 'tableros'], ['big data', 'datos masivos'],
        ['ciberseguridad', 'cybersecurity', 'seguridad informática'], ['pentesting', 'pruebas de penetración', 'hacking ético', 'ethical hacking'],
        ['respuesta a incidentes', 'incident response', 'gestión de incidentes'], ['siem', 'gestión de eventos de seguridad'],
        ['programación orientada a objetos', 'poo', 'oop'], ['arquitectura de software', 'software architecture'],
        ['modelado de datos', 'modelamiento de datos', 'data modeling'], ['almacén de datos', 'data warehouse', 'datawarehouse'],
    ];

    /** @var list<array{course:int, zone:string, text:string, norm:string}>|null */
    private ?array $passages = null;

    /** @var list<list<float>>|null */
    private ?array $vectors = null;

    public float $usd = 0.0;

    public function __construct(private OpenAiClient $ai) {}

    /** @return list<array{course:int, zone:string, text:string, norm:string}> */
    public function all(): array
    {
        if ($this->passages !== null) {
            return $this->passages;
        }
        $out = [];
        foreach (IsilCourses::all() as $id => $c) {
            $zones = self::zones($c['text']);
            $zones['proposito'] = $c['name'] . ".\n" . $zones['proposito'];
            foreach ($zones as $zone => $text) {
                foreach (self::chunks($text) as $chunk) {
                    $out[] = ['course' => $id, 'zone' => $zone, 'text' => $chunk, 'norm' => self::norm($chunk)];
                }
            }
        }

        return $this->passages = $out;
    }

    /** Separa propósito y temario; el resto del sílabo se descarta. @return array{proposito:string, temario:string} */
    public static function zones(string $text): array
    {
        // Sílabo de la plataforma nueva: sin apartados con números romanos, "Sumilla: … Unidad 1 … Sesión 1 …"
        if (! preg_match('/^\s*II\s*\.\s*Sumilla/miu', $text)) {
            $text = (string) preg_replace('/^\s*(?:Referencias|Bibliograf[ií]a|Evaluaci[oó]n|Enlaces)\s*:.*?(?=^\s*(?:Unidad|Sesi[oó]n)\s+\d|\z)/imsu', '', $text);
            $cut = preg_match('/^\s*Sesi[oó]n\s+\d/miu', $text, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : strlen($text);

            return ['proposito' => substr($text, 0, $cut), 'temario' => substr($text, $cut)];
        }
        $between = fn (string $from, string $to) => preg_match("/^\s*{$from}\s*\..*?$(.*?)(?=^\s*{$to}\s*\.|\z)/imsu", $text, $m) ? $m[1] : '';

        return ['proposito' => $between('II', 'IV'), 'temario' => $between('IV', 'V')];
    }

    /** @return list<string> trozos de hasta MAX_CHARS, cortados en fin de línea */
    private static function chunks(string $text): array
    {
        $out = [];
        $cur = '';
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim((string) preg_replace(['/[•⚫●▪\t]+/u', '/\s+/u'], ' ', $line));
            if ($line === '' || preg_match('/^\d{1,2}$/', $line)) {
                continue;
            }
            if ($cur !== '' && mb_strlen($cur) + mb_strlen($line) > self::MAX_CHARS) {
                $out[] = $cur;
                $cur = '';
            }
            $cur = trim($cur . ' ' . mb_substr($line, 0, 900));
        }
        if (mb_strlen($cur) >= 15) {
            $out[] = $cur;
        }

        return $out;
    }

    /** Minúsculas, sin tildes ni signos (salvo + # . /), con espacios simples. */
    public static function norm(string $s): string
    {
        return trim((string) preg_replace(['/[^a-z0-9+#.\/ ]+/', '/[.\/]+(?=\s|$)/', '/\s+/'], [' ', ' ', ' '], mb_strtolower(Str::ascii($s))));
    }

    /**
     * Nombre, variantes y sinónimos con los que se busca un elemento. Los de 1 o 2 letras (R, C, Go) no se buscan por palabra.
     *
     * @return list<string>
     */
    public static function terms(array $names): array
    {
        $terms = [];
        foreach ($names as $n) {
            $n = self::norm((string) $n);
            if (mb_strlen($n) >= 3) {
                $terms[$n] = true;
            }
        }
        foreach (self::SYNONYMS as $group) {
            $group = array_map([self::class, 'norm'], $group);
            if (array_intersect($group, array_keys($terms))) {
                $terms += array_fill_keys($group, true);
            }
        }

        return array_map('strval', array_keys($terms));
    }

    public static function mentions(string $norm, array $terms): bool
    {
        foreach ($terms as $t) {
            if (str_contains($norm, $t) && preg_match('/(?<![a-z0-9])' . preg_quote($t, '/') . '(?![a-z0-9+#])/', $norm) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Partes del sílabo de cada curso donde aparece alguno de los términos. @return array<int, array{proposito:int, temario:int}> */
    public function counts(array $terms): array
    {
        $out = [];
        foreach ($terms ? $this->all() : [] as $p) {
            if (self::mentions($p['norm'], $terms)) {
                $out[$p['course']] ??= ['proposito' => 0, 'temario' => 0];
                $out[$p['course']][$p['zone']]++;
            }
        }

        return $out;
    }

    /**
     * Cita literal del curso que nombra el tema (≈ 25 palabras alrededor), del propósito si está ahí.
     *
     * @return array{0:string, 1:string}|null [cita, zona]
     */
    public function quote(int $course, array $terms): ?array
    {
        foreach (['proposito', 'temario'] as $zone) {
            foreach ($this->all() as $p) {
                if ($p['course'] !== $course || $p['zone'] !== $zone || ! self::mentions($p['norm'], $terms)) {
                    continue;
                }
                $words = explode(' ', $p['text']);
                for ($end = 1; $end < count($words) && ! self::mentions(self::norm(implode(' ', array_slice($words, 0, $end))), $terms); $end++);
                $from = max(0, $end - 13);

                return [trim(implode(' ', array_slice($words, $from, 25)), ' .,;:-'), $zone];
            }
        }

        return null;
    }

    /**
     * Fragmentos más cercanos: primero los que nombran el tema (antes el propósito), luego por significado. Dos por curso.
     *
     * @param  list<float>|null  $vector  null = solo por palabra
     * @return list<int> índices de all()
     */
    public function search(array $terms, ?array $vector, int $limit = 5, array $skip = []): array
    {
        $score = [];
        $counts = $this->counts($terms);
        foreach ($this->all() as $i => $p) {
            if (isset($skip[$i])) {
                continue;
            }
            $s = $vector ? self::dot($vector, $this->vectors()[$i]) : 0.0;
            if ($terms && self::mentions($p['norm'], $terms)) {
                // Antes los cursos donde el tema es central: está en su propósito y se repite
                $s += 0.35 + ($p['zone'] === 'proposito' ? 0.2 : 0.0) + 0.03 * min(8, array_sum($counts[$p['course']]));
            } elseif (! $vector) {
                continue;
            }
            $score[$i] = $s;
        }
        arsort($score);
        $out = [];
        $perCourse = [];
        foreach ($score as $i => $s) {
            $c = $this->all()[$i]['course'];
            if (($perCourse[$c] ?? 0) >= 2) {
                continue;
            }
            $perCourse[$c] = ($perCourse[$c] ?? 0) + 1;
            $out[] = $i;
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    public static function dot(array $a, array $b): float
    {
        $s = 0.0;
        foreach ($a as $k => $v) {
            $s += $v * $b[$k];
        }

        return $s;
    }

    /** @param list<string> $texts @return list<list<float>> */
    public function embed(array $texts): array
    {
        $out = [];
        foreach (array_chunk($texts, 500) as $chunk) {
            $r = $this->ai->embed(self::EMBED_MODEL, $chunk, self::DIMENSIONS);
            $this->usd += Cost::usd(self::EMBED_MODEL, $r['in'], 0, 0);
            array_push($out, ...$r['vectors']);
        }

        return $out;
    }

    /** @return list<list<float>> */
    private function vectors(): array
    {
        if ($this->vectors !== null) {
            return $this->vectors;
        }
        $texts = array_column($this->all(), 'text');
        $hash = sha1(self::EMBED_MODEL . self::DIMENSIONS . implode('|', $texts));
        $saved = Storage::disk('local')->exists(self::CACHE) ? json_decode((string) Storage::disk('local')->get(self::CACHE), true) : null;
        if (($saved['hash'] ?? null) === $hash) {
            return $this->vectors = $saved['v'];
        }
        $this->vectors = $texts ? $this->embed($texts) : [];
        Storage::disk('local')->put(self::CACHE, json_encode(['hash' => $hash, 'v' => $this->vectors]));

        return $this->vectors;
    }
}
