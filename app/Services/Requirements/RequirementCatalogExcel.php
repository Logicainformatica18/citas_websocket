<?php

namespace App\Services\Requirements;

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * Excel de revisión del catálogo de "Requisitos y funciones" para I+D (RequirementCatalog).
 *
 * Hojas: Instrucciones · Requisitos (un elemento por fila) · Funciones (por familia) · Variantes (frases de requisito
 * y las funciones pedidas en 2 o más ofertas, con su elemento). Se editan las columnas blancas:
 *   - Nombre (si queda igual al de otro elemento del mismo tipo o familia, se fusionan), Estado y Comentario;
 *   - en Variantes: "Mover a ID" (otro elemento) o "Mover a nombre nuevo" (crea el elemento).
 * import() compara y, sin --dry-run, aplica. Nada se borra: un elemento fusionado o que sobra queda "descartado".
 */
final class RequirementCatalogExcel
{
    private const STATUS = ['propuesto', 'aprobado', 'descartado'];
    private const FILL_RO = 'F1F5F9';

    public static function export(?string $path = null): string
    {
        self::memory();
        $path ??= storage_path('app/requirements/catalog/catalogo_requisitos_' . now()->format('Ymd_His') . '.xlsx');
        @mkdir(dirname($path), 0775, true);
        $book = new Spreadsheet;
        $ins = $book->getActiveSheet()->setTitle('Instrucciones');
        $lines = [
            'Catálogo de "Requisitos y funciones": revisión de I+D',
            '',
            'La IA agrupó las frases que piden las ofertas (requisitos) y lo que hará la persona (funciones). Cada fila de "Requisitos" y "Funciones" es un elemento del catálogo; "Variantes" muestra las frases que forman cada uno.',
            '',
            'Cómo revisar (solo las columnas blancas; las grises son de lectura):',
            '1. Nombre: corrígelo si hace falta. Si escribes exactamente el nombre de otro elemento del mismo tipo (o de la misma familia, en funciones), los dos se fusionan.',
            '2. Estado: "aprobado" si está bien; "descartado" si no es un requisito o función real (deja de contar en el indicador; no se borra); "propuesto" si aún no lo revisas.',
            '3. Comentario: lo que quieras anotar.',
            '4. Variantes: si una frase está en el elemento equivocado, escribe en "Mover a ID" el ID del elemento correcto (de la hoja Requisitos o Funciones), o un nombre en "Mover a nombre nuevo" para crear un elemento.',
            '5. Guarda y carga el archivo en Indicadores > Requisitos y funciones > Catálogo > "Cargar Excel revisado". Verás los cambios antes de aplicarlos.',
            '',
            'Generado: ' . now()->format('Y-m-d H:i'),
        ];
        foreach ($lines as $i => $l) {
            $ins->setCellValue('A' . ($i + 1), $l);
        }
        $ins->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $ins->getColumnDimension('A')->setWidth(150);

        $stats = DB::table(RequirementCatalog::ALIASES)->whereNotNull('item_id')->groupBy('item_id')
            ->selectRaw('item_id, COUNT(*) n, SUM(offers) o')->get()->keyBy('item_id');
        $examples = [];
        foreach (DB::table(RequirementCatalog::ALIASES)->whereNotNull('item_id')->orderByDesc('offers')->get(['item_id', 'alias']) as $a) {
            if (count($examples[$a->item_id] ?? []) < 6) {
                $examples[$a->item_id][] = $a->alias;
            }
        }
        $items = DB::table(RequirementCatalog::ITEMS)->get()->sortByDesc(fn ($i) => (int) ($stats[$i->id]->o ?? 0));

        $req = $book->createSheet()->setTitle('Requisitos');
        $head = ['ID', 'Tipo', 'Nombre', 'Estado', 'Ofertas', 'Variantes', 'Variantes más pedidas', 'Comentario', 'Revisado por', 'Fecha'];
        $rows = [];
        foreach ($items->where('class', 'requisito') as $i) {
            $rows[] = [$i->id, RequirementCatalog::TYPE_LABELS[$i->type] ?? $i->type, $i->name, $i->status, (int) ($stats[$i->id]->o ?? 0),
                (int) ($stats[$i->id]->n ?? 0), implode(' | ', $examples[$i->id] ?? []), $i->review_note, $i->reviewed_by, $i->reviewed_at];
        }
        self::sheet($req, $head, $rows, ['A' => 8, 'B' => 22, 'C' => 40, 'D' => 13, 'E' => 9, 'F' => 10, 'G' => 80, 'H' => 40, 'I' => 18, 'J' => 17], ['C', 'D', 'H']);

        $fun = $book->createSheet()->setTitle('Funciones');
        $head = ['ID', 'Familia', 'Nombre', 'Estado', 'Ofertas', 'Frases', 'Ejemplos', 'Comentario', 'Revisado por', 'Fecha'];
        $rows = [];
        foreach ($items->where('class', 'funcion')->sortBy([['family', 'asc']]) as $i) {
            $rows[] = [$i->id, $i->family, $i->name, $i->status, (int) ($stats[$i->id]->o ?? 0), (int) ($stats[$i->id]->n ?? 0),
                implode(' | ', array_slice($examples[$i->id] ?? [], 0, 4)), $i->review_note, $i->reviewed_by, $i->reviewed_at];
        }
        self::sheet($fun, $head, $rows, ['A' => 8, 'B' => 30, 'C' => 50, 'D' => 13, 'E' => 9, 'F' => 9, 'G' => 100, 'H' => 40, 'I' => 18, 'J' => 17], ['C', 'D', 'H']);

        $var = $book->createSheet()->setTitle('Variantes');
        $head = ['Clave', 'Clase', 'Tipo o familia', 'Frase', 'Ofertas', 'ID elemento', 'Elemento', 'Mover a ID', 'Mover a nombre nuevo'];
        $names = $items->pluck('name', 'id');
        $rows = [];
        foreach (DB::table(RequirementCatalog::ALIASES)->where(fn ($q) => $q->where('class', 'requisito')->orWhere('offers', '>=', 2))
            ->orderBy('class')->orderBy('type')->orderByDesc('offers')->cursor() as $a) {
            $rows[] = [$a->alias_hash, $a->class, $a->class === 'funcion' ? $a->family : (RequirementCatalog::TYPE_LABELS[$a->type] ?? $a->type),
                $a->alias, (int) $a->offers, $a->item_id, $a->item_id ? ($names[$a->item_id] ?? '') : '', null, null];
        }
        self::sheet($var, $head, $rows, ['A' => 12, 'B' => 10, 'C' => 26, 'D' => 60, 'E' => 9, 'F' => 11, 'G' => 40, 'H' => 12, 'I' => 40], ['H', 'I']);

        $book->setActiveSheetIndex(1);
        (new Xlsx($book))->save($path);

        return $path;
    }

