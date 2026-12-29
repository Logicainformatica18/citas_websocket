<?php

namespace App\Services\Requirements;

use App\Services\Indicators\Facts\CareerRankingFacts;
use App\Services\Indicators\Facts\RequirementFacts;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Panel de detalle de un requisito o función (elemento del catálogo o frase sin elemento) y Excel del indicador.
 * Mismo universo que el precálculo (RequirementFacts): extracciones vigentes con texto suficiente, ofertas del semestre
 * sin duplicadas ni no_ti, rol y ámbito del filtro.
 */
final class RequirementDetail
{
    public const PER_PAGE = 25;

    /**
     * @param  array<int>  $roleIds  [] = todos los roles
     */
    public static function item(int $year, string $period, string $scope, array $roleIds, string $class, ?int $itemId, ?string $type, string $key, int $page): ?array
    {
        $class = $class === 'funcion' ? 'funcion' : 'requisito';
        $item = $itemId ? DB::table(RequirementCatalog::ITEMS)->where('id', $itemId)->where('class', $class)->first() : null;
        $hashes = $item
            ? DB::table(RequirementCatalog::ALIASES)->where('item_id', $item->id)->pluck('alias_hash')->all()
            : DB::table(RequirementCatalog::ALIASES)->where('class', $class)->when($type && $class === 'requisito', fn ($q) => $q->where('type', $type))
                ->whereNull('item_id')->where('alias', $key)->pluck('alias_hash')->all();
        if (! $hashes) {
            $hashes = [RequirementExtractor::aliasHash($class, $class === 'funcion' ? 'funcion' : (string) $type, $key)];
        }

        [$from, $to] = CareerRankingFacts::range($year, $period);
        $rows = [];
        foreach (array_chunk($hashes, 1000) as $chunk) {
            $q = DB::table('job_offer_requirements as r')
                ->join('job_offer_extractions as e', 'e.job_offer_id', '=', 'r.job_offer_id')
                ->join('job_offers as o', 'o.id', '=', 'r.job_offer_id')
                ->whereIn('r.alias_hash', $chunk)->where('r.class', $class)
                ->whereBetween('o.published_at', [$from, $to])
                ->where('e.sufficient', 1)->where('e.prompt_version', RequirementExtractor::VERSION);
            \App\Services\Indicators\IndicatorScope::offers($q, 'o');
            if ($roleIds) {
                $q->whereIn('e.role_id', $roleIds);
            }
            foreach ($q->get(['r.job_offer_id', 'r.text', 'r.required', 'o.country', 'o.source', 'o.published_at']) as $r) {
                if ($scope !== 'todos' && RequirementSample::scope($r->country) !== $scope) {
                    continue;
                }
                $id = (int) $r->job_offer_id;
                // Una vez por oferta: obligatorio si alguna de sus frases lo es
                if (! isset($rows[$id]) || ($r->required !== null && (bool) $r->required && ! $rows[$id]['required'])) {
                    $rows[$id] = ['id' => $id, 'text' => $r->text, 'required' => $r->required === null ? true : (bool) $r->required,
                        'country' => $r->country, 'source' => $r->source, 'published_at' => $r->published_at];
                }
            }
        }
        if (! $rows && ! $item) {
            return null;
        }
        usort($rows, fn ($a, $b) => strcmp((string) $b['published_at'], (string) $a['published_at']));

        $count = fn (string $field) => collect($rows)->countBy($field)->sortDesc()->take(8)->map(fn ($n, $k) => ['key' => (string) $k, 'n' => $n])->values()->all();
        $variants = collect($rows)->countBy('text')->sortDesc()->take(15)->map(fn ($n, $k) => ['text' => (string) $k, 'n' => $n])->values()->all();
        $byScope = ['pe' => 0, 'latam' => 0, 'resto' => 0];
        foreach ($rows as $r) {
            $byScope[RequirementSample::scope($r['country'])]++;
        }

        $total = count($rows);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $slice = array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE);
        $offers = DB::table('job_offers')->whereIn('id', array_column($slice, 'id'))->get(['id', 'title', 'company', 'url', 'description', 'requirements', 'functions'])->keyBy('id');
        $examples = [];
        foreach ($slice as $r) {
            $o = $offers[$r['id']] ?? null;
            if (! $o) {
                continue;
            }
            $text = RequirementExtractor::inputText($o->description, $o->requirements, $o->functions);
            $examples[] = ['id' => $r['id'], 'title' => $o->title, 'company' => $o->company, 'country' => $r['country'], 'source' => $r['source'],
                'url' => $o->url, 'published_at' => substr((string) $r['published_at'], 0, 10), 'required' => $r['required'], 'phrase' => $r['text'],
                'fragment' => self::fragment($text, array_merge([$r['text']], array_column($variants, 'text')))];
        }

