<?php

namespace Tests\Unit;

use App\Services\Indicators\Facts\RequirementFacts;
use App\Services\Requirements\RequirementCatalog;
use App\Services\Requirements\RequirementCatalogExcel;
use App\Services\Requirements\RequirementDetail;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Catálogo de "Requisitos y funciones": clave de sinónimos, asignación sin IA, Excel de I+D y comparabilidad. */
class RequirementCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_09_000001_create_requirement_catalog_tables.php'))->up();
        RequirementCatalog::forgetItems();
    }

    public function test_clave_une_orden_mayusculas_tildes_y_puntuacion(): void
    {
        $this->assertSame(RequirementCatalog::key('APIs REST'), RequirementCatalog::key('REST APIs'));
        $this->assertSame(RequirementCatalog::key('Comunicación'), RequirementCatalog::key('comunicacion.'));
        $this->assertSame('c#', RequirementCatalog::key('C#'));
        $this->assertNotSame(RequirementCatalog::key('Java'), RequirementCatalog::key('JavaScript'));
    }

    public function test_asignacion_sin_ia_por_clave_y_por_idioma(): void
    {
        $id = RequirementCatalog::item('requisito', 'conocimiento', null, 'APIs REST');
        $this->assertSame($id, RequirementCatalog::item('requisito', 'conocimiento', null, 'REST APIs'));   // no duplica
        $this->insertAlias('a1', 'REST APIs', 'requisito', 'conocimiento');
        $this->insertAlias('a2', 'Inglés', 'requisito', 'idioma');
        $this->insertAlias('a3', 'APIs REST', 'requisito', 'tecnologia');   // otro tipo: no se mezcla

        $this->assertSame(2, RequirementCatalog::autoAssign());
        $this->assertSame($id, (int) DB::table('requirement_item_aliases')->where('alias_hash', 'a1')->value('item_id'));
        $this->assertNotNull(DB::table('requirement_item_aliases')->where('alias_hash', 'a2')->value('item_id'));
        $this->assertNull(DB::table('requirement_item_aliases')->where('alias_hash', 'a3')->value('item_id'));
    }

    public function test_codigos_de_funciones_uno_por_frase_y_solo_validos(): void
    {
        $rows = json_decode('{"0":2,"1":0,"2":"3","3":9,"7":1,"x":1}', true);   // 9 no existe, 7 no es una frase
        $this->assertSame([0 => 2, 1 => 0, 2 => 3], RequirementCatalog::codes($rows, 4, 3));
        $this->assertSame([], RequirementCatalog::codes([[5, 0, 44], [15, 1, 18]], 4, 3));   // formato anterior: se ignora
    }

    public function test_quitar_vacios_conserva_las_funciones_propuestas(): void
    {
        $empty = RequirementCatalog::item('requisito', 'tecnologia', null, 'Sin variantes');
        $fn = RequirementCatalog::item('funcion', 'funcion', 'Datos e IA', 'Diseñar modelos de datos');
        $this->assertSame(1, RequirementCatalog::dropEmptyItems());
        $this->assertFalse(DB::table('requirement_items')->where('id', $empty)->exists());
        $this->assertTrue(DB::table('requirement_items')->where('id', $fn)->exists());   // esperan la recogida del lote
    }

    public function test_parecido_no_confunde_siglas_ni_genericos(): void
    {
        $this->assertSame(1.0, RequirementCatalog::similar('Certificación PMP', 'PMP'));
        $this->assertGreaterThanOrEqual(0.75, RequirementCatalog::similar('Go', 'Golang'));
        $this->assertLessThan(0.6, RequirementCatalog::similar('CCNA', 'CCNP'));
        $this->assertLessThan(0.6, RequirementCatalog::similar('Java', 'JavaScript'));
        $this->assertLessThan(0.75, RequirementCatalog::similar('Administración de empresas', 'Administración de firewalls'));
    }

    public function test_excel_renombrar_igual_a_otro_fusiona_y_estado_descartado(): void
    {
        $go = RequirementCatalog::item('requisito', 'tecnologia', null, 'Go');
        $golang = RequirementCatalog::item('requisito', 'tecnologia', null, 'Golang');
        $noise = RequirementCatalog::item('requisito', 'tecnologia', null, 'Herramientas varias');
        $this->insertAlias('h1', 'Go', 'requisito', 'tecnologia', $go, 10);
        $this->insertAlias('h2', 'Golang', 'requisito', 'tecnologia', $golang, 3);
        $this->insertAlias('h3', 'Herramientas varias', 'requisito', 'tecnologia', $noise, 1);

        $path = RequirementCatalogExcel::export(sys_get_temp_dir() . '/catalogo_test_' . uniqid() . '.xlsx');
        $book = IOFactory::load($path);
        $sheet = $book->getSheetByName('Requisitos');
        foreach ($sheet->toArray() as $n => $r) {
            if ((int) $r[0] === $golang) {
                $sheet->setCellValue('C' . ($n + 1), 'Go');               // fusionar con Go
            }
            if ((int) $r[0] === $noise) {
                $sheet->setCellValue('D' . ($n + 1), 'descartado');
            }
        }
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        $dry = RequirementCatalogExcel::import($path, true, 'test');
        $this->assertSame(1, $dry['summary']['fusionados']);
        $this->assertSame(1, $dry['summary']['estado']);
        $this->assertSame($golang, (int) DB::table('requirement_item_aliases')->where('alias_hash', 'h2')->value('item_id'));   // simulación: sin cambios

        RequirementCatalogExcel::import($path, false, 'test');
        $this->assertSame($go, (int) DB::table('requirement_item_aliases')->where('alias_hash', 'h2')->value('item_id'));
        $this->assertSame('descartado', DB::table('requirement_items')->where('id', $golang)->value('status'));
        $this->assertSame('descartado', DB::table('requirement_items')->where('id', $noise)->value('status'));
        @unlink($path);
    }

    public function test_variacion_oculta_si_cambian_los_portales(): void
    {
        $mk = fn (array $sources, array $langs) => ['source' => array_map(fn ($n) => [$n, 0], $sources), 'lang' => array_map(fn ($n) => [$n, 0], $langs)];
        $same = RequirementFacts::comparability($mk(['Adzuna' => 60, 'reed' => 40], ['en' => 90, 'es' => 10]), $mk(['Adzuna' => 55, 'reed' => 45], ['en' => 88, 'es' => 12]), '2026-s2', '2026-s1');
        $this->assertTrue($same['comparable']);
        $diff = RequirementFacts::comparability($mk(['Adzuna' => 60, 'reed' => 40], ['en' => 90, 'de' => 10]), $mk(['Arbeitnow' => 80, 'Adzuna' => 20], ['de' => 75, 'en' => 25]), '2026-s2', '2026-s1');
        $this->assertFalse($diff['comparable']);
        $this->assertStringContainsString('portales', $diff['reason']);
        $this->assertStringContainsString('idioma', $diff['reason']);
    }

    public function test_fragmento_del_aviso(): void
    {
        $f = RequirementDetail::fragment('<p>We need solid experience with <b>Kubernetes</b> and Terraform.</p>', ['Kubernetes']);
        $this->assertSame('Kubernetes', $f[1]);
        $this->assertStringContainsString('experience with', $f[0]);
        $this->assertNull(RequirementDetail::fragment('Python developer', ['Golang']));
        // Palabra corta solo entera: "Go" no coincide dentro de "Google"
        $this->assertNull(RequirementDetail::fragment('Experience at Google', ['Go']));
    }

    private function insertAlias(string $hash, string $alias, string $class, string $type, ?int $item = null, int $offers = 1): void
    {
        DB::table('requirement_item_aliases')->insert(['alias_hash' => $hash, 'alias' => $alias, 'class' => $class, 'type' => $type,
            'family' => null, 'item_id' => $item, 'origin' => 'ia', 'offers' => $offers, 'created_at' => now(), 'updated_at' => now()]);
    }
}
