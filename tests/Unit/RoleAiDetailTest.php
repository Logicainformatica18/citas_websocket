<?php

namespace Tests\Unit;

use App\Services\JobRoles\IsilCourses;
use App\Services\JobRoles\RoleAiDetail;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class RoleAiDetailTest extends TestCase
{
    private function context(string $kind = 'emergente'): array
    {
        $course = fn (int $id, string $name) => ['id' => $id, 'name' => $name, 'careers' => [5], 'purpose' => 'programar', 'links' => ['C++'], 'text' => ''];

        return [
            'role' => (object) ['name' => 'Ingeniero de Firmware', 'kind' => $kind, 'description' => 'Programa dispositivos', 'career_id' => 5, 'career2_id' => null],
            'careers' => [5 => 'Desarrollo de Software'], 'career_ids' => [5], 'competencies' => [],
            'courses' => [4 => $course(4, 'Algoritmos'), 9 => $course(9, 'Internet de las cosas')],
            'titles' => ['Firmware Engineer'], 'skills' => ['RTOS', 'ISO 26262'], 'asked' => [], 'functions' => [],
            'taught' => [], 'missing' => ['RTOS', 'ISO 26262'],
        ];
    }

    private function answer(array $over = []): string
    {
        return json_encode($over + [
            'que_hace' => 'Programa el software que va dentro de los dispositivos electrónicos y comprueba que funcione.',
            'cobertura' => 'La carrera más cercana es Desarrollo de Software, que enseña a programar, pero falta formación en sistemas de tiempo real.',
            'cursos' => [9, 4], 'brechas' => ['RTOS', 'Inventado'],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function test_acepta_una_respuesta_con_datos_del_contexto_y_descarta_brechas_inventadas(): void
    {
        $d = RoleAiDetail::parse($this->answer(), $this->context());
        $this->assertSame(['Internet de las cosas', 'Algoritmos'], array_column($d['courses'], 'name'));
        $this->assertSame(['RTOS'], $d['gaps']);
        $this->assertSame([], RoleAiDetail::parse($this->answer(), $this->context('carrera'))['gaps']);
    }

    public function test_descarta_cursos_que_no_existen_y_rechaza_si_no_queda_ninguno(): void
    {
        $d = RoleAiDetail::parse($this->answer(['cursos' => [4, 999]]), $this->context());
        $this->assertSame(['Algoritmos'], array_column($d['courses'], 'name'));
        $this->expectException(RuntimeException::class);
        RoleAiDetail::parse($this->answer(['cursos' => [999]]), $this->context());
    }

    public function test_rechaza_cifras_que_no_estan_en_los_datos(): void
    {
        $text = 'La norma ISO 26262 se pide en el rol y la carrera más cercana es Desarrollo de Software, que no la enseña.';
        $this->assertSame($text, RoleAiDetail::parse($this->answer(['cobertura' => $text]), $this->context())['coverage']);
        $this->expectException(RuntimeException::class);
        RoleAiDetail::parse($this->answer(['cobertura' => 'El 40 % de las ofertas pide sistemas de tiempo real, que Desarrollo de Software no enseña.']), $this->context());
    }

    public function test_solo_cambia_si_los_datos_cambian_mucho(): void
    {
        $old = ['role' => ['Rol', 'carrera', 1, 2, 'd'], 'courses' => range(1, 20), 'skills' => ['a', 'b', 'c', 'd', 'e']];
        $this->assertNull(RoleAiDetail::changed($old, $old));
        $this->assertNull(RoleAiDetail::changed($old, ['skills' => ['b', 'a', 'c', 'd', 'x'], 'courses' => range(1, 21)] + $old));
        $this->assertNotNull(RoleAiDetail::changed($old, ['skills' => ['a', 'b', 'x', 'y', 'z']] + $old));
        $this->assertNotNull(RoleAiDetail::changed($old, ['courses' => range(1, 10)] + $old));
        $this->assertNotNull(RoleAiDetail::changed($old, ['role' => ['Rol', 'emergente', 1, 2, 'd']] + $old));
    }

    public function test_lo_editado_manda_sobre_la_ia(): void
    {
        $row = (object) ['ai' => '{"what":"ia","coverage":"ia"}', 'manual' => '{"what":"I+D"}', 'edited_at' => '2026-12-17 10:00:00', 'model' => 'm',
            'prompt_version' => 'v1', 'generated_at' => '2026-12-18 10:00:00'];
        $d = RoleAiDetail::present($row);
        $this->assertSame(['I+D', 'ia', ['what']], [$d['what'], $d['coverage'], $d['edited']]);
    }

    public function test_proposito_de_la_sumilla_y_nombre_del_curso(): void
    {
        $syllabus = "CURSO\nII. Sumilla\nLa unidad didáctica es teórica y tiene como propósito desarrollar\nla lógica de programación.\nIII. Competencia";
        $this->assertSame('desarrollar la lógica de programación.', IsilCourses::purpose($syllabus));
        $this->assertSame('Administración de BI y SQL', IsilCourses::displayName('ADMINISTRACIÓN DE BI Y  SQL'));
    }
}
