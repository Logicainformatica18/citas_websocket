<?php

namespace App\Console\Commands\Requirements;

use App\Services\AiClassification\AiSettings;
use App\Services\Requirements\RequirementExtractor;
use App\Services\Requirements\RequirementSample;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Indicador "Requisitos y funciones": extracción con IA (05_requisitos_funciones_propuesta.md, §3).
 *
 *   --dry-run              cuenta las ofertas con texto completo (tope 200 por rol y semestre, Perú y LatAm completos)
 *                          y estima el costo del histórico. No llama a la IA.
 *   --sample=50 --direct   validación: muestra estratificada por idioma (≥ 12 roles), llamadas directas, guarda en
 *                          staging (origen "muestra") y genera el Excel de revisión. ≈ 0,10 USD.
 *
 *   --submit               histórico por la Batch API (−50 %): lo que falte, en lotes de --max-requests peticiones.
 *   --collect / --status   recoge los lotes terminados / muestra su estado.
 *   --daily                jobs:run-all: recoge los lotes terminados y envía lo nuevo (origen "diario") de los semestres
 *                          de los últimos 60 días, con el mismo tope por rol y semestre y como mucho
 *                          ai_classification.requirements_daily_max_offers ofertas (o --max-offers).
 */
class RequirementExtractCommand extends Command
{
    protected $signature = 'requirements:extract
        {--dry-run : cuenta y estima el costo del histórico}
        {--sample= : validación: tamaño de la muestra (con --direct)}
        {--direct : llamadas directas (solo con --sample)}
        {--since=2025-01-01 : primer semestre del histórico}
        {--cap=200 : tope por rol y semestre (el resto del mundo; Perú y LatAm completos)}
        {--excel-only : vuelve a escribir el Excel de revisión de las muestras de la versión vigente, sin IA}
        {--min-pe=20: validación: ofertas de Perú como mínimo}
        {--max-de=5 : validación: ofertas en alemán como máximo}
        {--submit : histórico por la Batch API (lo que falte)}
        {--collect : recoge los lotes terminados}
        {--status : estado de los lotes}
        {--daily : jobs:run-all: collect + submit de lo nuevo con tope por corrida}
        {--origin=historico : historico o diario (con --submit)}
        {--max-offers= : con --submit, como mucho estas ofertas}
        {--max-requests=400 : peticiones (de 5 ofertas) por lote}
        {--max-in-flight=4 : lotes en curso a la vez}
        {--include= : validación: ids de oferta que deben entrar (separados por coma), aunque ya estuvieran en una muestra anterior}';

    protected $description = 'Requisitos y funciones: extracción con IA de las ofertas con texto completo (validación y estimación)';

    /** Muestra de validación después de Perú: LatAm, inglés (resto del mundo) y alemán (tope --max-de). */
    private const LATAM_TARGET = 15;
    private const EN_TARGET = 8;
    private const PER_ROLE = 4;

    public function handle(RequirementExtractor $extractor): int
    {
        if (! Schema::hasTable('job_offer_extractions')) {
            $this->error('Faltan las tablas: php artisan migrate --path=database/migrations/2026_12_09_000002_create_job_offer_extraction_tables.php --force');

            return self::FAILURE;
        }
        ini_set('memory_limit', '2048M');
        if ($this->option('collect') || $this->option('status')) {
            return $this->batches($extractor, (bool) $this->option('collect'));
        }
        if ($this->option('daily')) {
            return $this->daily($extractor);
        }
        [$candidates, $selected] = $this->select($this->semesters((string) $this->option('since')));

        if ($this->option('dry-run')) {
            $this->report($candidates, $selected);

            return self::SUCCESS;
        }
        if ($this->option('excel-only')) {
            return $this->excelOnly();
        }
        if ($n = (int) $this->option('sample')) {
            if (! $this->option('direct')) {
                $this->error('La muestra va con llamadas directas: agrega --direct');

                return self::FAILURE;
            }
            if (! AiSettings::enabled()) {
                $this->warn('Interruptor de emergencia: IA apagada; no se envía nada.');

                return self::FAILURE;
            }

            return $this->sample($extractor, $selected, $n);
        }

        if ($this->option('submit')) {
            if (! AiSettings::enabled()) {
                $this->warn('Interruptor de emergencia: IA apagada; no se envía nada.');

                return self::FAILURE;
            }

            return $this->submit($extractor, $selected, (int) $this->option('max-offers'), $this->option('origin') === 'diario' ? 'diario' : 'historico');
        }

        $this->error('Indica --dry-run, --sample=50 --direct, --submit, --collect o --status.');

        return self::FAILURE;
    }

