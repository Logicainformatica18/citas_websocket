// Semestre actual del Observatorio (hora de Perú): enero-junio = "s1" ("Ene – Jun"), julio-diciembre = "s2"
// ("Jul – Dic"). La fuente es el backend (App\Support\CurrentSemester), que lo comparte en la prop de Inertia
// `currentSemester`; este módulo solo lo lee. Si la prop no está (página fuera de Inertia), lo calcula igual, con la
// zona horaria America/Lima.
import { usePage } from "@inertiajs/react";

export type Period = "s1" | "s2";

export type CurrentSemester = { year: number; period: Period; label: string; first_year: number; today: string };

export const PERIOD_LABEL: Record<Period, string> = { s1: "Ene – Jun", s2: "Jul – Dic" };

export const PERIOD_OPTIONS: { value: Period; label: string }[] = [
    { value: "s1", label: PERIOD_LABEL.s1 },
    { value: "s2", label: PERIOD_LABEL.s2 },
];

const FIRST_YEAR = 2024;

/** Cálculo de respaldo, idéntico al del backend. */
export function computeCurrentSemester(at: Date = new Date()): CurrentSemester {
    const parts = new Intl.DateTimeFormat("en-CA", { timeZone: "America/Lima", year: "numeric", month: "2-digit", day: "2-digit" }).formatToParts(at);
    const get = (t: string) => parts.find((p) => p.type === t)?.value ?? "";
    const year = Number(get("year"));
    const period: Period = Number(get("month")) <= 6 ? "s1" : "s2";
    return { year, period, label: PERIOD_LABEL[period], first_year: FIRST_YEAR, today: `${get("year")}-${get("month")}-${get("day")}` };
}

/** Semestre actual (prop compartida del backend; si falta, cálculo local). */
export function useCurrentSemester(): CurrentSemester {
    const props = usePage().props as { currentSemester?: CurrentSemester };
    return props.currentSemester ?? computeCurrentSemester();
}

/** Año y semestre que muestra la página: los que vinieron del servidor o, si faltan, los actuales. */
export function resolvePeriod(current: CurrentSemester, year?: number | string | null, period?: string | null): { year: number; period: Period } {
    return {
        year: year ? Number(year) : current.year,
        period: period === "s1" || period === "s2" ? period : current.period,
    };
}

/** Años del selector: desde `from` hasta el año actual (incluye siempre el año elegido). */
export function yearOptions(current: CurrentSemester, from = 2025, selected?: number): number[] {
    const last = Math.max(current.year, selected ?? 0);
    const first = Math.min(from, selected ?? from);
    return Array.from({ length: last - first + 1 }, (_, i) => first + i);
}
