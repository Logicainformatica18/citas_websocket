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
    public const PROMPT_FILE = 'database/data/ai_prompts/requisitos_v1.txt';
    public const VERSION = 'v1';
    public const OFFERS_PER_REQUEST = 5;
    public const MAX_CHARS = 6000;

    /** Texto completo: desde aquí (caracteres del texto que se enviaría). */
    public const FULL_MIN = 1000;

    private const LANGS = ['es', 'en', 'de', 'fr', 'pt', 'it', 'otro'];
    private const Q_TYPES = ['tecnico', 'certificacion', 'otro'];
    private const EDUCATION = ['secundaria', 'tecnico', 'universitario_en_curso', 'universitario_completo', 'maestria', 'doctorado'];
    private const LEVELS = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'basico', 'intermedio', 'avanzado', 'nativo'];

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
        foreach (array_slice((array) ($x['q'] ?? []), 0, 15) as $q) {
            if (! is_array($q) || ! ($t = $str($q['t'] ?? null, 150))) {
                continue;
            }
            $k = in_array($q['k'] ?? null, self::Q_TYPES, true) ? $q['k'] : 'tecnico';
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
        if (is_array($x['e'] ?? null) && in_array($x['e']['n'] ?? null, self::EDUCATION, true)) {
            $edu = ['nivel' => $x['e']['n'], 'area' => $str($x['e']['a'] ?? null, 150), 'obligatorio' => $req($x['e']['o'] ?? 1)];
        }

        $languages = [];
        foreach (array_slice((array) ($x['l'] ?? []), 0, 6) as $l) {
            if (! is_array($l) || ! ($t = $str($l['t'] ?? null, 40))) {
                continue;
            }
            $lv = $l['n'] ?? null;
            $lv = is_string($lv) && in_array(strtoupper($lv), ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'], true) ? strtoupper($lv) : $lv;
            $languages[] = ['idioma' => mb_convert_case($t, MB_CASE_TITLE), 'nivel' => in_array($lv, self::LEVELS, true) ? $lv : null, 'obligatorio' => $req($l['o'] ?? 1)];
        }

        $soft = [];
        foreach (array_slice((array) ($x['b'] ?? []), 0, 8) as $b) {
            if (is_array($b) && ($t = $str($b['t'] ?? null, 100))) {
                $soft[] = ['texto' => $t, 'obligatorio' => $req($b['o'] ?? 1)];
            } elseif ($t = $str($b, 100)) {
                $soft[] = ['texto' => $t, 'obligatorio' => true];
            }
        }

        return [
            'lang' => in_array($x['lang'] ?? null, self::LANGS, true) ? $x['lang'] : null,
            'suficiente' => ! (isset($x['ok']) && ($x['ok'] === false || $x['ok'] === 0 || $x['ok'] === 'false')),
            'funciones' => $uniq($functions, fn ($f) => self::normalizePhrase($f)),
            'requisitos' => $uniq($requirements, fn ($q) => self::normalizePhrase($q['texto'])),
            'experiencia' => $exp,
            'formacion' => $edu,
            'idiomas' => $uniq($languages, fn ($l) => mb_strtolower($l['idioma'])),
            'blandas' => $uniq($soft, fn ($b) => self::normalizePhrase($b['texto'])),
        ];
    }

    /**
     * Guarda la extracción de una oferta (y sus frases). No hace nada si la oferta ya tiene extracción.
     *
     * @param  array{text_hash: string, role_id: ?int, chars: int}  $meta
     */
    public static function save(int $offerId, array $payload, array $meta, string $origin, ?int $batchId = null): bool
    {
        if (DB::table('job_offer_extractions')->where('job_offer_id', $offerId)->exists()) {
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

        DB::transaction(function () use ($offerId, $payload, $meta, $origin, $batchId, $rows) {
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
                'model' => self::MODEL,
                'prompt_version' => self::VERSION,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('job_offer_requirements')->insert($chunk);
            }
        });

        return true;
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

    private function ai(): OpenAiClient
    {
        return $this->ai ??= app(OpenAiClient::class);
    }
}