    /**
     * Candidatas con texto completo y selección dentro del tope por rol y semestre, sin las ya extraídas.
     *
     * @return array{0: list<array>, 1: list<array>}
     */
    private function select(array $semesters): array
    {
        $this->line('Buscando ofertas TI con rol y texto completo (' . implode(', ', array_map(fn ($s) => "{$s[0]}-{$s[1]}", $semesters)) . ')…');
        // Las ya extraídas (versión vigente) cuentan para el tope por rol y semestre; después se quitan de lo que se envía
        $done = DB::table('job_offer_extractions')->where('prompt_version', RequirementExtractor::VERSION)->pluck('job_offer_id')->flip()->all();
        $all = RequirementSample::candidates($semesters, false);
        $capped = RequirementSample::cap($all, max(1, (int) $this->option('cap')), 20261208, $done);
        $candidates = array_values(array_filter($all, fn ($c) => ! isset($done[$c['id']])));
        $selected = array_values(array_filter($capped, fn ($c) => ! isset($done[$c['id']])));
        $this->line(sprintf('Ya extraídas dentro del tope: %d · pendientes: %d', count($capped) - count($selected), count($selected)));

        return [$candidates, $selected];
    }

    /** jobs:run-all: recoge los lotes del día anterior y envía lo nuevo (Batch API, origen "diario"). Nunca falla la corrida. */
    private function daily(RequirementExtractor $extractor): int
    {
        foreach ($extractor->collect() as $id => $r) {
            $this->line("lote {$id}: " . (is_array($r) ? json_encode($r, JSON_UNESCAPED_UNICODE) : $r));
        }
        if (! AiSettings::enabled()) {
            $this->warn('Interruptor de emergencia: IA apagada; no se envía nada.');

            return self::SUCCESS;
        }
        $max = (int) ($this->option('max-offers') ?: config('ai_classification.requirements_daily_max_offers', 300));
        [, $selected] = $this->select($this->semesters(now('America/Lima')->subDays(60)->toDateString()));

        return $this->submit($extractor, $selected, max(1, $max), 'diario');
    }

    /** Histórico por la Batch API: lo que falta (sin extracción de la versión vigente y fuera de los lotes en curso). */
    private function submit(RequirementExtractor $extractor, array $selected, int $max, string $origin): int
    {
        $busy = RequirementExtractor::inFlight();
        $selected = array_values(array_filter($selected, fn ($c) => ! isset($busy[$c['id']])));
        if ($max > 0) {
            $selected = array_slice($selected, 0, $max);
        }
        if (! $selected) {
            $this->info('No queda nada por enviar.');

            return self::SUCCESS;
        }
        $offers = [];
        foreach (array_chunk($selected, 2000) as $part) {
            $raw = DB::table('job_offers')->whereIn('id', array_column($part, 'id'))->get(['id', 'title', 'description', 'requirements', 'functions'])->keyBy('id');
            foreach ($part as $c) {
                $o = $raw[$c['id']];
                $offers[] = ['id' => $c['id'], 'title' => $o->title, 'role_id' => $c['role_id'],
                    'text' => RequirementExtractor::inputText($o->description, $o->requirements, $o->functions)];
            }
        }
        $e = RequirementExtractor::estimate(count($offers), array_sum(array_map(fn ($o) => mb_strlen($o['text']), $offers)), true);
        $this->line("Se envían {$e['ofertas']} ofertas en {$e['peticiones']} peticiones · costo estimado (Batch API): {$e['usd']} USD");
        foreach ($extractor->submit($offers, $origin, (int) $this->option('max-requests'), (int) $this->option('max-in-flight')) as $r) {
            $this->line(json_encode($r, JSON_UNESCAPED_UNICODE));
        }
        $this->info('Recoger con: php artisan requirements:extract --collect');

        return self::SUCCESS;
    }

