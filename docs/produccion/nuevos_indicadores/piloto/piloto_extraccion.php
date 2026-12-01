<?php
// PILOTO (solo lectura en la base; resultados en archivos). Extrae rol, nivel, requisitos y funciones de ~300 ofertas TI
// y los mapea a carreras / competencias ISIL. Tope de costo: 1 USD. Uso: php ni_pilot.php <outDir> [sample|run]
ini_set('memory_limit', '1024M');
require 'D:/github3/citas_websocket/vendor/autoload.php';
$app = require 'D:/github3/citas_websocket/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\AiClassification\{TitleKey, OpenAiClient, Cost};
use Illuminate\Support\Facades\DB;

$out = $argv[1];
$mode = $argv[2] ?? 'sample';
const MODEL = 'gpt-4.1-mini';
const BUDGET = 0.95;

function clean(?string $s): string {
    if ($s === null) return '';
    $s = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", $s)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = preg_replace('/[ \t]+/u', ' ', $s);
    return trim(preg_replace('/\n\s*\n+/u', "\n", $s));
}

if ($mode === 'sample') {
    mt_srand(20261130);
    $titles = [];
    foreach (DB::table('ai_staging_title_results')->select('title_key', 'status')->cursor() as $r) $titles[$r->title_key] = $r->status;
    $offers = DB::table('ai_staging_offer_results')->pluck('status', 'job_offer_id')->all();
    $isTi = fn($o) => $o->ti_status !== 'no_ti' && (($offers[$o->id] ?? $titles[TitleKey::key($o->title)] ?? null) === 'ti');
    // estrato => [fuente, condición de texto, desde, cuántas]
    $strata = [
        ['Arbeitnow', 'char_length(requirements) >= 1000', '2025-07-01', 50, 'texto completo'],
        ['Remotive', 'char_length(requirements) >= 1000', '2025-07-01', 25, 'texto completo'],
        ['GetOnBoard', 'char_length(description) >= 300', '2025-01-01', 15, 'texto completo'],
        ['Jobicy', 'char_length(description) >= 300', '2025-01-01', 5, 'texto completo'],
        ['wantedly', 'char_length(requirements) >= 300', '2024-01-01', 5, 'texto completo'],
        ['Adzuna', 'char_length(requirements) >= 300', '2025-07-01', 50, 'extracto'],
        ['Jooble', 'char_length(requirements) >= 150', '2025-07-01', 40, 'extracto'],
        ['reed', '1=1', '2025-07-01', 30, 'solo título'],
        ['Computrabajo', '1=1', '2025-07-01', 35, 'solo título'],
        ['LinkedIn', '1=1', '2024-01-01', 25, 'solo título'],
        ['Adzuna', '(requirements is null or char_length(requirements) < 50)', '2025-07-01', 20, 'solo título'],
    ];
    $picked = [];
    foreach ($strata as [$src, $cond, $from, $n, $kind]) {
        $ids = DB::select("select id from job_offers where source = ? and published_at >= ? and $cond", [$src, $from]);
        $ids = array_column($ids, 'id');
        shuffle($ids);
        $got = 0;
        foreach (array_chunk($ids, 400) as $chunk) {
            $rows = DB::table('job_offers')->whereIn('id', $chunk)->get(['id', 'title', 'company', 'source', 'published_at', 'ti_status', 'seniority', 'description', 'requirements', 'skills', 'functions', 'functions_headline', 'education_level', 'experience_level', 'country']);
            foreach ($rows as $o) {
                if (! $isTi($o) || isset($picked[$o->id])) continue;
                $text = trim(implode("\n", array_filter([clean($o->functions_headline), clean($o->functions), clean($o->description), clean($o->requirements), $o->skills ? 'Skills: ' . clean($o->skills) : ''])));
                $picked[$o->id] = ['id' => $o->id, 'kind' => $kind, 'source' => $o->source, 'title' => $o->title, 'company' => $o->company, 'country' => $o->country, 'published_at' => $o->published_at, 'seniority_col' => $o->seniority, 'text' => mb_substr($text, 0, 2500), 'text_len' => mb_strlen($text)];
                if (++$got >= $n) break 2;
            }
        }
        fwrite(STDERR, "$src/$kind: $got\n");
    }
    file_put_contents("$out/pilot_sample.json", json_encode(array_values($picked), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    exit;
}

// ---- run
$sample = json_decode(file_get_contents("$out/pilot_sample.json"), true);
$careers = DB::table('careers')->where('active', 1)->orderBy('id')->get(['id', 'name']);
$comps = DB::table('competencies')->orderBy('career_id')->orderBy('code')->get(['code', 'name', 'career_id', 'description_es']);
$roles = DB::table('tech_positions')->where('active', 1)->orderBy('id')->get(['id', 'position_name']);
$cat = "CARRERAS ISIL (id: nombre):\n" . $careers->map(fn($c) => "{$c->id}: {$c->name}")->implode("\n");
$cat .= "\n\nCOMPETENCIAS DE LAS MALLAS (código | carrera | competencia):\n" . $comps->map(fn($c) => "{$c->code} | {$c->career_id} | {$c->name}: " . mb_substr((string) $c->description_es, 0, 110))->implode("\n");
$cat .= "\n\nCATÁLOGO DE ROLES ACTUAL (id: rol):\n" . $roles->map(fn($r) => "{$r->id}: {$r->position_name}")->implode("\n");

$system = <<<TXT
Eres analista del mercado laboral de TI para un instituto peruano (ISIL). Para cada oferta de empleo extrae información
NORMALIZADA en español. Usa solo lo que dice la oferta: no inventes requisitos ni funciones que no estén en el texto.

Para cada oferta devuelve:
- "rol": el rol normalizado en español, genérico y reutilizable entre ofertas (p. ej. "Desarrollador Backend",
  "Analista de Datos", "Ingeniero DevOps", "Analista de Soporte TI"), sin empresa, tecnología ni ubicación salvo que defina
  el rol (p. ej. "Consultor SAP" sí). "rol_cat": id del CATÁLOGO DE ROLES ACTUAL que corresponde, o null si ninguno encaja bien.
- "carrera": id de la carrera ISIL que mejor forma para ese rol, o null si ninguna lo cubre razonablemente.
  "carrera2": segunda carrera posible o null.
- "nivel": "practicante", "junior", "semi_senior", "senior", "lider" o "sin_dato" (por el título, años pedidos o responsabilidades).
- "req": requisitos (lo que se le PIDE a la persona), cada uno corto y normalizado (p. ej. "Git", "Python", "Trabajo en equipo",
  "Inglés avanzado", "2+ años de experiencia", "Título en Ingeniería de Sistemas o afines", "Certificación AWS"), con
  "tipo": "tecnico" | "blando" | "formacion" | "experiencia" | "idioma" | "certificacion", y "comp": lista de códigos de
  COMPETENCIAS que lo cubren directamente (vacía si ninguna). Máximo 12, los más importantes primero.
- "fun": funciones (lo que la persona HARÁ en el puesto), cada una en una frase corta normalizada que empiece con verbo
  en infinitivo (p. ej. "Desarrollar APIs REST", "Administrar servidores Linux"), con "comp" igual que arriba. Máximo 8.
- "solo_titulo": true si la oferta no trae texto aparte del título (en ese caso req y fun van vacíos).
- "duda": texto corto si algo es ambiguo, o null.

Responde SOLO JSON: {"r":[{"i":<n>,"rol":"…","rol_cat":<id|null>,"carrera":<id|null>,"carrera2":<id|null>,"nivel":"…",
"req":[{"t":"…","tipo":"…","comp":["…"]}],"fun":[{"t":"…","comp":["…"]}],"solo_titulo":<bool>,"duda":<texto|null>}]}

$cat
TXT;

$client = new OpenAiClient();
$results = [];
$tot = ['in' => 0, 'cached' => 0, 'out' => 0, 'calls' => 0, 'usd' => 0.0];
$t0 = microtime(true);
foreach (array_chunk($sample, 10) as $chunk) {
    if ($tot['usd'] >= BUDGET) { fwrite(STDERR, "Tope de costo alcanzado\n"); break; }
    $lines = [];
    foreach ($chunk as $i => $o) {
        $lines[] = "### i=$i\nTítulo: {$o['title']}\nEmpresa: {$o['company']}\nPaís: {$o['country']}\nTexto: " . ($o['text'] !== '' ? $o['text'] : '(sin texto)');
    }
    $res = $client->chat(MODEL, $system, implode("\n\n", $lines));
    $tot['calls']++;
    foreach (['in', 'cached', 'out'] as $k) $tot[$k] += $res[$k];
    $tot['usd'] += Cost::usd(MODEL, $res['in'], $res['cached'], $res['out']);
    foreach ($res['rows'] as $row) {
        $i = $row['i'] ?? null;
        if (! isset($chunk[$i])) continue;
        $results[] = ['offer' => $chunk[$i], 'ai' => $row];
    }
    fwrite(STDERR, sprintf("llamada %d: %d filas, %.4f USD acumulado\n", $tot['calls'], count($res['rows']), $tot['usd']));
}
$tot['seconds'] = round(microtime(true) - $t0);
$tot['system_tokens'] = Cost::tokens($system);
file_put_contents("$out/pilot_results.json", json_encode(['totals' => $tot, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
fwrite(STDERR, json_encode($tot) . "\n");
