<?php
// SOLO LECTURA. Tarjetas de ejemplo con datos reales: ofertas TI por rol (reglas simples sobre el título), por semestre,
// nivel por el título y las 3 entidades más asociadas (pivotes existentes). TI = staging de la clasificación con IA.
ini_set('memory_limit', '1024M');
require 'D:/github3/citas_websocket/vendor/autoload.php';
$app = require 'D:/github3/citas_websocket/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\AiClassification\TitleKey;
use Illuminate\Support\Facades\DB;

$roles = [
    'Desarrollador Full Stack' => '/full[\s-]*stack/i',
    'Desarrollador Frontend' => '/front[\s-]*end/i',
    'Desarrollador Backend' => '/back[\s-]*end/i',
    'Ingeniero de Datos' => '/data engineer|ingenier[oa] de datos|dateningenieur/i',
    'Analista de Datos / BI' => '/data analyst|analista de datos|business intelligence|\bbi (analyst|developer)|datenanalyst/i',
    'Ingeniero DevOps / SRE' => '/devops|site reliability|\bsre\b/i',
    'QA / Tester' => '/\bqa\b|quality assurance|tester|test (automation|engineer)|testing/i',
    'Analista de Sistemas' => '/systems? analyst|analista de sistemas|analista programador/i',
    'Soporte TI / Mesa de ayuda' => '/help ?desk|service desk|mesa de ayuda|soporte (t[eé]cnico|ti)|it support|desktop support|support technician/i',
    'Ingeniero de IA / ML' => '/machine learning|\bml engineer|\bai engineer|ingeniero de ia|\bllm\b|genai|generative ai/i',
    'Ciberseguridad' => '/security|seguridad|cyber|soc analyst|pentest/i',
    'Ingeniero Cloud' => '/cloud|aws|azure|gcp/i',
    // candidatos a "sin carrera ISIL" vistos en el piloto
    'Diseñador UX/UI' => '/\bux\b|\bui\b|user experience|product designer|diseñador ux/i',
    'Scrum Master / Agile Coach' => '/scrum master|agile coach/i',
    'Product Owner / Product Manager' => '/product owner|product manager/i',
    'Ingeniero Embebido / Electrónico' => '/embedded|embebid|firmware|fpga|electronic design|hardware engineer/i',
    'Automatización RPA / Low-code' => '/\brpa\b|low[\s-]*code|power automate|uipath|automation (developer|engineer)/i',
    'Gerente / Jefe de TI' => '/\bit manager|head of it|jefe de (ti|sistemas|tecnolog)|gerente de (ti|tecnolog|sistemas)|\bcio\b|\bcto\b/i',
];
$titles = [];
foreach (DB::table('ai_staging_title_results')->select('title_key', 'status')->cursor() as $r) $titles[$r->title_key] = $r->status;
$offers = DB::table('ai_staging_offer_results')->pluck('status', 'job_offer_id')->all();

$pdo = DB::connection()->getPdo();
$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
$st = $pdo->query("SELECT id, title, published_at, ti_status FROM job_offers WHERE published_at >= '2025-07-01'");
$tot = []; $cnt = []; $lvl = []; $ids = []; $stat = [];
while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $s = $r['ti_status'] === 'no_ti' ? 'no_ti' : ($offers[$r['id']] ?? $titles[TitleKey::key($r['title'])] ?? 'x');
    $p = substr($r['published_at'], 0, 4) . '-s' . ((int) substr($r['published_at'], 5, 2) <= 6 ? 1 : 2);
    if ($s === 'ti') $tot[$p] = ($tot[$p] ?? 0) + 1;
    foreach ($roles as $name => $re) {
        if (! preg_match($re, $r['title'])) continue;
        $stat[$name][$s] = ($stat[$name][$s] ?? 0) + 1;
        if ($s !== 'ti') continue;
        $cnt[$name][$p] = ($cnt[$name][$p] ?? 0) + 1;
        $t = $r['title'];
        $l = preg_match('/\b(senior|sr\.?|lead|principal|staff|l[ií]der|head|manager|jefe|gerente)\b/iu', $t) ? 'senior/líder'
            : (preg_match('/\b(junior|jr\.?|trainee|practicante|intern|werkstudent|praktikant|becario|associate|entry)\b/iu', $t) ? 'junior/practicante'
            : (preg_match('/\b(semi[\s-]?senior|ssr|mid|intermediate|pleno)\b/iu', $t) ? 'semi senior' : 'sin dato'));
        $lvl[$name][$l] = ($lvl[$name][$l] ?? 0) + 1;
        $ids[$name][] = (int) $r['id'];
        break;   // primer rol que coincide
    }
}
$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
$active = DB::table('market_entities')->where('is_active', 1)->pluck('name', 'id')->all();
$top = [];
foreach ($ids as $name => $list) {
    $c = [];
    foreach (array_chunk($list, 5000) as $ch) {
        foreach (['technology_job', 'language_job', 'methodology_job', 'certification_job'] as $pt) {
            foreach (DB::table($pt)->whereIn('job_offer_id', $ch)->whereNotNull('market_entity_id')->selectRaw('market_entity_id m, count(distinct job_offer_id) n')->groupBy('m')->get() as $x) {
                if (isset($active[$x->m])) $c[$x->m] = ($c[$x->m] ?? 0) + $x->n;
            }
        }
    }
    arsort($c);
    $top[$name] = array_map(fn($m) => $active[$m] . ' (' . round(100 * $c[$m] / count($list)) . '%)', array_slice(array_keys($c), 0, 4));
}
echo json_encode(['tot' => $tot, 'cnt' => $cnt, 'lvl' => $lvl, 'top' => $top, 'stat' => $stat], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
