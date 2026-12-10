<?php

namespace App\Services\Requirements;

use App\Services\AiClassification\Cost;
use App\Services\AiClassification\OpenAiClient;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Indicador "Requisitos y funciones": extracción con IA por oferta (05_requisitos_funciones_propuesta.md, §3).
 *
 * Por oferta con texto completo: funciones (verbo + objeto, en español), requisitos técnicos/otros con obligatorio o
 * deseable, años de experiencia, formación, idiomas con nivel y habilidades blandas. 5 ofertas por petición; las
 * instrucciones van primero e iguales en todas (caché). El JSON se valida y normaliza aquí (normalize()).
 *
 * Guarda en job_offer_extractions (una fila por oferta, payload validado) y job_offer_requirements (una fila por frase,
 * con alias_hash para agruparla después en requirement_items). Nunca reemplaza una extracción existente.
 */
class RequirementExtractor
{
    public const MODEL = 'gpt-4.1-mini';
    public const PROMPT_FILE = 'database/data/ai_prompts/requisitos_v2.txt';
    public const VERSION = 'v2.2';
    public const OFFERS_PER_REQUEST = 5;
    public const MAX_CHARS = 6000;

    /** Texto completo: desde aquí (caracteres del texto que se enviaría). */
    public const FULL_MIN = 1000;