    /** Estado de los lotes (y con --collect, guarda los terminados). */
    private function batches(RequirementExtractor $extractor, bool $collect): int
    {
        if ($collect) {
            foreach ($extractor->collect() as $id => $r) {
                $this->line("lote {$id}: " . (is_array($r) ? json_encode($r, JSON_UNESCAPED_UNICODE) : $r));
            }
        }
        $rows = DB::table('requirement_batches')->orderBy('id')->get(['id', 'origin', 'status', 'provider_status', 'requests', 'items', 'applied', 'cost_usd', 'submitted_at', 'completed_at']);
        $this->table(['Lote', 'Origen', 'Estado', 'OpenAI', 'Peticiones', 'Ofertas', 'Guardadas', 'USD', 'Enviado', 'Terminado'],
            $rows->map(fn ($r) => (array) $r)->all());
        $this->line('Total: ' . json_encode(['ofertas' => $rows->sum('items'), 'guardadas' => $rows->sum('applied'), 'usd' => round($rows->sum('cost_usd'), 4)]));

        return self::SUCCESS;
    }

    /** @return list<array{0: int, 1: string}> */
    private function semesters(string $since): array
    {
        $y = (int) substr($since, 0, 4);
        $p = (int) substr($since, 5, 2) >= 7 ? 's2' : 's1';
        $out = [];
        $now = now('America/Lima');
        $last = [$now->year, $now->month >= 7 ? 's2' : 's1'];
        while ([$y, $p] <= $last) {
            $out[] = [$y, $p];
            [$y, $p] = $p === 's1' ? [$y, 's2'] : [$y + 1, 's1'];
        }

        return $out;
    }

    private function report(array $candidates, array $selected): void
    {
        $rows = [];
        foreach ($selected as $c) {
            $r = &$rows[$c['sem']];
            $r ??= ['ofertas' => 0, 'chars' => 0, 'pe' => 0, 'latam' => 0, 'resto' => 0, 'roles' => []];
            $r['ofertas']++;
            $r['chars'] += $c['chars'];
            $r[$c['scope']]++;
            $r['roles'][$c['role_id']] = ($r['roles'][$c['role_id']] ?? 0) + 1;
            unset($r);
        }
        ksort($rows);
        $table = [];
        $tot = ['ofertas' => 0, 'chars' => 0];
        foreach ($rows as $sem => $r) {
            $table[] = [$sem, $r['ofertas'], $r['pe'], $r['latam'], $r['resto'], count(array_filter($r['roles'], fn ($n) => $n >= 30)), count($r['roles'])];
            $tot['ofertas'] += $r['ofertas'];
            $tot['chars'] += $r['chars'];
        }
        $this->info('Candidatas con texto completo: ' . count($candidates) . ' · seleccionadas (una por vacante, tope por rol): ' . count($selected));
        $this->table(['Semestre', 'Ofertas', 'Perú', 'LatAm', 'Resto', 'Roles con ≥ 30', 'Roles con alguna'], $table);
        $bySource = array_count_values(array_column($selected, 'source'));
        arsort($bySource);
        $this->line('Por portal: ' . json_encode($bySource, JSON_UNESCAPED_UNICODE));
        $this->line('Por idioma (aprox.): ' . json_encode(array_count_values(array_column($selected, 'lang'))));
        $e = RequirementExtractor::estimate($tot['ofertas'], $tot['chars'], true);
        $this->table(['Ofertas', 'Peticiones', 'Tokens entrada', 'Tokens salida', 'USD (Batch API)'],
            [[$e['ofertas'], $e['peticiones'], $e['tokens_entrada'], $e['tokens_salida'], $e['usd']]]);
    }

