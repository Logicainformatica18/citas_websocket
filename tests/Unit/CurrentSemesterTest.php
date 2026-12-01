<?php

namespace Tests\Unit;

use App\Support\CurrentSemester;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Tests\TestCase;

/** Semestre actual en hora de Perú y respeto de lo que pide el usuario. */
class CurrentSemesterTest extends TestCase
{
    public function test_semestre_segun_la_hora_de_peru(): void
    {
        $this->assertSame(['year' => 2026, 'period' => 's1'], CurrentSemester::current(CarbonImmutable::parse('2026-01-01 00:00', 'America/Lima')));
        $this->assertSame(['year' => 2026, 'period' => 's1'], CurrentSemester::current(CarbonImmutable::parse('2026-06-30 23:59', 'America/Lima')));
        $this->assertSame(['year' => 2026, 'period' => 's2'], CurrentSemester::current(CarbonImmutable::parse('2026-07-01 00:00', 'America/Lima')));
        // 1 de julio 03:00 UTC = 30 de junio 22:00 en Lima → todavía Ene – Jun
        $this->assertSame(['year' => 2026, 'period' => 's1'], CurrentSemester::current(CarbonImmutable::parse('2026-07-01 03:00', 'UTC')));
        // 1 de enero 04:00 UTC = 31 de diciembre 23:00 en Lima → todavía Jul – Dic del año anterior
        $this->assertSame(['year' => 2026, 'period' => 's2'], CurrentSemester::current(CarbonImmutable::parse('2027-01-01 04:00', 'UTC')));
    }

    public function test_por_defecto_el_actual_y_respeta_lo_elegido(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 10:00', 'America/Lima'));
        try {
            $this->assertSame(2026, CurrentSemester::year(Request::create('/x')));
            $this->assertSame('s2', CurrentSemester::period(Request::create('/x')));
            $this->assertSame(2025, CurrentSemester::year(Request::create('/x', 'GET', ['year' => '2025'])));
            $this->assertSame('s1', CurrentSemester::period(Request::create('/x', 'GET', ['period' => 's1'])));
            // Valores inválidos → el semestre actual
            $this->assertSame('s2', CurrentSemester::period(Request::create('/x', 'GET', ['period' => 'h1'])));
            $this->assertSame(2026, CurrentSemester::year(Request::create('/x', 'GET', ['year' => 'abc'])));
            $this->assertSame(2026, CurrentSemester::year(Request::create('/x', 'GET', ['year' => '2099'])));
            $this->assertSame('Jul – Dic', CurrentSemester::toArray()['label']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