    /** Con ≈ 30 000 filas el Excel necesita unos 320 MB: más que los 128 MB habituales de PHP. Nunca baja un límite mayor. */
    private static function memory(): void
    {
        $limit = ini_get('memory_limit');
        if ($limit !== '-1' && ini_parse_quantity($limit) < 1024 ** 3) {
            ini_set('memory_limit', '1024M');
        }
    }

    /** Escribe una hoja: encabezado, filas, anchos, columnas editables en blanco (el resto gris) y lista de estados. */
    private static function sheet(Worksheet $s, array $head, array $rows, array $widths, array $editable): void
    {
        $s->fromArray($head, null, 'A1');
        if ($rows) {
            $s->fromArray($rows, null, 'A2', true);
        }
        $last = count($rows) + 1;
        $lastCol = chr(ord('A') + count($head) - 1);
        $s->getStyle("A1:{$lastCol}1")->getFont()->setBold(true);
        $s->getStyle("A1:{$lastCol}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DBEAFE');
        foreach ($widths as $c => $w) {
            $s->getColumnDimension($c)->setWidth($w);
            if (! in_array($c, $editable, true) && $last > 1) {
                $s->getStyle("{$c}2:{$c}{$last}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::FILL_RO);
            }
        }
        if (in_array('D', $editable, true) && $s->getCell('D1')->getValue() === 'Estado' && $last > 1) {
            $v = new DataValidation;
            $v->setType(DataValidation::TYPE_LIST)->setAllowBlank(false)->setShowDropDown(true)->setFormula1('"' . implode(',', self::STATUS) . '"');
            $s->setDataValidation("D2:D{$last}", $v);
        }
        $s->freezePane('B2');
        $s->setAutoFilter("A1:{$lastCol}{$last}");
    }

    /**
     * Compara el Excel con la base y, si $dryRun es false, aplica.
     *
     * @return array{summary: array<string, int>, changes: list<string>, errors: list<string>}
     */
    public static function import(string $path, bool $dryRun = true, ?string $by = null): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("No existe el archivo {$path}");
        }
        self::memory();
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);
        $sum = ['renombrados' => 0, 'fusionados' => 0, 'estado' => 0, 'comentarios' => 0, 'variantes_movidas' => 0, 'elementos_nuevos' => 0];
        $changes = [];
        $errors = [];
        $items = DB::table(RequirementCatalog::ITEMS)->get()->keyBy('id');
        $ops = [];   // closures que aplican

