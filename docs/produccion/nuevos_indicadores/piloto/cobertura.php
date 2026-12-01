<?php
// SOLO LECTURA. Cobertura de textos de las ofertas TI (TI según el staging de la clasificación con IA, como quedaría
// tras ai:apply-staging) por fuente y semestre. Guarda además una muestra para el piloto.
ini_set('memory_limit', '1024M');
require 'D:/github3/citas_websocket/vendor/autoload.php';
$app = require 'D:/github3/citas_websocket/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\AiClassification\TitleKey;
use Illuminate\Support\Facades\DB;

$out = $argv[1];
$titles = [];
foreach (DB::table('ai_staging_title_results')->select('title_key', 'status')->cursor() as $r) $titles[$r->title_key] = $r->status;
$offers = [];
foreach (DB::table('ai_staging_offer_results')->select('job_offer_id', 'status')->cursor() as $r) $offers[$r->job_offer_id] = $r->status;
fwrite(STDERR, "titulos " . count($titles) . " ofertas " . count($offers) . "\n");

function clean(?string $s): string {
    if ($s === null) return '';
    $s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $s));
}

$pdo = DB::connection()->getPdo();
$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
$st = $pdo->query("SELECT id, title, source, published_at, ti_status, description, requirements, skills, functions, functions_headline, functions_origin, seniority, experience_level, education_level, certifications FROM job_offers");
$agg = [];   // [grupo][campo] = n
$status = [];
$sample = [];  // por fuente: reservoir
$seen = [];
$lens = []; $keys = []; $keys26 = [];
$n = 0;
while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $n++;
    if ($r['ti_status'] === 'no_ti') { $s = 'no_ti'; }
    elseif (isset($offers[$r['id']])) { $s = $offers[$r['id']]; }
    else { $s = $titles[TitleKey::key($r['title'])] ?? 'sin_decision'; }
    $status[$s] = ($status[$s] ?? 0) + 1;
    if ($s !== 'ti') continue;
    $src = $r['source'] ?: '(vacía)';
    $p = $r['published_at'] ? substr($r['published_at'], 0, 4) . '-s' . ((int) substr($r['published_at'], 5, 2) <= 6 ? 1 : 2) : 'sin fecha';
    $d = clean($r['description']); $q = clean($r['requirements']); $k = clean($r['skills']); $f = clean($r['functions']); $h = clean($r['functions_headline']);
    $tl = max(mb_strlen($d), mb_strlen($q)) + mb_strlen($f);
    $flags = [
        'n' => 1,
        'description' => mb_strlen($d) >= 200,
        'requirements' => mb_strlen($q) >= 50,
        'req_distinto' => mb_strlen($q) >= 50 && ($d === '' || mb_substr($q, 0, 120) !== mb_substr($d, 0, 120)),
        'skills' => mb_strlen($k) >= 3,
        'functions' => mb_strlen($f) >= 50,
        'headline' => mb_strlen($h) >= 5,
        'algun_texto' => mb_strlen($d) >= 200 || mb_strlen($q) >= 200 || mb_strlen($f) >= 100,
        'seniority' => $r['seniority'] && $r['seniority'] !== 'unspecified',
        'experience' => trim((string) $r['experience_level']) !== '',
        'education' => trim((string) $r['education_level']) !== '',
        'txt0' => $tl < 50,
        'txt_corto' => $tl >= 50 && $tl < 1000,
        'txt_1000' => $tl >= 1000,
    ];
    $tk = TitleKey::key($r['title']); $keys[$tk] = ($keys[$tk] ?? 0) + 1; if ($p >= '2026') $keys26[$tk] = 1;
    foreach (['src:' . $src, 'per:' . $p, 'all', 'sp:' . $src . '|' . $p] as $g)
        foreach ($flags as $kk => $v) $agg[$g][$kk] = ($agg[$g][$kk] ?? 0) + ($v ? 1 : 0);
    $tot = mb_strlen($d) + mb_strlen($q) + mb_strlen($f) + mb_strlen($k);
    $lens[] = min($tot, 100000);
    // muestra: 2024-2026, con algo de texto
    if ($flags['algun_texto'] && $p >= '2024') {
        $key = $src;
        $seen[$key] = ($seen[$key] ?? 0) + 1;
        $row = ['id' => (int) $r['id'], 'title' => $r['title'], 'source' => $src, 'period' => $p, 'fo' => $r['functions_origin']];
        if (count($sample[$key] ?? []) < 60) $sample[$key][] = $row;
        else { $j = mt_rand(0, $seen[$key] - 1); if ($j < 60) $sample[$key][$j] = $row; }
    }
}
sort($lens);
$c = count($lens);
file_put_contents($out . '/cov.json', json_encode(['status' => $status, 'agg' => $agg, 'len_p50' => $lens[intdiv($c, 2)], 'len_p90' => $lens[intdiv($c * 9, 10)], 'len_avg' => array_sum($lens) / max($c, 1), 'n' => $n, 'ti_keys' => count($keys), 'ti_keys_2026' => count($keys26), 'keys_ge5' => count(array_filter($keys, fn($x) => $x >= 5)), 'offers_in_keys_ge5' => array_sum(array_filter($keys, fn($x) => $x >= 5))], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
file_put_contents($out . '/sample_pool.json', json_encode($sample, JSON_UNESCAPED_UNICODE));
fwrite(STDERR, "listo $n\n");