    private function sample(RequirementExtractor $extractor, array $selected, int $n): int
    {
        // Fuera las ofertas de muestras anteriores, salvo las pedidas con --include (se vuelven a extraer con el prompt vigente).
        $include = array_values(array_filter(array_map('intval', explode(',', (string) $this->option('include')))));
        $previous = DB::table('job_offer_extractions')->where('origin', 'muestra')->pluck('job_offer_id')->flip()->all();
        $pool = array_values(array_filter($selected, fn ($c) => ! isset($previous[$c['id']]) || in_array($c['id'], $include, true)));
        usort($pool, fn ($a, $b) => crc32('m2' . $a['id']) <=> crc32('m2' . $b['id']));   // al azar reproducible

        $pick = [];
        $perRole = [];
        $de = 0;
        $maxDe = max(0, (int) $this->option('max-de'));
        $take = function (callable $filter, int $limit) use (&$pool, &$pick, &$perRole, &$de, $maxDe, $n) {
            $taken = 0;
            foreach ($pool as $i => $c) {
                if ($taken >= $limit || count($pick) >= $n) {
                    break;
                }
                if (! $filter($c) || ($perRole[$c['role_id']] ?? 0) >= self::PER_ROLE || ($c['lang'] === 'de' && $de >= $maxDe)) {
                    continue;
                }
                $pick[] = $c;
                $perRole[$c['role_id']] = ($perRole[$c['role_id']] ?? 0) + 1;
                $de += $c['lang'] === 'de' ? 1 : 0;
                $taken++;
                unset($pool[$i]);
            }
        };
        $take(fn ($c) => in_array($c['id'], $include, true), count($include));
        $take(fn ($c) => $c['scope'] === 'pe', max(0, (int) $this->option('min-pe')));
        $take(fn ($c) => $c['scope'] === 'latam', self::LATAM_TARGET);
        $take(fn ($c) => $c['lang'] === 'en', self::EN_TARGET);
        $take(fn ($c) => $c['lang'] === 'de', $maxDe);
        $take(fn ($c) => true, $n);   // completar (sin pasar el tope de alemán)
        $missing = array_diff($include, array_column($pick, 'id'));
        if ($missing) {
            $this->warn('No entraron (sin texto completo, sin rol o ya no son TI): ' . implode(', ', $missing));
        }
        $this->line('Ámbitos: ' . json_encode(array_count_values(array_column($pick, 'scope'))));
        $this->info('Muestra: ' . count($pick) . ' ofertas · ' . count($perRole) . ' roles · idiomas ' . json_encode(array_count_values(array_column($pick, 'lang'))));

        $offers = [];
        $raw = DB::table('job_offers')->whereIn('id', array_column($pick, 'id'))->get(['id', 'title', 'description', 'requirements', 'functions'])->keyBy('id');
        foreach ($pick as $c) {
            $o = $raw[$c['id']];
            $offers[] = ['id' => $c['id'], 'title' => $o->title, 'role_id' => $c['role_id'],
                'text' => RequirementExtractor::inputText($o->description, $o->requirements, $o->functions)];
        }
        $e = RequirementExtractor::estimate(count($offers), array_sum(array_map(fn ($o) => mb_strlen($o['text']), $offers)), false);
        $this->line("Costo estimado (directo): {$e['usd']} USD");

        $result = $extractor->extractDirect($offers, 'muestra', fn ($r) => $this->line("  petición {$r['peticiones']}: {$r['guardadas']} guardadas"));
        $this->table(['Ofertas', 'Guardadas', 'Peticiones', 'Errores', 'Tokens entrada', 'Tokens salida', 'Costo USD'],
            [[$result['ofertas'], $result['guardadas'], $result['peticiones'], count($result['errores']), $result['in'], $result['out'], $result['usd']]]);
        foreach ($result['errores'] as $err) {
            $this->warn($err);
        }
        $path = $this->excel($pick, $offers);
        $this->info("Excel de revisión: {$path}");

        return self::SUCCESS;
    }

    /** Vuelve a escribir el Excel de revisión con las muestras ya extraídas con la versión vigente (sin IA). */
    private function excelOnly(): int
    {
        $rows = DB::table('job_offer_extractions as e')->join('job_offers as o', 'o.id', '=', 'e.job_offer_id')
            ->where('e.origin', 'muestra')->where('e.prompt_version', RequirementExtractor::VERSION)
            ->orderByRaw("o.country = 'Perú' desc")->orderBy('o.id')
            ->get(['o.id', 'o.title', 'o.source', 'o.country', 'o.description', 'o.requirements', 'o.functions', 'e.role_id', 'e.lang']);
        $pick = $offers = [];
        foreach ($rows as $o) {
            $pick[] = ['id' => (int) $o->id, 'title' => $o->title, 'source' => $o->source, 'country' => $o->country, 'role_id' => $o->role_id, 'lang' => $o->lang];
            $offers[] = ['id' => (int) $o->id, 'text' => RequirementExtractor::inputText($o->description, $o->requirements, $o->functions)];
        }
        $this->info(count($pick) . ' ofertas · Excel de revisión: ' . $this->excel($pick, $offers));

        return self::SUCCESS;
    }

