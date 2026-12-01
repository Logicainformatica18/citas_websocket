<?php

namespace App\Services\JobRoles;

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Excel de revisión del catálogo de roles: se descarga, el área usuaria lo revisa (listas desplegables para tipo,
 * carreras y estado) y se vuelve a cargar. La carga solo compara y muestra los cambios; se aplican con
 * RoleCatalog::apply() después de confirmar.
 */
class RoleCatalogExcel
{
    /** Columnas de la hoja "Roles": clave => [encabezado, ancho, editable] */
    private const COLS = [
        'id' => ['ID', 7, false],
        'name' => ['Rol', 38, true],
        'family' => ['Familia', 26, true],
        'kind' => ['Tipo', 22, true],
        'career' => ['Carrera principal', 30, true],
        'career2' => ['Carrera secundaria', 30, true],
        'description' => ['Qué hace', 60, true],
        'examples' => ['Títulos de ejemplo (separados por ;)', 60, true],
        'rationale' => ['Por qué esta carrera (propuesta)', 60, false],
        'status' => ['Estado', 14, true],
        'review_note' => ['Comentario del revisor', 40, true],
        'reviewed_by' => ['Revisado por', 22, false],
        'reviewed_at' => ['Fecha de revisión', 17, false],
    ];

    private const SHEET = 'Roles';

