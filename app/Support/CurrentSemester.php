<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Semestre actual del Observatorio, en hora de Perú: enero-junio = s1 ("Ene – Jun"), julio-diciembre = s2
 * ("Jul – Dic"). Única fuente del valor por defecto de año y semestre en todas las páginas de indicadores; el
 * frontend recibe el mismo valor como prop compartida de Inertia (`currentSemester`, ver HandleInertiaRequests) y
 * lo lee con resources/js/lib/semester.ts.
 *
 * Si la petición trae un año o un semestre válidos, se respetan (los filtros viajan en la URL).
 */
final class CurrentSemester
{
    public const TIMEZONE = 'America/Lima';

    public const PERIODS = ['s1', 's2'];

    public const LABELS = ['s1' => 'Ene – Jun', 's2' => 'Jul – Dic'];

    /** Primer año que se ofrece en los selectores (cada página puede empezar después). */
    public const FIRST_YEAR = 2024;

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE);
    }

    /** @return array{year: int, period: string} */
    public static function current(?CarbonImmutable $at = null): array
    {
        $at = ($at ?? self::now())->setTimezone(self::TIMEZONE);

        return ['year' => $at->year, 'period' => $at->month <= 6 ? 's1' : 's2'];
    }

    /** Año pedido (si es válido) o el del semestre actual. */
    public static function year(?Request $request = null): int
    {
        $current = self::current()['year'];
        $value = $request?->input('year');
        if (is_numeric($value) && (int) $value >= 2000 && (int) $value <= $current + 1) {
            return (int) $value;
        }

        return $current;
    }

    /** Semestre pedido (s1 / s2) o el actual. */
    public static function period(?Request $request = null): string
    {
        $value = $request?->input('period');

        return in_array($value, self::PERIODS, true) ? $value : self::current()['period'];
    }

    public static function label(string $period): string
    {
        return self::LABELS[$period] ?? $period;
    }

    /** Fechas del semestre: [inicio, fin] (fin incluido). */
    public static function range(int $year, string $period): array
    {
        return $period === 's1' ? ["{$year}-01-01", "{$year}-06-30"] : ["{$year}-07-01", "{$year}-12-31"];
    }

    /** Lo que recibe el frontend (prop compartida `currentSemester`). */
    public static function toArray(): array
    {
        $c = self::current();

        return $c + [
            'label' => self::label($c['period']),
            'first_year' => self::FIRST_YEAR,
            'today' => self::now()->toDateString(),
        ];
    }
}