    private const LANGS = ['es', 'en', 'de', 'fr', 'pt', 'it', 'otro'];
    /** Tipos de requisito (v2). Los de v1 se traducen: tecnico → tecnologia. */
    public const Q_TYPES = ['tecnologia', 'conocimiento', 'certificacion', 'dominio', 'otro'];
    public const EDUCATION = ['tecnico', 'universitario', 'posgrado'];
    public const EDUCATION_AREAS = ['sistemas', 'computacion', 'ingenieria', 'afines', 'no_indica'];
    private const LEVELS = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'basico', 'intermedio', 'avanzado', 'nativo', 'sin_nivel'];

    /** Conductas que nunca son requisito: si la IA las deja en "q", pasan a habilidades blandas. */
    private const BEHAVIOUR = '/^(mentor\w*|liderazgo|l[ií]der\w*|comunicaci\w+|trabajo en equipo|colaboraci\w+|autonom\w+|proactiv\w+|negociaci\w+|empat\w+|adaptabilidad|resoluci\w+ de problemas|pensamiento cr\w+|orientaci\w+ al cliente|responsabilidad|gesti\w+ del tiempo)\b/iu';

    public function __construct(private ?OpenAiClient $ai = null) {}

    public static function prompt(): string
    {
        return (string) file_get_contents(base_path(self::PROMPT_FILE));
    }

    /**
     * Texto que se envía: descripción + requisitos + funciones, sin repetir lo que ya contiene la descripción,
     * hasta MAX_CHARS caracteres.
     */
    public static function inputText(?string $description, ?string $requirements, ?string $functions): string
    {
        $parts = [];
        $seen = '';
        foreach ([$description, $requirements, $functions] as $p) {
            $p = trim(preg_replace("/[ \t]+/u", ' ', (string) $p) ?? '');
            if ($p === '') {
                continue;
            }
            $probe = mb_strtolower(mb_substr(preg_replace('/\s+/u', ' ', $p) ?? '', 0, 120));
            if ($seen !== '' && str_contains($seen, $probe)) {
                continue;
            }
            $parts[] = $p;
            $seen .= ' ' . mb_strtolower(preg_replace('/\s+/u', ' ', $p) ?? '');
        }
        $text = preg_replace("/\n{3,}/u", "\n\n", implode("\n\n", $parts)) ?? '';

        return mb_strlen($text) > self::MAX_CHARS ? mb_substr($text, 0, self::MAX_CHARS) : $text;
    }

    public static function textHash(string $text): string
    {
        return sha1(mb_strtolower(preg_replace('/\s+/u', ' ', trim($text)) ?? ''));
    }

    /** Frase normalizada para agrupar: minúsculas, sin puntuación final ni espacios repetidos. */
    public static function normalizePhrase(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;

        return trim($s, " .;:,-–—•*");
    }

    public static function aliasHash(string $class, string $type, string $text): string
    {
        return sha1($class . '|' . $type . '|' . self::normalizePhrase($text));
    }

    /**
     * Mensaje de una petición: "### Oferta N" + título + texto.
     *
     * @param  array<int, array{id: int, title: string, text: string}>  $offers
     */
    public static function message(array $offers): string
    {
        $out = [];
        foreach (array_values($offers) as $i => $o) {
            $out[] = "### Oferta {$i}\nTítulo: " . trim((string) $o['title']) . "\n\n" . $o['text'];
        }

        return implode("\n\n", $out);
    }

    /**
     * Valida y normaliza la respuesta de una oferta. Devuelve el payload legible que se guarda.
     *
     * @return array{lang: ?string, suficiente: bool, funciones: list<string>, requisitos: list<array>, experiencia: ?array,
     *               formacion: ?array, idiomas: list<array>, blandas: list<array>}
     */
    public static function normalize(array $x): array
    {
        $str = fn ($v, int $max = 200) => is_string($v) && trim($v) !== '' ? mb_substr(trim(preg_replace('/\s+/u', ' ', $v) ?? ''), 0, $max) : null;
        $req = fn ($v) => ! (isset($v) && (string) $v === '0' || $v === false);
        $int = fn ($v) => is_numeric($v) && (int) $v >= 0 && (int) $v <= 40 ? (int) $v : null;
        $uniq = function (array $list, callable $key): array {
            $out = [];
            foreach ($list as $e) {
                $out[$key($e)] ??= $e;
            }

            return array_values($out);
        };

        $functions = [];
        foreach (array_slice((array) ($x['f'] ?? []), 0, 10) as $f) {
            if ($s = $str($f)) {
                $functions[] = $s;
            }
        }

        $requirements = [];
        $behaviour = [];
        // Marcadores que la IA a veces copia de la plantilla en lugar del nombre real
        $placeholder = fn ($t) => in_array(mb_strtolower((string) $t), ['requisito', 'tecnico', 'tecnologia', 'conocimiento', 'certificacion', 'dominio', 'otro',
            'universitario', 'posgrado', 'idioma', 'habilidad blanda'], true);
        foreach (array_slice((array) ($x['q'] ?? []), 0, 15) as $q) {
            if (! is_array($q)) {
                continue;
            }
            $t = $q['t'] ?? null;
            if ($t === null || $placeholder($t)) {
                $t = $q['n'] ?? $q['name'] ?? $q['nombre'] ?? null;
            }
            if (! ($t = $str(is_string($t) ? $t : null, 150)) || $placeholder($t)) {
                continue;
            }
            $k = $q['k'] ?? null;
            $k = $k === 'tecnico' ? 'tecnologia' : (in_array($k, self::Q_TYPES, true) ? $k : 'tecnologia');
            if (preg_match(self::BEHAVIOUR, $t)) {
                $behaviour[] = ['texto' => $t, 'obligatorio' => $req($q['o'] ?? 1)];
                continue;
            }
            $requirements[] = ['texto' => $t, 'tipo' => $k, 'obligatorio' => $req($q['o'] ?? 1)];
        }

        $exp = null;
        if (is_array($x['x'] ?? null) && ($int($x['x']['min'] ?? null) !== null || $int($x['x']['max'] ?? null) !== null)) {
            $min = $int($x['x']['min'] ?? null);
            $max = $int($x['x']['max'] ?? null);
            if ($min !== null && $max !== null && $max < $min) {
                [$min, $max] = [$max, $min];
            }
            $exp = ['anios_min' => $min, 'anios_max' => $max, 'obligatorio' => $req($x['x']['o'] ?? 1)];
        }

        $edu = null;
        $level = is_array($x['e'] ?? null) ? ($x['e']['n'] ?? null) : null;
        $level = ['universitario_completo' => 'universitario', 'universitario_en_curso' => 'universitario', 'maestria' => 'posgrado', 'doctorado' => 'posgrado'][$level] ?? $level;
        if (in_array($level, self::EDUCATION, true)) {
            $area = $x['e']['a'] ?? null;
            $edu = ['nivel' => $level, 'area' => in_array($area, self::EDUCATION_AREAS, true) ? $area : 'no_indica', 'obligatorio' => $req($x['e']['o'] ?? 1)];
        }

        $languages = [];
        foreach (array_slice((array) ($x['l'] ?? []), 0, 6) as $l) {
            if (! is_array($l) || ! ($t = $str($l['t'] ?? null, 40))) {
                continue;
            }
            $lv = $l['n'] ?? null;
            $lv = is_string($lv) && in_array(strtoupper($lv), ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'], true) ? strtoupper($lv) : $lv;
            $languages[] = ['idioma' => mb_convert_case($t, MB_CASE_TITLE), 'nivel' => in_array($lv, self::LEVELS, true) ? $lv : 'sin_nivel', 'obligatorio' => $req($l['o'] ?? 1)];
        }

        $soft = $behaviour;
        foreach (array_slice((array) ($x['b'] ?? []), 0, 8) as $b) {
            if (is_array($b) && ($t = $str($b['t'] ?? null, 100))) {
                $soft[] = ['texto' => $t, 'obligatorio' => $req($b['o'] ?? 1)];
            } elseif ($t = $str($b, 100)) {
                $soft[] = ['texto' => $t, 'obligatorio' => true];
            }
        }

        return self::refine([
            'lang' => in_array($x['lang'] ?? null, self::LANGS, true) ? $x['lang'] : null,
            'suficiente' => ! (isset($x['ok']) && ($x['ok'] === false || $x['ok'] === 0 || $x['ok'] === 'false')),
            'funciones' => $uniq($functions, fn ($f) => self::normalizePhrase($f)),
            'requisitos' => $uniq($requirements, fn ($q) => self::normalizePhrase($q['texto'])),
            'experiencia' => $exp,
            'formacion' => $edu,
            'idiomas' => $uniq($languages, fn ($l) => mb_strtolower($l['idioma'])),
            'blandas' => $uniq($soft, fn ($b) => self::normalizePhrase($b['texto'])),
        ]);
    }

    /** Idiomas que la IA a veces deja como requisito. */
    private const LANGUAGE_NAMES = ['ingles', 'aleman', 'frances', 'portugues', 'italiano', 'espanol', 'chino', 'mandarin', 'japones', 'neerlandes', 'holandes'];

    /**
     * Limpieza determinista después de la IA (idempotente, sobre el payload normalizado):
     *  - "no repetir": se quita el requisito igual a una función, el conocimiento contenido en una función y el
     *    conocimiento con forma de tarea ("Monitoreo de eventos") cuyas palabras están en una función ("Monitorear
     *    eventos o alertas");
     *  - un idioma dejado como requisito pasa a idiomas ("sin_nivel") si no estaba;
     *  - la formación dejada como requisito ("Ingeniería en Sistemas", "Bachiller en…") se quita.
     */
    public static function refine(array $p): array
    {
        $fold = fn (string $s) => mb_strtolower(\Illuminate\Support\Str::ascii(self::normalizePhrase($s)));
        $stems = fn (string $s) => array_values(array_filter(array_map(fn ($w) => mb_substr($w, 0, 5),
            preg_split('/[^\p{L}\p{N}+#.]+/u', $fold($s), -1, PREG_SPLIT_NO_EMPTY)),
            fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, ['con', 'para', 'los', 'las', 'del', 'por', 'una', 'segun'], true)));
        $fn = array_map(fn ($f) => $fold($f), $p['funciones']);
        $fnStems = array_map($stems, $p['funciones']);
        $known = array_map(fn ($l) => $fold($l['idioma']), $p['idiomas']);
        $requirements = [];
        foreach ($p['requisitos'] as $q) {
            $t = $fold($q['texto']);
            if (in_array($t, self::LANGUAGE_NAMES, true)) {
                if (! in_array($t, $known, true)) {
                    $p['idiomas'][] = ['idioma' => $q['texto'], 'nivel' => 'sin_nivel', 'obligatorio' => $q['obligatorio']];
                    $known[] = $t;
                }
                continue;
            }
            if (preg_match('/^(ingenieria|licenciatura|bachiller|titulo|grado|carrera|tecnico en|egresado)\b/u', $t)) {
                continue;
            }
            $drop = false;
            $words = $stems($q['texto']);
            $taskLike = $q['tipo'] === 'conocimiento' && count($words) >= 2
                && preg_match('/^\p{L}+(eo|ion|sis|miento|aje|cia)\b/u', $t);
            foreach ($fn as $i => $f) {
                if ($t === $f || ($q['tipo'] !== 'tecnologia' && mb_strlen($t) >= 12 && str_contains($f, $t))
                    || ($taskLike && ! array_diff($words, $fnStems[$i]))) {
                    $drop = true;
                    break;
                }
            }
            if (! $drop) {
                $requirements[] = $q;
            }
        }
        $p['requisitos'] = $requirements;

        return $p;
    }

    /**
     * Guarda la extracción de una oferta (y sus frases). No hace nada si la oferta ya tiene extracción.
     *
     * @param  array{text_hash: string, role_id: ?int, chars: int, model?: string, prompt_version?: string}  $meta
     */
    public static function save(int $offerId, array $payload, array $meta, string $origin, ?int $batchId = null): bool
    {
        $old = DB::table('job_offer_extractions')->where('job_offer_id', $offerId)->first();
        $version = $meta['prompt_version'] ?? self::VERSION;   // importación: la versión y el modelo del archivo
        if ($old !== null && $old->prompt_version === $version) {
            return false;
        }
        $rows = [];
        $add = function (string $class, string $type, string $text, ?bool $required, ?string $level = null) use (&$rows, $offerId) {
            $rows[] = ['job_offer_id' => $offerId, 'class' => $class, 'type' => $type, 'text' => mb_substr($text, 0, 300),
                'alias_hash' => self::aliasHash($class, $type, $text), 'required' => $required, 'level' => $level, 'item_id' => null, 'origin' => 'ia'];
        };
        foreach ($payload['funciones'] as $f) {
            $add('funcion', 'funcion', $f, null);
        }
        foreach ($payload['requisitos'] as $q) {
            $add('requisito', $q['tipo'], $q['texto'], $q['obligatorio']);
        }
        foreach ($payload['blandas'] as $b) {
            $add('requisito', 'blando', $b['texto'], $b['obligatorio']);
        }
        foreach ($payload['idiomas'] as $l) {
            $add('requisito', 'idioma', $l['idioma'], $l['obligatorio'], $l['nivel']);
        }

        DB::transaction(function () use ($offerId, $payload, $meta, $origin, $batchId, $rows, $old, $version) {
            if ($old !== null) {
                // Extracción de una versión anterior del prompt: se archiva (storage/app/requirements/reemplazadas.jsonl)
                // y se reemplaza junto con sus frases.
                self::archive($old);
                DB::table('job_offer_requirements')->where('job_offer_id', $offerId)->delete();
                DB::table('job_offer_extractions')->where('job_offer_id', $offerId)->delete();
            }
            DB::table('job_offer_extractions')->insert([
                'job_offer_id' => $offerId,
                'text_hash' => $meta['text_hash'],
                'role_id' => $meta['role_id'] ?? null,
                'lang' => $payload['lang'],
                'text_chars' => min(65535, (int) $meta['chars']),
                'sufficient' => $payload['suficiente'],
                'years_min' => $payload['experiencia']['anios_min'] ?? null,
                'years_max' => $payload['experiencia']['anios_max'] ?? null,
                'years_required' => $payload['experiencia']['obligatorio'] ?? null,
                'education_level' => $payload['formacion']['nivel'] ?? null,
                'education_area' => $payload['formacion']['area'] ?? null,
                'education_required' => $payload['formacion']['obligatorio'] ?? null,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'origin' => $origin,
                'status' => 'staging',
                'batch_id' => $batchId,
                'model' => $meta['model'] ?? self::MODEL,
                'prompt_version' => $version,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('job_offer_requirements')->insert($chunk);
            }
        });

        return true;
    }

    /** Guarda una extracción reemplazada (con sus frases) en storage/app/requirements/reemplazadas.jsonl. */
    private static function archive(object $old): void
    {
        $dir = storage_path('app/requirements');
        @mkdir($dir, 0775, true);
        $line = (array) $old + ['frases' => DB::table('job_offer_requirements')->where('job_offer_id', $old->job_offer_id)->get()->all(),
            'archivada' => now()->toDateTimeString()];
        file_put_contents($dir . '/reemplazadas.jsonl', json_encode($line, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
    }

    /**
     * Extracción con llamadas directas (muestra de validación y diario pequeño).
     *
     * @param  array<int, array{id: int, title: string, text: string, role_id: ?int}>  $offers
     * @return array{ofertas: int, guardadas: int, peticiones: int, errores: list<string>, in: int, cached: int, out: int, usd: float}
     */
    public function extractDirect(array $offers, string $origin, ?callable $progress = null): array
    {
        $system = self::prompt();
        $out = ['ofertas' => count($offers), 'guardadas' => 0, 'peticiones' => 0, 'errores' => [], 'in' => 0, 'cached' => 0, 'out' => 0, 'usd' => 0.0];
        foreach (array_chunk(array_values($offers), self::OFFERS_PER_REQUEST) as $chunk) {
            $out['peticiones']++;
            try {
                $res = $this->ai()->chat(self::MODEL, $system, self::message($chunk));
            } catch (Throwable $e) {
                $out['errores'][] = mb_substr($e->getMessage(), 0, 300);
                continue;
            }
            foreach (['in', 'cached', 'out'] as $k) {
                $out[$k] += $res[$k];
            }
            foreach ($res['rows'] as $x) {
                $i = $x['i'] ?? null;
                if (! is_numeric($i) || ! isset($chunk[(int) $i])) {
                    continue;
                }
                $o = $chunk[(int) $i];
                $meta = ['text_hash' => self::textHash($o['text']), 'role_id' => $o['role_id'] ?? null, 'chars' => mb_strlen($o['text'])];
                $out['guardadas'] += self::save((int) $o['id'], self::normalize($x), $meta, $origin) ? 1 : 0;
            }
            if ($progress) {
                $progress($out);
            }
        }
        $out['usd'] = round(Cost::usd(self::MODEL, $out['in'], $out['cached'], $out['out'], false), 4);

        return $out;
    }

    /**
     * Costo estimado (Batch API o directo) para $offers ofertas con $chars caracteres de texto en total.
     * Instrucciones ≈ 1 tokens por cada 3,5 caracteres del prompt por petición; salida ≈ 450 tokens por oferta.
     */
    public static function estimate(int $offers, int $chars, bool $batch): array
    {
        $requests = (int) ceil($offers / self::OFFERS_PER_REQUEST);
        $in = $requests * Cost::tokens(self::prompt()) + (int) ceil($chars / 3.5) + $offers * 15;
        $out = $offers * 450;

        return ['ofertas' => $offers, 'peticiones' => $requests, 'tokens_entrada' => $in, 'tokens_salida' => $out,
            'usd' => round(Cost::usd(self::MODEL, $in, 0, $out, $batch), 2)];
    }

    /** Ofertas que van en un lote aún en curso (no se vuelven a enviar). */
    public static function inFlight(): array
    {
        $ids = [];
        $batches = DB::table('requirement_batches')->whereIn('status', ['preparando', 'enviado'])->pluck('id');
        foreach (DB::table('requirement_batch_requests')->whereIn('batch_id', $batches)->pluck('items') as $json) {
            foreach (json_decode($json, true) as $it) {
                $ids[(int) $it[0]] = true;
            }
        }

        return $ids;
    }

    /**
     * Envía ofertas a la Batch API (−50 %), en lotes de $maxRequests peticiones de OFFERS_PER_REQUEST ofertas, como
     * mucho $maxInFlight lotes en curso. Una oferta de una petición fallida o sin respuesta queda pendiente y vuelve a
     * salir en el siguiente --submit.
     *
     * @param  list<array{id: int, title: string, text: string, role_id: ?int}>  $offers
     */
    public function submit(array $offers, string $origin, int $maxRequests, int $maxInFlight): array
    {
        $system = self::prompt();
        $out = [];
        foreach (array_chunk(array_chunk(array_values($offers), self::OFFERS_PER_REQUEST), max(1, $maxRequests)) as $group) {
            if (DB::table('requirement_batches')->where('status', 'enviado')->count() >= $maxInFlight) {
                $out[] = ['detenido' => "{$maxInFlight} lotes en curso; el resto se envía en el siguiente --submit"];
                break;
            }
            $bid = DB::table('requirement_batches')->insertGetId([
                'origin' => $origin, 'status' => 'preparando', 'requests' => count($group), 'items' => array_sum(array_map('count', $group)),
                'model' => self::MODEL, 'prompt_version' => self::VERSION, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $dir = storage_path('app/requirements/batches');
            @mkdir($dir, 0775, true);
            $path = "{$dir}/{$bid}_input.jsonl";
            $fh = fopen($path, 'w');
            $rows = [];
            foreach ($group as $n => $chunk) {
                $custom = "q{$bid}-" . ($n + 1);
                fwrite($fh, json_encode(['custom_id' => $custom, 'method' => 'POST', 'url' => '/v1/chat/completions',
                    'body' => OpenAiClient::body(self::MODEL, $system, self::message($chunk))], JSON_UNESCAPED_UNICODE) . "\n");
                $rows[] = ['batch_id' => $bid, 'custom_id' => $custom, 'items' => json_encode(array_map(fn ($o) => [(int) $o['id'],
                    self::textHash($o['text']), $o['role_id'] ?? null, mb_strlen($o['text'])], $chunk))];
            }
            fclose($fh);
            foreach (array_chunk($rows, 500) as $c) {
                DB::table('requirement_batch_requests')->insert($c);
            }
            try {
                $fileId = $this->ai()->uploadBatchFile($path);
                $b = $this->ai()->createBatch($fileId, ['observatorio' => "requirement_batches.{$bid}"]);
                DB::table('requirement_batches')->where('id', $bid)->update(['status' => 'enviado', 'provider_status' => $b['status'] ?? null,
                    'provider_batch_id' => $b['id'] ?? null, 'input_file_id' => $fileId, 'submitted_at' => now(), 'updated_at' => now()]);
                $out[] = ['lote' => $bid, 'peticiones' => count($group), 'ofertas' => array_sum(array_map('count', $group))];
            } catch (Throwable $e) {
                DB::table('requirement_batches')->where('id', $bid)->update(['status' => 'fallido', 'error' => mb_substr($e->getMessage(), 0, 2000), 'updated_at' => now()]);
                $out[] = ['lote' => $bid, 'error' => $e->getMessage()];
            }
        }

        return $out;
    }

    /** Consulta los lotes enviados y guarda los terminados. */
    public function collect(): array
    {
        $out = [];
        foreach (DB::table('requirement_batches')->where('status', 'enviado')->orderBy('id')->get() as $row) {
            $b = $this->ai()->batch($row->provider_batch_id);
            $status = $b['status'] ?? 'desconocido';
            DB::table('requirement_batches')->where('id', $row->id)->update(['provider_status' => $status, 'updated_at' => now()]);
            if ($status === 'completed' && ! empty($b['output_file_id'])) {
                $path = storage_path("app/requirements/batches/{$row->id}_output.jsonl");
                $this->ai()->download($b['output_file_id'], $path);
                $out[$row->id] = $this->applyOutput($row, $path);
            } elseif (in_array($status, ['completed', 'failed', 'expired', 'cancelled'], true)) {
                $final = ['completed' => 'fallido', 'failed' => 'fallido', 'expired' => 'expirado', 'cancelled' => 'cancelado'][$status];
                DB::table('requirement_batches')->where('id', $row->id)->update(['status' => $final,
                    'error' => mb_substr(json_encode($b['errors'] ?? null, JSON_UNESCAPED_UNICODE), 0, 2000), 'updated_at' => now()]);
                $out[$row->id] = $final;
            } else {
                $out[$row->id] = $status . ' ' . json_encode($b['request_counts'] ?? []);
            }
        }

        return $out;
    }

    /** Guarda las respuestas de un lote. Idempotente (save() no repite una extracción de la misma versión). */
    public function applyOutput(object $batch, string $path): array
    {
        $requests = DB::table('requirement_batch_requests')->where('batch_id', $batch->id)->pluck('items', 'custom_id')
            ->map(fn ($j) => json_decode($j, true))->all();
        $tokens = ['in' => 0, 'cached' => 0, 'out' => 0];
        $s = ['guardadas' => 0, 'sin_respuesta' => 0, 'peticiones_con_error' => 0];
        $fh = fopen($path, 'r');
        while (($line = fgets($fh)) !== false) {
            $j = json_decode($line, true);
            $items = $requests[$j['custom_id'] ?? ''] ?? null;
            if ($items === null) {
                continue;
            }
            if ((int) data_get($j, 'response.status_code') !== 200) {
                $s['peticiones_con_error']++;
                $s['sin_respuesta'] += count($items);
                DB::table('requirement_batch_requests')->where('batch_id', $batch->id)->where('custom_id', $j['custom_id'])->update(['status' => 'error']);
                continue;
            }
            try {
                $res = OpenAiClient::parseCompletion(data_get($j, 'response.body', []));
            } catch (Throwable) {
                $s['peticiones_con_error']++;
                $s['sin_respuesta'] += count($items);
                DB::table('requirement_batch_requests')->where('batch_id', $batch->id)->where('custom_id', $j['custom_id'])->update(['status' => 'error']);
                continue;
            }
            foreach (['in', 'cached', 'out'] as $k) {
                $tokens[$k] += $res[$k];
            }
            $answered = [];
            foreach ($res['rows'] as $x) {
                $i = $x['i'] ?? null;
                if (! is_numeric($i) || ! isset($items[(int) $i]) || isset($answered[(int) $i])) {
                    continue;
                }
                $answered[(int) $i] = true;
                [$offerId, $hash, $roleId, $chars] = $items[(int) $i];
                $s['guardadas'] += self::save((int) $offerId, self::normalize($x), ['text_hash' => $hash, 'role_id' => $roleId, 'chars' => $chars,
                    'model' => $batch->model, 'prompt_version' => $batch->prompt_version], $batch->origin, (int) $batch->id) ? 1 : 0;
            }
            $s['sin_respuesta'] += count($items) - count($answered);
            DB::table('requirement_batch_requests')->where('batch_id', $batch->id)->where('custom_id', $j['custom_id'])->update(['status' => 'aplicado']);
        }
        fclose($fh);
        $usd = Cost::usd($batch->model, $tokens['in'], $tokens['cached'], $tokens['out'], true);
        DB::table('requirement_batches')->where('id', $batch->id)->update([
            'status' => 'completado', 'applied' => $s['guardadas'], 'tokens_in' => $tokens['in'], 'tokens_cached' => $tokens['cached'],
            'tokens_out' => $tokens['out'], 'cost_usd' => $usd, 'completed_at' => now(), 'updated_at' => now(),
        ]);

        return $s + ['usd' => round($usd, 4)];
    }

    private function ai(): OpenAiClient
    {
        return $this->ai ??= app(OpenAiClient::class);
    }
}