    public static function export(string $path): void
    {
        $careers = RoleCatalog::careers();
        $book = new Spreadsheet();

        // 1. Instrucciones
        $ins = $book->getActiveSheet()->setTitle('Instrucciones');
        $lines = [
            'Catálogo de roles del mercado TI — revisión',
            '',
            'Cada fila de la hoja "Roles" es un rol que pide el mercado. La IA asignará cada oferta TI a uno de estos roles; la carrera principal decide en qué carrera ISIL aparece el rol en el indicador "Hallazgos por rol".',
            '',
            'Cómo revisar:',
            '1. En la hoja "Roles" cambia lo que haga falta en las columnas blancas. Las grises son solo de lectura.',
            '2. Tipo: "Con carrera ISIL" (tiene carrera principal), "Oportunidad emergente" (ninguna carrera ISIL lo cubre: no lleva carrera principal) o "Transversal" (lo ejerce cualquier perfil TI, como instructor o practicante sin especialidad: no cuenta como emergente).',
            '3. Carrera principal y secundaria: elígelas de la lista. La secundaria es opcional. En un rol emergente, la secundaria indica la carrera más cercana.',
            '4. Estado: "Aprobado" si el rol está bien; "Rechazado" si sobra (no se borra: queda inactivo); deja "Propuesto" si aún no lo revisas.',
            '5. Para agregar un rol, escribe una fila nueva al final con el ID vacío.',
            '6. Para unir dos roles, rechaza uno y explica en "Comentario del revisor" con cuál se une.',
            '7. Guarda el archivo y cárgalo en el módulo "Clasificación con IA" > "Catálogo de roles" > "Cargar Excel revisado". Verás los cambios antes de aplicarlos.',
            '',
            'La hoja "Carreras y competencias" muestra las competencias de cada malla, como referencia para elegir la carrera.',
            'Generado el ' . now()->setTimezone('America/Lima')->format('d/m/Y H:i') . '.',
        ];
        foreach ($lines as $i => $line) {
            $ins->setCellValue('A' . ($i + 1), $line);
        }
        $ins->getColumnDimension('A')->setWidth(140);
        $ins->getStyle('A1:A' . count($lines))->getAlignment()->setWrapText(true);
        $ins->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        // 2. Listas (oculta) para los desplegables
        $lists = $book->createSheet()->setTitle('Listas');
        $c = 1;
        foreach ($careers as $name) {
            $lists->setCellValue('A' . $c++, $name);
        }
        foreach (array_values(RoleCatalog::KINDS) as $i => $label) {
            $lists->setCellValue('B' . ($i + 1), $label);
        }
        foreach (array_values(RoleCatalog::STATUSES) as $i => $label) {
            $lists->setCellValue('C' . ($i + 1), $label);
        }
        $lists->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        // 3. Roles
        $sheet = $book->createSheet()->setTitle(self::SHEET);
        $col = 1;
        foreach (self::COLS as [$header, $width]) {
            $letter = self::letter($col++);
            $sheet->setCellValue("{$letter}1", $header);
            $sheet->getColumnDimension($letter)->setWidth($width);
        }
        $last = self::letter(count(self::COLS));
        $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle("A1:{$last}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F766E');
        $sheet->freezePane('C2');
        $rows = RoleCatalog::rows();
        $r = 2;
        foreach ($rows as $row) {
            $values = [
                'id' => $row['id'], 'name' => $row['name'], 'family' => $row['family'], 'kind' => $row['kind_label'],
                'career' => $row['career'], 'career2' => $row['career2'], 'description' => $row['description'],
                'examples' => $row['examples'], 'rationale' => $row['rationale'], 'status' => $row['status_label'],
                'review_note' => $row['review_note'], 'reviewed_by' => $row['reviewed_by'], 'reviewed_at' => $row['reviewed_at'],
            ];
            $col = 1;
            foreach (array_keys(self::COLS) as $key) {
                $sheet->setCellValue(self::letter($col++) . $r, $values[$key]);
            }
            $r++;
        }
        $end = max($r + 200, 300);   // filas libres para roles nuevos, con los mismos desplegables
        $sheet->getStyle("A2:{$last}{$end}")->getAlignment()->setWrapText(true)->setVertical('top');
        $col = 1;
        foreach (self::COLS as $key => [, , $editable]) {
            $letter = self::letter($col++);
            if (! $editable) {
                $sheet->getStyle("{$letter}2:{$letter}{$end}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EEF2F4');
            }
            $source = match ($key) {
                'kind' => '=Listas!$B$1:$B$' . count(RoleCatalog::KINDS),
                'career', 'career2' => '=Listas!$A$1:$A$' . max(1, count($careers)),
                'status' => '=Listas!$C$1:$C$' . count(RoleCatalog::STATUSES),
                default => null,
            };
            if ($source !== null) {
                $v = new DataValidation();
                $v->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)
                    ->setShowErrorMessage(true)->setErrorTitle('Valor no válido')->setError('Elige un valor de la lista.')
                    ->setFormula1($source);
                $sheet->setDataValidation("{$letter}2:{$letter}{$end}", $v);
            }
        }
        $sheet->setAutoFilter("A1:{$last}" . max(2, $r - 1));

        // 4. Carreras y competencias (referencia)
        $ref = $book->createSheet()->setTitle('Carreras y competencias');
        $ref->fromArray(['Carrera', 'Código', 'Competencia', 'Descripción'], null, 'A1');
        $ref->getStyle('A1:D1')->getFont()->setBold(true);
        $comp = DB::table('competencies as c')->join('careers as k', 'k.id', '=', 'c.career_id')
            ->orderBy('k.name')->orderBy('c.id')->get(['k.name as career', 'c.code', 'c.name', 'c.description_es']);
        $i = 2;
        foreach ($comp as $x) {
            $ref->fromArray([$x->career, $x->code, $x->name, $x->description_es], null, "A{$i}");
            $i++;
        }
        foreach (['A' => 34, 'B' => 8, 'C' => 50, 'D' => 90] as $l => $w) {
            $ref->getColumnDimension($l)->setWidth($w);
        }

        $book->setActiveSheetIndex($book->getIndex($sheet));
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
    }

    /**
     * Lee la hoja "Roles" de un Excel revisado y traduce las etiquetas a valores (tipo, estado, ids de carrera).
     * Una carrera escrita que no está en la lista queda como false (error al comparar).
     *
     * @return array<int, array>
     */
    public static function parse(string $path): array
    {
        $book = IOFactory::createReaderForFile($path)->setReadDataOnly(true)->load($path);
        $sheet = $book->getSheetByName(self::SHEET);
        if ($sheet === null) {
            throw new \RuntimeException('El archivo no tiene la hoja "Roles". Descarga el Excel desde el módulo y revísalo sobre ese archivo.');
        }
        $data = $sheet->toArray(null, true, false, false);
        $book->disconnectWorksheets();
        $headers = array_map(fn ($h) => trim((string) $h), array_shift($data) ?? []);
        $pos = [];
        foreach (self::COLS as $key => [$header]) {
            $idx = array_search($header, $headers, true);
            if ($idx === false && in_array($key, ['id', 'name', 'family', 'kind', 'career', 'career2', 'status'], true)) {
                throw new \RuntimeException("Falta la columna \"{$header}\". No cambies los encabezados del Excel.");
            }
            $pos[$key] = $idx === false ? null : $idx;
        }

        $careerIds = [];
        foreach (RoleCatalog::careers() as $id => $name) {
            $careerIds[self::norm($name)] = (int) $id;
        }
        $kinds = array_change_key_case(array_flip(array_map([self::class, 'norm'], RoleCatalog::KINDS)));
        $statuses = array_change_key_case(array_flip(array_map([self::class, 'norm'], RoleCatalog::STATUSES)));

        $rows = [];
        foreach ($data as $i => $line) {
            $get = fn (string $k) => $pos[$k] === null ? null : (is_string($line[$pos[$k]] ?? null) ? trim($line[$pos[$k]]) : ($line[$pos[$k]] ?? null));
            if (($get('id') === null || $get('id') === '') && ($get('name') === null || $get('name') === '')) {
                continue;   // fila vacía
            }
            $career = fn (?string $v) => ($v === null || $v === '') ? null : ($careerIds[self::norm($v)] ?? false);
            $rows[] = [
                'row' => $i + 2,
                'id' => is_numeric($get('id')) ? (int) $get('id') : null,
                'name' => (string) $get('name'),
                'family' => (string) $get('family'),
                'kind' => $kinds[self::norm((string) $get('kind'))] ?? (string) $get('kind'),
                'career_id' => $career($get('career')),
                'career2_id' => $career($get('career2')),
                'description' => self::nullIfEmpty($get('description')),
                'examples' => self::nullIfEmpty($get('examples')),
                'status' => $statuses[self::norm((string) $get('status'))] ?? ((string) $get('status') === '' ? 'propuesto' : (string) $get('status')),
                'review_note' => self::nullIfEmpty($get('review_note')),
            ];
        }

        return $rows;
    }

    private static function nullIfEmpty($v): ?string
    {
        return $v === null || trim((string) $v) === '' ? null : trim((string) $v);
    }

    private static function norm(string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s) ?? $s));
    }

    private static function letter(int $n): string
    {
        return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($n);
    }
}