        return [
            'class' => $class,
            'item_id' => $item?->id,
            'name' => $item->name ?? $key,
            'type' => $item->type ?? $type,
            'family' => $item->family ?? null,
            'status' => $item->status ?? null,
            'coverage' => $item ? (RequirementCoverage::of([(int) $item->id])[(int) $item->id] ?? null) : null,
            'aliases' => $item ? (int) DB::table(RequirementCatalog::ALIASES)->where('item_id', $item->id)->count() : count($hashes),
            'total' => $total,
            'required' => count(array_filter($rows, fn ($r) => $r['required'])),
            'by_scope' => $byScope,
            'by_source' => $count('source'),
            'by_country' => $count('country'),
            'variants' => $variants,
            'examples' => $examples,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    /**
     * Fragmento del aviso alrededor de la frase (o de una variante, o de su palabra más larga): [antes, coincidencia,
     * después]; null si no aparece (la frase la tradujo o resumió la IA).
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    public static function fragment(string $text, array $needles): ?array
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($text, ENT_QUOTES | ENT_HTML5))) ?? '');
        if ($text === '') {
            return null;
        }
        $tries = array_values(array_unique(array_filter(array_map('trim', $needles), fn ($n) => mb_strlen($n) >= 2)));
        $words = [];
        foreach (array_slice($tries, 0, 1) as $n) {
            foreach (preg_split('/[^\p{L}\p{N}+#.]+/u', $n) ?: [] as $w) {
                if (mb_strlen($w) >= 5) {
                    $words[] = $w;
                }
            }
        }
        usort($words, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach (array_merge($tries, $words) as $needle) {
            $pos = mb_stripos($text, $needle);
            if ($pos === false) {
                continue;
            }
            // Palabras cortas (Go, R, C): solo como palabra entera
            if (mb_strlen($needle) <= 3 && ! preg_match('/(^|[^\p{L}\p{N}])' . preg_quote($needle, '/') . '([^\p{L}\p{N}]|$)/iu', $text)) {
                continue;
            }
            $len = mb_strlen($needle);
            $start = max(0, $pos - 140);
            $before = mb_substr($text, $start, $pos - $start);
            $after = mb_substr($text, $pos + $len, 160);

            return [($start > 0 ? '…' : '') . $before, mb_substr($text, $pos, $len), $after . ($pos + $len + 160 < mb_strlen($text) ? '…' : '')];
        }

        return null;
    }

    /** Excel del indicador con los mismos filtros de la página (una hoja por ranking, más la muestra). */
    public static function export(int $year, string $period, string $scope, array $roleIds, string $subject): string
    {
        $d = RequirementFacts::page($year, $period, $scope, $roleIds);
        $types = ['tecnologia' => 'Tecnología / herramienta', 'conocimiento' => 'Conocimiento técnico', 'certificacion' => 'Certificación',
            'blando' => 'Habilidad blanda', 'idioma' => 'Idioma', 'dominio' => 'Sector / dominio', 'otro' => 'Otro'];
        $book = new Spreadsheet;
        $sum = $book->getActiveSheet()->setTitle('Resumen');
        $prev = "{$d['previous']['year']}-{$d['previous']['period']}";
        $lines = [
            ['Requisitos y funciones', ''],
            ['Filtro', $subject],
            ['Semestre', "{$year}-{$period}"],
            ['Ámbito', ['todos' => 'Todos', 'pe' => 'Perú', 'latam' => 'LatAm', 'resto' => 'Resto del mundo'][$scope] ?? $scope],
            ['Ofertas con texto completo', $d['n']],
            ['Vacantes del semestre', $d['vacancies']],
            ['Cobertura (%)', $d['coverage_pct']],
            ['Portales', implode(', ', array_map(fn ($s) => "{$s['key']} {$s['pct']} %", $d['sources']))],
            ['Idiomas del aviso', implode(', ', array_map(fn ($s) => "{$s['key']} {$s['pct']} %", $d['langs']))],
            ["Variación frente a {$prev}", $d['variation'] ? 'sí (columnas "Variación (pp)")' : ($d['variation_reason'] ?? 'no')],
            ['Generado', now()->format('Y-m-d H:i')],
        ];
        $sum->fromArray($lines, null, 'A1');
        $sum->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sum->getColumnDimension('A')->setWidth(32);
        $sum->getColumnDimension('B')->setWidth(110);

        $rankSheet = function (string $title, array $rows, bool $withType) use ($book, $types) {
            $s = $book->createSheet()->setTitle($title);
            $head = array_merge(['#'], $withType ? ['Tipo'] : [], ['Nombre', 'Ofertas', '% del total', '% obligatorio', '% deseable', 'Variación (pp)']);
            $data = [];
            foreach ($rows as $i => $r) {
                $data[] = array_merge([$i + 1], $withType ? [$types[$r['type']] ?? $r['type']] : [], [$r['key'], $r['req'] + $r['des'], $r['pct'], $r['pct_req'], $r['pct_des'], $r['variation']]);
            }
            self::table($s, $head, $data);
        };
        $rankSheet('Técnicos', $d['technical'], true);
        $rankSheet('Habilidades blandas', $d['soft'], false);
        $rankSheet('Idiomas', $d['language_req'], false);
        $rankSheet('Sector y otros', $d['domain'], true);
        $rankSheet('Funciones', $d['functions'], false);

        $p = $book->createSheet()->setTitle('Experiencia y formación');
        $data = [];
        foreach (['Años de experiencia' => $d['experience'], 'Nivel de formación' => $d['education'], 'Área de formación' => $d['education_area'], 'Idioma y nivel' => $d['languages']] as $g => $items) {
            foreach ($items as $it) {
                $data[] = [$g, $it['key'], $it['req'] + $it['des'], $it['pct'], $it['pct_req'], $it['pct_des']];
            }
        }
        self::table($p, ['Grupo', 'Valor', 'Ofertas', '% del total', '% obligatorio', '% deseable'], $data);

        $status = ['cubierto' => 'Cubierto', 'parcial' => 'Parcial', 'no_cubierto' => 'No cubierto'];
        self::table($book->createSheet()->setTitle('Cobertura ISIL'),
            ['#', 'Tipo', 'Nombre', 'Ofertas', '% del total', 'Cobertura', 'Curso (el más cercano si no está cubierto)', 'Carreras', 'Competencia', 'Evidencia del sílabo', 'Motivo'],
            array_map(fn ($i, $c) => [$i + 1, $c['class'] === 'funcion' ? 'Función' : ($types[$c['type']] ?? $c['type']), $c['key'], $c['n'], $c['pct'], $status[$c['status']],
                $c['course'], implode(', ', array_column($c['careers'], 'name')), $c['competency'], $c['evidence'], $c['reason']], array_keys($d['coverage']['items']), $d['coverage']['items']));

        $groups = ['technical' => 'Requisito técnico', 'soft' => 'Habilidad blanda', 'languages' => 'Idioma', 'functions' => 'Función'];
        $data = [];
        foreach ($d['levels']['levels'] as $l) {
            $data[] = [$l['name'], 'Ofertas del nivel', $l['small'] ? 'Muestra pequeña' : '', $l['n'], $l['pct']];
            foreach ($groups as $g => $label) {
                foreach ($l[$g] as $r) {
                    $data[] = [$l['name'], $label, $r['key'], $r['n'], $r['pct']];
                }
            }
        }
        self::table($book->createSheet()->setTitle('Perfil por nivel'), ['Nivel', 'Grupo', 'Nombre', 'Ofertas', '% del nivel'], $data);

        $book->setActiveSheetIndex(0);
        $dir = storage_path('app/requirements/exports');
        @mkdir($dir, 0775, true);
        $path = $dir . '/requisitos_' . uniqid() . '.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    private static function table($s, array $head, array $rows): void
    {
        $s->fromArray($head, null, 'A1');
        if ($rows) {
            $s->fromArray($rows, null, 'A2', true);
        }
        $last = chr(ord('A') + count($head) - 1);
        $s->getStyle("A1:{$last}1")->getFont()->setBold(true);
        $s->getStyle("A1:{$last}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DBEAFE');
        foreach (range('A', $last) as $c) {
            $s->getColumnDimension($c)->setAutoSize(true);
        }
        $s->freezePane('A2');
    }
}
