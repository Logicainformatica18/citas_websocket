<?php

namespace Tests\Unit;

use App\Services\Indicators\Facts\RoleDetail;
use App\Services\Indicators\Facts\RoleFacts;
use App\Services\Indicators\IndicatorFacts;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Panel de detalle de "Hallazgos por rol": títulos paginados, búsqueda, portal y país, Excel y "sin rol". */
class RoleDetailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('job_roles', function (Blueprint $t) {
            $t->id();
            $t->string('slug');
            $t->string('name');
            $t->string('family')->nullable();
            $t->string('kind')->default('carrera');
            $t->unsignedBigInteger('career_id')->nullable();
            $t->unsignedBigInteger('career2_id')->nullable();
            $t->text('description')->nullable();
            $t->string('status')->default('propuesto');
            $t->boolean('active')->default(true);
        });
        if (! Schema::hasTable('careers')) {
            Schema::create('careers', function (Blueprint $t) {
                $t->id();
                $t->string('name');
                $t->boolean('active')->default(true);
            });
        }
        DB::table('careers')->insert(['id' => 5, 'name' => 'Desarrollo de Software', 'active' => 1]);
        DB::table('job_roles')->insert(['id' => 3, 'slug' => 'ingeniero-devops', 'name' => 'Ingeniero DevOps', 'family' => 'Nube', 'career_id' => 5]);
        (require base_path('database/migrations/2026_11_25_000001_create_indicator_facts.php'))->up();
        if (! Schema::hasColumn('indicator_facts', 'role_id')) {
            Schema::table('indicator_facts', fn (Blueprint $t) => $t->unsignedBigInteger('role_id')->nullable());
        }

        $rows = [];
        // 30 títulos del rol 3 (el título i tiene i ofertas en reed/UK) + uno en dos portales y países; 2 sin rol
        for ($i = 1; $i <= 30; $i++) {
            $rows[] = ['role_id' => 3, 'company' => "DevOps Engineer {$i}", 'region' => 'reed', 'country' => 'United Kingdom', 'n' => $i];
        }
        $rows[] = ['role_id' => 3, 'company' => 'Senior DevOps', 'region' => 'Adzuna', 'country' => 'Canada', 'n' => 40];
        $rows[] = ['role_id' => 3, 'company' => 'Senior DevOps', 'region' => 'reed', 'country' => null, 'n' => 10];
        $rows[] = ['role_id' => RoleFacts::NO_ROLE, 'company' => 'Developer Advocate', 'region' => 'Adzuna', 'country' => 'Spain', 'n' => 7];
        $rows[] = ['role_id' => RoleFacts::NO_ROLE, 'company' => 'Quant Developer', 'region' => 'reed', 'country' => 'United Kingdom', 'n' => 3];
        IndicatorFacts::replaceRows(RoleFacts::TITLES_INDICATOR, 2026, 's2', (function () use ($rows) {
            foreach ($rows as $r) {
                yield $r + ['source' => 'titulo'];
            }
        })());
        IndicatorFacts::replaceRows(RoleFacts::INDICATOR, 2026, 's2', [
            ['source' => 'habilidad', 'role_id' => 3, 'seniority' => 'technology', 'company' => 'Kubernetes', 'n' => 100, 'n2' => 1],
            ['source' => 'habilidad', 'role_id' => 3, 'seniority' => 'technology', 'company' => 'Docker', 'n' => 50, 'n2' => 2],
            ['source' => 'nivel', 'role_id' => 3, 'seniority' => 'senior', 'company' => null, 'n' => 8, 'n2' => null],
            ['source' => 'nivel', 'role_id' => 3, 'seniority' => 'sin_dato', 'company' => null, 'n' => 30, 'n2' => null],
        ]);
    }

    public function test_titulos_paginados_de_mayor_a_menor_con_portal_y_pais(): void
    {
        $d = RoleDetail::get(2026, 's2', RoleDetail::resolve('ingeniero-devops'));

        $this->assertTrue($d['ready']);
        $this->assertSame(465 + 50, $d['offers']);          // 1 + … + 30, y 40 + 10
        $this->assertSame(31, $d['titles_total']);
        $this->assertSame(2, $d['pages']);
        $this->assertSame(['Senior DevOps', 50], [$d['titles'][0]['title'], $d['titles'][0]['n']]);
        $this->assertSame([['name' => 'Adzuna', 'n' => 40], ['name' => 'reed', 'n' => 10]], $d['titles'][0]['portals']);
        $this->assertSame([['name' => 'Canada', 'n' => 40], ['name' => 'Sin país', 'n' => 10]], $d['titles'][0]['countries']);
        $this->assertSame('DevOps Engineer 30', $d['titles'][1]['title']);
        $this->assertCount(RoleDetail::PER_PAGE, $d['titles']);
        $this->assertSame(['name' => 'reed', 'n' => 475], $d['portals'][0]);
        $this->assertSame('Desarrollo de Software', $d['role']['career']);
        $this->assertSame(['Kubernetes', 'Docker'], array_column($d['skills']->technology, 'name'));
        $this->assertSame('Senior', $d['level']['level']);

        $p2 = RoleDetail::get(2026, 's2', RoleDetail::resolve('ingeniero-devops'), '', 2);
        $this->assertCount(6, $p2['titles']);
        $this->assertSame('DevOps Engineer 1', end($p2['titles'])['title']);
    }

    public function test_busqueda_y_pagina_fuera_de_rango(): void
    {
        $d = RoleDetail::get(2026, 's2', RoleDetail::resolve('ingeniero-devops'), 'engineer 2', 9);
        // "Engineer 2" y "Engineer 20" … "Engineer 29": 11 títulos, una página (la 9 se ajusta a la última)
        $this->assertSame(11, $d['titles_total']);
        $this->assertSame(1, $d['page']);
        $this->assertSame('DevOps Engineer 29', $d['titles'][0]['title']);
        $this->assertSame(0, RoleDetail::get(2026, 's2', RoleDetail::resolve('ingeniero-devops'), '100%')['titles_total']);
    }

    public function test_sin_rol_slug_inexistente_y_excel(): void
    {
        $none = RoleDetail::get(2026, 's2', RoleDetail::resolve(RoleDetail::NO_ROLE_SLUG));
        $this->assertSame(['Developer Advocate', 'Quant Developer'], array_column($none['titles'], 'title'));
        $this->assertSame([], (array) $none['skills']);
        $this->assertNull(RoleDetail::resolve('no-existe'));

        $rows = iterator_to_array(RoleDetail::exportRows(2026, 's2', 3), false);
        $this->assertCount(32, $rows);
        $this->assertSame(['Senior DevOps', 50, 'Adzuna', 'Canada', 40], $rows[0]);
        $this->assertSame(['Senior DevOps', 50, 'reed', '', 10], $rows[1]);
        $this->assertSame('DevOps Engineer 30', $rows[2][0]);
    }

    public function test_el_excel_respeta_la_busqueda_e_incluye_las_habilidades(): void
    {
        Schema::create(\App\Services\JobRoles\RoleAssignments::TABLE, fn (Blueprint $t) => $t->string('title_key'));   // la página exige que exista
        $response = (new \App\Http\Controllers\Dashboard\RoleFindingsController)->export(new \Illuminate\Http\Request(
            ['year' => 2026, 'period' => 's2', 'role' => 'ingeniero-devops', 'rq' => 'engineer 2']));
        $this->assertStringContainsString('hallazgos_rol_ingeniero-devops_2026-s2_engineer-2.xlsx', $response->headers->get('content-disposition'));
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($response->getFile()->getPathname());
        @unlink($response->getFile()->getPathname());

        $this->assertSame(['Títulos', 'Habilidades'], $book->getSheetNames());
        $titles = $book->getSheetByName('Títulos')->toArray();
        $this->assertCount(1 + 11, $titles);                              // los mismos 11 que muestra el panel
        $this->assertSame('DevOps Engineer 29', $titles[1][0]);
        $skills = $book->getSheetByName('Habilidades')->toArray(null, true, false);
        $this->assertSame(['Tipo', 'Habilidad', 'Ofertas que la mencionan', '% de las ofertas del rol'], $skills[0]);
        $this->assertEquals([['Tecnología', 'Kubernetes', 100, 19.4], ['Tecnología', 'Docker', 50, 9.7]], array_slice($skills, 1));

        // Sin búsqueda, todos; "sin rol" no tiene habilidades
        $this->assertSame(32, iterator_count(RoleDetail::exportRows(2026, 's2', 3)));
        $this->assertSame([], RoleDetail::exportSkills(2026, 's2', RoleFacts::NO_ROLE));
    }

    public function test_sin_precalculo_avisa(): void
    {
        $d = RoleDetail::get(2025, 's1', RoleDetail::resolve('ingeniero-devops'));
        $this->assertFalse($d['ready']);
        $this->assertSame('Ingeniero DevOps', $d['role']['name']);
    }
}
