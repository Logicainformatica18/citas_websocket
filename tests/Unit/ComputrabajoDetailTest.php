<?php

namespace Tests\Unit;

use App\Helpers\ComputrabajoHelper;
use Tests\TestCase;

/** Lectura del detalle de una oferta de Computrabajo (estructura vigente desde 2026; página real recortada). */
class ComputrabajoDetailTest extends TestCase
{
    public function test_lee_descripcion_requerimientos_y_funciones(): void
    {
        $d = ComputrabajoHelper::parseDetail(file_get_contents(base_path('tests/Fixtures/computrabajo_detalle_2026-12.html')));

        $this->assertStringStartsWith('Somos Innova Schools', $d['description']);
        // Los saltos de línea del texto (white-space: pre-line) se conservan
        $this->assertStringContainsString("\nPrincipales funciones:\n", $d['description']);
        // La lista "Requerimientos" no se mezcla con la descripción
        $this->assertStringNotContainsString('Educación mínima', $d['description']);
        $this->assertSame("Educación mínima: Universitario\n3 años de experiencia", $d['requirements']);
        $this->assertSame('Universitario', $d['education_level']);
        $this->assertSame('3 años de experiencia', $d['experience_level']);
        $this->assertSame('Principales funciones', $d['functions_headline']);
        $this->assertSame('heuristic', $d['functions_origin']);
        $this->assertStringStartsWith('Diseñar y lidera soluciones serverless', $d['functions']);
        // Ni las palabras clave ni la fecha de publicación entran en la descripción
        $this->assertStringNotContainsString('Palabras clave', $d['description']);
    }

    public function test_pagina_vacia_o_sin_detalle(): void
    {
        $this->assertNull(ComputrabajoHelper::parseDetail(null)['description']);
        $this->assertNull(ComputrabajoHelper::parseDetail('<html><body><p>403</p></body></html>')['description']);
        $this->assertSame([], ComputrabajoHelper::detailColumns(ComputrabajoHelper::parseDetail(null)));
    }

    public function test_conocimientos_van_a_skills(): void
    {
        $html = '<div div-link="oferta"><p class="mbB">Texto</p><p class="fwB fs18 mtB mb10">Requerimientos</p>'
            . '<ul class="disc mbB"><li>Educación mínima: Técnico</li><li>1 año de experiencia</li>'
            . '<li>Conocimientos: Python, Sql</li></ul></div>';
        $d = ComputrabajoHelper::parseDetail($html);
        $this->assertSame('Python, Sql', $d['skills']);
        $this->assertSame('Técnico', $d['education_level']);
        $this->assertSame('1 año de experiencia', $d['experience_level']);
        $this->assertSame(['description', 'requirements', 'education_level', 'experience_level', 'skills'], array_keys(ComputrabajoHelper::detailColumns($d)));
    }
}
