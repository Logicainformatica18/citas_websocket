<?php

namespace Tests\Unit;

use App\Http\Controllers\Dashboard\RequirementFindingsController;
use App\Services\JobRoles\IsilCourses;
use App\Services\Requirements\RequirementCatalog;
use App\Services\Requirements\RequirementCoverage;
use App\Services\Requirements\RequirementLevels;
use App\Services\Requirements\SyllabusPassages;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use ReflectionClass;
use RuntimeException;
use Tests\TestCase;

/** Cobertura de ISIL (reglas, evidencia y traslado entre entornos) y perfil por nivel. La IA está simulada. */
class RequirementCoverageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.openai.key' => 'prueba']);
        Schema::create('careers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug');
            $t->boolean('active')->default(true);
        });
        Schema::create('courses', function (Blueprint $t) {
            $t->id();
            $t->string('name');
        });
        Schema::create('career_course', function (Blueprint $t) {
            $t->unsignedBigInteger('career_id');
            $t->unsignedBigInteger('course_id');
        });
        Schema::create('competencies', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('career_id');
            $t->string('name');
        });
        Schema::create('competency_course', function (Blueprint $t) {
            $t->unsignedBigInteger('competency_id');
            $t->unsignedBigInteger('course_id');
        });
        (require base_path('database/migrations/2026_12_09_000001_create_requirement_catalog_tables.php'))->up();
        (require base_path('database/migrations/2026_12_29_000002_create_requirement_coverage_tables.php'))->up();
        RequirementCatalog::forgetItems();

        DB::table('careers')->insert(['id' => 1, 'name' => 'Desarrollo de software', 'slug' => 'software']);
        DB::table('courses')->insert([['id' => 10, 'name' => 'Programacion en Python'], ['id' => 11, 'name' => 'Redes']]);
        DB::table('career_course')->insert([['career_id' => 1, 'course_id' => 10], ['career_id' => 1, 'course_id' => 11]]);
        DB::table('competencies')->insert(['id' => 5, 'career_id' => 1, 'name' => 'Programa soluciones']);
        DB::table('competency_course')->insert(['competency_id' => 5, 'course_id' => 10]);
        $this->courses([
            10 => ['Programación en Python', "Sumilla: El estudiante desarrolla programas en Python para resolver problemas.\nSesión 1: Python, tipos de datos.\nSesión 2: Funciones en Python y control de versiones con GitHub."],
            11 => ['Redes', "Sumilla: El estudiante configura redes de datos.\nSesión 1: Temas de la certificación CCNA. Switching y VLAN."],
        ]);
    }

    protected function tearDown(): void
    {
        $this->courses(null);
        parent::tearDown();
    }

    private function courses(?array $courses): void
    {
        (new ReflectionClass(IsilCourses::class))->setStaticPropertyValue('courses', $courses === null ? null : collect($courses)
            ->map(fn ($c, $id) => ['id' => $id, 'name' => $c[0], 'careers' => [1], 'purpose' => '', 'links' => [], 'text' => $c[1]])->all());
    }

    /** Elemento con todos los fragmentos como candidatos, como lo arma evaluate(). */
    private function element(string $name, string $class = 'requisito', string $type = 'tecnologia'): object
    {
        return (object) ['id' => 1, 'name' => $name, 'class' => $class, 'type' => $type, 'terms' => SyllabusPassages::terms([$name]),
            'shown' => array_keys(app(SyllabusPassages::class)->all())];
    }

    private function passage(int $course, string $zone): int
    {
        foreach (app(SyllabusPassages::class)->all() as $i => $p) {
            if ($p['course'] === $course && $p['zone'] === $zone) {
                return $i + 1;
            }
        }
        $this->fail('sin fragmento');
    }

    public function test_cubierto_exige_contenido_central_y_punto_suelto_es_parcial(): void
    {
        $s = app(RequirementCoverage::class);
        $r = $s->guard($this->element('Python'), ['c' => 'C', 'p' => $this->passage(10, 'proposito'), 'q' => 'desarrolla programas en Python', 'm' => 'x']);
        $this->assertSame(['cubierto', 10, 'proposito'], [$r['status'], $r['course'], $r['zone']]);

        // Git = GitHub = control de versiones, pero aparece una sola vez en el temario
        $r = $s->guard($this->element('Git'), ['c' => 'C', 'p' => $this->passage(10, 'temario'), 'q' => 'control de versiones con GitHub', 'm' => 'x']);
        $this->assertSame('parcial', $r['status']);
        $this->assertTrue($r['named']);
    }

    public function test_un_producto_que_el_silabo_no_nombra_no_queda_cubierto(): void
    {
        $r = app(RequirementCoverage::class)->guard($this->element('Django'), ['c' => 'C', 'p' => $this->passage(10, 'proposito'), 'q' => 'desarrolla programas en Python', 'm' => 'x']);
        $this->assertSame('parcial', $r['status']);
        $this->assertTrue($r['unnamed_product']);
    }

    public function test_certificacion_solo_cubierta_si_el_curso_prepara_para_ella(): void
    {
        $s = app(RequirementCoverage::class);
        $r = $s->guard($this->element('CCNA', 'requisito', 'certificacion'), ['c' => 'C', 'p' => $this->passage(11, 'proposito'), 'q' => 'configura redes de datos', 'm' => 'x']);
        $this->assertSame('parcial', $r['status']);
        $r = $s->guard($this->element('CCNA', 'requisito', 'certificacion'), ['c' => 'C', 'p' => $this->passage(11, 'temario'), 'q' => 'Temas de la certificación CCNA', 'm' => 'x']);
        $this->assertSame('cubierto', $r['status']);
    }

    public function test_sin_cita_literal_no_se_acepta(): void
    {
        $s = app(RequirementCoverage::class);
        foreach (['El curso enseña Python avanzado', ''] as $quote) {
            try {
                $s->guard($this->element('Python'), ['c' => 'P', 'p' => 1, 'q' => $quote, 'm' => 'x']);
                $this->fail('aceptó una cita que no está en el sílabo');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('cita', $e->getMessage());
            }
        }
        // Número de fragmento equivocado, cita verdadera: se corrige el curso
        $r = $s->guard($this->element('Python'), ['c' => 'C', 'p' => $this->passage(11, 'temario'), 'q' => 'desarrolla programas en Python', 'm' => 'x']);
        $this->assertSame(10, $r['course']);
    }

    public function test_evalua_guarda_evidencia_y_la_revision_descarta_otro_tema(): void
    {
        $python = RequirementCatalog::item('requisito', 'tecnologia', null, 'Python');
        $fn = RequirementCatalog::item('funcion', 'funcion', 'Redes', 'Atender reclamos de clientes');
        $this->fakeAi(function (string $user) {
            $out = [];
            preg_match_all('/### Elemento (\d+) \([^)]*\): (.+)\n((?:\d+\. .+\n?)+)/u', $user, $m, PREG_SET_ORDER);
            foreach ($m as [, $n, $name, $list]) {
                $find = $name === 'Python' ? 'desarrolla programas en Python' : 'configura redes de datos';
                $p = collect(explode("\n", trim($list)))->search(fn ($l) => str_contains($l, $find));
                $out[] = ['i' => (int) $n, 'c' => 'C', 'p' => $p + 1, 'q' => $find, 'm' => 'Lo enseña', 's' => []];
            }

            return $out;
        }, 0);

        $r = app(RequirementCoverage::class)->evaluate([$python, $fn]);
        $this->assertSame([], $r['errores']);
        $of = RequirementCoverage::of([$python, $fn]);
        $this->assertSame('cubierto', $of[$python]['status']);
        $this->assertSame('desarrolla programas en Python', $of[$python]['evidence']);
        $this->assertSame('Programa soluciones', $of[$python]['competency']);
        $this->assertSame('Desarrollo de software', $of[$python]['careers'][0]['name']);
        $this->assertSame('no_cubierto', $of[$fn]['status']);      // la cita trata otro tema
        $this->assertNull($of[$fn]['evidence']);
        $this->assertSame(1, DB::table('requirement_item_competency')->count());
        $this->assertEqualsWithDelta($r['usd'], RequirementCoverage::spent(), 0.0001);
    }

    public function test_exporta_y_carga_con_otros_ids_sin_pisar_lo_mas_nuevo(): void
    {
        $python = RequirementCatalog::item('requisito', 'tecnologia', null, 'Python');
        $sap = RequirementCatalog::item('requisito', 'tecnologia', null, 'SAP');
        $row = ['synonyms' => null, 'model' => 'm', 'prompt_version' => 'v1', 'cost_usd' => 0.001, 'evaluated_at' => '2026-12-29 10:00:00'];
        DB::table('requirement_item_coverage')->insert([
            ['item_id' => $python, 'status' => 'cubierto', 'course_id' => 10, 'competency_id' => 5, 'evidence' => 'desarrolla programas', 'evidence_zone' => 'proposito', 'reason' => 'x'] + $row,
            ['item_id' => $sap, 'status' => 'parcial', 'course_id' => 11, 'competency_id' => null, 'evidence' => 'configura redes', 'evidence_zone' => 'proposito', 'reason' => 'x'] + $row,
        ]);
        $file = RequirementCoverage::dump(sys_get_temp_dir() . '/cobertura_' . uniqid() . '.jsonl.gz')['archivo'];

        // Otro entorno: cambian los ids del curso y de la competencia, y falta el curso Redes
        DB::table('requirement_item_coverage')->delete();
        DB::table('courses')->delete();
        DB::table('courses')->insert(['id' => 77, 'name' => 'Programación en Python']);
        DB::table('competencies')->where('id', 5)->update(['id' => 55]);

        $dry = RequirementCoverage::load($file, true);
        $this->assertSame(['cargados' => 1, 'sin_elemento' => 0, 'sin_curso' => 1, 'mas_nuevos_aqui' => 0], $dry);
        $this->assertSame(0, DB::table('requirement_item_coverage')->count());
        RequirementCoverage::load($file, false);
        $c = DB::table('requirement_item_coverage')->first();
        $this->assertSame([$python, 77, 55, 'cubierto'], [(int) $c->item_id, (int) $c->course_id, (int) $c->competency_id, $c->status]);

        DB::table('requirement_item_coverage')->update(['evaluated_at' => '2027-01-15 10:00:00', 'status' => 'parcial']);
        $this->assertSame(1, RequirementCoverage::load($file, false)['mas_nuevos_aqui']);
        $this->assertSame('parcial', DB::table('requirement_item_coverage')->value('status'));
        @unlink($file);
    }

    public function test_nivel_por_anos_y_el_titulo_solo_completa_junior(): void
    {
        $this->assertSame(['junior', 'junior', 'semi_senior', 'semi_senior', 'senior'], array_map(fn ($y) => RequirementLevels::of($y, 'senior'), [0, 2, 3, 5, 6]));
        $this->assertSame('junior', RequirementLevels::of(null, 'practicante'));
        $this->assertSame('no_indica', RequirementLevels::of(null, 'senior'));
        $this->assertSame('no_indica', RequirementLevels::of(null, null));
    }

    public function test_perfil_por_nivel_muestra_pequena_y_peso_de_peru(): void
    {
        $base = ['0|todos|junior' => 10, '0|pe|junior' => 6, '0|todos|senior' => 40, '0|pe|senior' => 1, '0|todos|no_indica' => 50];
        RequirementLevels::save(2026, 's2', $base, ['0|todos|junior|requisito|tecnologia' => ['tPython' => 5]], fn ($k) => [null, substr($k, 1)]);
        $d = RequirementLevels::page(2026, 's2', 'todos', []);
        $levels = collect($d['levels'])->keyBy('key');
        $this->assertSame(['junior', 'semi_senior', 'senior', 'no_indica'], $levels->keys()->all());
        $this->assertTrue($levels['junior']['small']);
        $this->assertFalse($levels['senior']['small']);
        $this->assertSame(50, $levels['no_indica']['n']);
        $this->assertSame(['Python', 50.0], [$levels['junior']['technical'][0]['key'], $levels['junior']['technical'][0]['pct']]);
        $this->assertSame(['junior' => 60.0, 'total' => 7.0], $d['peru']);
        $this->assertNull(RequirementLevels::page(2026, 's2', 'pe', [])['peru']);
    }

    public function test_la_carrera_suma_roles_principales_y_secundarios(): void
    {
        $m = new \ReflectionMethod(RequirementFindingsController::class, 'roleFilter');
        $roles = [['id' => 1, 'slug' => 'a', 'name' => 'A', 'career_id' => 3, 'career2_id' => null], ['id' => 2, 'slug' => 'b', 'name' => 'B', 'career_id' => 4, 'career2_id' => 3],
            ['id' => 3, 'slug' => 'c', 'name' => 'C', 'career_id' => 4, 'career2_id' => null]];
        $args = array_map(fn ($p) => match ($p->getName()) {
            'roles' => $roles, 'career' => 3, default => '',
        }, $m->getParameters());
        $this->assertStringContainsString('[1,2]', json_encode($m->invoke($m->isStatic() ? null : app(RequirementFindingsController::class), ...$args)));
    }

    /** IA simulada: clasificador según $answer, revisión con un valor fijo y vectores iguales. */
    private function fakeAi(callable $answer, int $review): void
    {
        Http::fake(function (Request $r) use ($answer, $review) {
            if (str_contains($r->url(), 'embeddings')) {
                return Http::response(['data' => array_map(fn () => ['embedding' => [1.0, 0.0]], $r['input']), 'usage' => ['total_tokens' => 10]]);
            }
            $user = $r['messages'][1]['content'];
            $rows = str_contains($user, '### Elemento') ? $answer($user) : array_map(fn ($l) => ['i' => (int) $l, 'v' => $review], explode("\n", $user));

            return Http::response(['choices' => [['message' => ['content' => json_encode(['r' => $rows])]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20]]);
        });
    }
}