        foreach (['Requisitos', 'Funciones'] as $sheetName) {
            $s = $book->getSheetByName($sheetName);
            if (! $s) {
                $errors[] = "Falta la hoja {$sheetName}";

                continue;
            }
            foreach ($s->toArray(null, false, false, false) as $n => $r) {
                if ($n === 0 || ! is_numeric($r[0] ?? null)) {
                    continue;
                }
                $id = (int) $r[0];
                $item = $items[$id] ?? null;
                if (! $item) {
                    $errors[] = "{$sheetName} fila " . ($n + 1) . ": no existe el elemento {$id}";

                    continue;
                }
                $name = trim((string) ($r[2] ?? ''));
                $status = mb_strtolower(trim((string) ($r[3] ?? '')));
                $note = trim((string) ($r[7] ?? '')) ?: null;
                $upd = [];
                if ($name !== '' && $name !== $item->name) {
                    // ¿Otro elemento del mismo ámbito con ese nombre? Se fusionan
                    $twin = $items->first(fn ($o) => $o->id !== $item->id && $o->class === $item->class && $o->status !== 'descartado'
                        && ($item->class === 'funcion' ? $o->family === $item->family : $o->type === $item->type)
                        && RequirementCatalog::key($o->name) === RequirementCatalog::key($name));
                    if ($twin) {
                        $sum['fusionados']++;
                        $changes[] = "Fusionar #{$id} «{$item->name}» en #{$twin->id} «{$twin->name}»";
                        $ops[] = function () use ($id, $twin, $by) {
                            DB::table(RequirementCatalog::ALIASES)->where('item_id', $id)->update(['item_id' => $twin->id, 'origin' => 'manual', 'updated_at' => now()]);
                            DB::table(RequirementCatalog::ITEMS)->where('id', $id)->update(['status' => 'descartado', 'review_note' => "Fusionado en #{$twin->id}",
                                'reviewed_by' => $by, 'reviewed_at' => now(), 'updated_at' => now()]);
                        };

                        continue;
                    }
                    $upd['name'] = mb_substr($name, 0, 200);
                    $sum['renombrados']++;
                    $changes[] = "Renombrar #{$id} «{$item->name}» → «{$name}»";
                }
                if ($status !== '' && $status !== $item->status) {
                    if (! in_array($status, self::STATUS, true)) {
                        $errors[] = "{$sheetName} fila " . ($n + 1) . ": estado no válido «{$status}»";
                    } else {
                        $upd['status'] = $status;
                        $sum['estado']++;
                        $changes[] = "Estado #{$id} «{$item->name}»: {$item->status} → {$status}";
                    }
                }
                if ($note !== $item->review_note && ! ($note === null && $item->review_note === null)) {
                    $upd['review_note'] = $note === null ? null : mb_substr($note, 0, 500);
                    $sum['comentarios']++;
                }
                if ($upd) {
                    $upd += ['reviewed_by' => $by, 'reviewed_at' => now(), 'updated_at' => now()];
                    $ops[] = fn () => DB::table(RequirementCatalog::ITEMS)->where('id', $id)->update($upd);
                }
            }
        }

        if ($s = $book->getSheetByName('Variantes')) {
            $aliases = null;
            foreach ($s->toArray(null, false, false, false) as $n => $r) {
                $to = trim((string) ($r[7] ?? ''));
                $newName = trim((string) ($r[8] ?? ''));
                if ($n === 0 || ($to === '' && $newName === '')) {
                    continue;
                }
                $aliases ??= DB::table(RequirementCatalog::ALIASES)->get(['alias_hash', 'alias', 'class', 'type', 'family', 'item_id'])->keyBy('alias_hash');
                $a = $aliases[(string) $r[0]] ?? null;
                if (! $a) {
                    $errors[] = 'Variantes fila ' . ($n + 1) . ': frase no encontrada';

                    continue;
                }
                if ($to !== '') {
                    $target = is_numeric($to) ? ($items[(int) $to] ?? null) : null;
                    if (! $target || $target->class !== $a->class) {
                        $errors[] = 'Variantes fila ' . ($n + 1) . ": «{$to}» no es un elemento de " . ($a->class === 'funcion' ? 'funciones' : 'requisitos');

                        continue;
                    }
                    if ((int) $a->item_id === (int) $target->id) {
                        continue;
                    }
                    $changes[] = "Mover «{$a->alias}» → #{$target->id} «{$target->name}»";
                    $ops[] = fn () => DB::table(RequirementCatalog::ALIASES)->where('alias_hash', $a->alias_hash)->update(['item_id' => $target->id, 'origin' => 'manual', 'updated_at' => now()]);
                } else {
                    $changes[] = "Mover «{$a->alias}» → nuevo elemento «{$newName}»";
                    $sum['elementos_nuevos']++;
                    $ops[] = function () use ($a, $newName) {
                        $id = RequirementCatalog::item($a->class, $a->class === 'funcion' ? 'funcion' : $a->type, $a->family, $newName, 'aprobado');
                        DB::table(RequirementCatalog::ALIASES)->where('alias_hash', $a->alias_hash)->update(['item_id' => $id, 'origin' => 'manual', 'updated_at' => now()]);
                    };
                }
                $sum['variantes_movidas']++;
            }
        }

        if (! $dryRun && $ops) {
            DB::transaction(function () use ($ops) {
                RequirementCatalog::forgetItems();
                foreach ($ops as $op) {
                    $op();
                }
            });
        }

        return ['summary' => $sum, 'changes' => $changes, 'errors' => $errors];
    }
}
