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
 * El histórico por la Batch API (--submit / --collect) se habilita después de aprobar la validación.
 */
class RequirementExtractCommand extends Command
{
    protected $signature = 'requirements:extract
        {--dry-run : cuenta y estima el costo del histórico}
        {--sample= : validación: tamaño de la muestra (con --direct)}
        {--direct : llamadas directas (solo con --sample)}
        {--since=2025-01-01 : primer semestre del histórico}
        {--cap=200 : tope por rol y semestre (el resto del mundo; Perú y LatAm completos)}';

    protected $description = 'Requisitos y funciones: extracción con IA de las ofertas con texto completo (validación y estimación)';

    /** Muestra de validación: ofertas por idioma. */
    private const STRATA = ['es' => 15, 'en' => 15, 'de' => 12, 'otro' => 8];

    public function handle(RequirementExtractor $extractor): int
    {
        if (! Schema::hasTable('job_offer_extractions')) {
            $this->error('Faltan las tablas: php artisan migrate --path=database/migrations/2026_12_09_000002_create_job_offer_extraction_tables.php --force');

            return self::FAILURE;
        }
        ini_set('memory_limit', '2048M');
        $semesters = $this->semesters((string) $this->option('since'));

        $this->line('Buscando ofertas TI con rol y texto completo (' . implode(', ', array_map(fn ($s) => "{$s[0]}-{$s[1]}", $semesters)) . ')…');
        $candidates = RequirementSample::candidates($semesters);
        $selected = RequirementSample::cap($candidates, max(1, (int) $this->option('cap')));

        if ($this->option('dry-run')) {
            $this->report($candidates, $selected);

            return self::SUCCESS;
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

        $this->error('Indica --dry-run o --sample=50 --direct (el histórico por lotes se habilita tras aprobar la validación).');

        return self::FAILURE;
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
        // Estratos por idioma; dentro de cada uno, primero Perú y LatAm, como mucho 4 por rol, al azar reproducible.
        usort($selected, fn ($a, $b) => [$a['scope'] === 'resto', crc32('m' . $a['id'])] <=> [$b['scope'] === 'resto', crc32('m' . $b['id'])]);
        $quota = array_map(fn ($q) => (int) round($q * $n / 50), self::STRATA);
        $perRole = [];
        $pick = [];
        foreach ($selected as $c) {
            $lang = isset($quota[$c['lang']]) ? $c['lang'] : 'otro';
            if ($quota[$lang] <= 0 || ($perRole[$c['role_id']] ?? 0) >= 4) {
                continue;
            }
            $quota[$lang]--;
            $perRole[$c['role_id']] = ($perRole[$c['role_id']] ?? 0) + 1;
            $pick[] = $c;
        }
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
            $req = fn (bool $mandatory) => $p ? implode("\n", array_map(fn ($q) => $q['texto'] . ($q['tipo'] !== 'tecnico' ? " ({$q['tipo']})" : ''),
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
        $path = $dir . '/muestra_requisitos_' . count($pick) . '.xlsx';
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