    /** Excel de revisión: texto original (sin correos, URLs ni teléfonos), lo extraído y columnas para marcar. */
    private function excel(array $pick, array $offers): string
    {
        $roles = DB::table('job_roles')->pluck('name', 'id')->all();
        $ext = DB::table('job_offer_extractions')->whereIn('job_offer_id', array_column($pick, 'id'))->pluck('payload', 'job_offer_id');
        $texts = array_column($offers, 'text', 'id');
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('muestra');
        $head = ['#', 'ID oferta', 'Portal', 'País', 'Rol', 'Título', 'Idioma', 'Texto original (recorte)', 'Funciones', 'Requisitos obligatorios',
            'Requisitos deseables', 'Experiencia', 'Formación', 'Idiomas', 'Habilidades blandas', 'Texto suficiente',
            'Funciones OK (sí/no/parcial)', 'Requisitos OK', 'Obligatorio/deseable OK', 'Experiencia OK', 'Formación OK', 'Idiomas OK', 'Blandas OK',
            'Falta o sobra', 'Comentario'];
        $sheet->fromArray($head, null, 'A1');
        $sheet->getStyle('A1:Y1')->getFont()->setBold(true);
        $sheet->getStyle('Q1:Y1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF2CC');
        $row = 2;
        foreach ($pick as $i => $c) {
            $p = json_decode((string) ($ext[$c['id']] ?? 'null'), true);
            $req = fn (bool $mandatory) => $p ? implode("\n", array_map(fn ($q) => $q['texto'] . ($q['tipo'] !== 'tecnologia' ? " ({$q['tipo']})" : ''),
                array_filter($p['requisitos'], fn ($q) => $q['obligatorio'] === $mandatory))) : '';
            $exp = $p['experiencia'] ?? null;
            $edu = $p['formacion'] ?? null;
            $sheet->fromArray([
                $i + 1, $c['id'], $c['source'], $c['country'], $roles[$c['role_id']] ?? $c['role_id'], $c['title'], $p['lang'] ?? $c['lang'],
                mb_substr(self::scrub($texts[$c['id']] ?? ''), 0, 6000),
                $p ? implode("\n", $p['funciones']) : '(sin respuesta)',
                $req(true), $req(false),
                $exp ? trim(($exp['anios_min'] ?? '?') . ($exp['anios_max'] ? "–{$exp['anios_max']}" : '+') . ' años' . ($exp['obligatorio'] ? '' : ' (deseable)')) : '',
                $edu ? $edu['nivel'] . ($edu['area'] ? " · {$edu['area']}" : '') . ($edu['obligatorio'] ? '' : ' (deseable)') : '',
                $p ? implode("\n", array_map(fn ($l) => $l['idioma'] . ($l['nivel'] ? " {$l['nivel']}" : '') . ($l['obligatorio'] ? '' : ' (deseable)'), $p['idiomas'])) : '',
                $p ? implode("\n", array_map(fn ($b) => $b['texto'] . ($b['obligatorio'] ? '' : ' (deseable)'), $p['blandas'])) : '',
                $p ? ($p['suficiente'] ? 'sí' : 'no') : '',
            ], null, "A{$row}");
            $row++;
        }
        foreach (['F' => 30, 'H' => 70, 'I' => 40, 'J' => 30, 'K' => 25, 'L' => 14, 'M' => 25, 'N' => 18, 'O' => 25] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
        $sheet->getStyle("A2:Y{$row}")->getAlignment()->setWrapText(true)->setVertical('top');
        $sheet->freezePane('C2');
        $dir = storage_path('app/requirements');
        @mkdir($dir, 0775, true);
        $path = $dir . '/muestra_requisitos_' . RequirementExtractor::VERSION . '_' . count($pick) . '.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    private static function scrub(string $s): string
    {
        $s = preg_replace('/[\w.+-]+@[\w-]+\.[\w.]+/u', '[correo]', $s) ?? $s;
        $s = preg_replace('~https?://\S+|www\.\S+~u', '[url]', $s) ?? $s;

        return preg_replace('/\+?\d[\d\s().-]{7,}\d/u', '[teléfono]', $s) ?? $s;
    }
}
