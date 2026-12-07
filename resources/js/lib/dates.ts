/**
 * Fechas que vienen del backend como "YYYY-MM-DD" (sin hora).
 *
 * `new Date("2026-12-06")` las interpreta como medianoche UTC; en Lima (UTC−5) eso es el 5 de diciembre
 * a las 19:00 y toLocaleDateString muestra el día anterior. Aquí una fecha sola se construye como fecha
 * local; las que traen hora ("2026-12-06 22:31:30" o ISO) se interpretan como hora local o con su zona.
 */
export function parseDate(input: unknown): Date | null {
    if (input === null || input === undefined || input === '') return null;

    if (typeof input === 'number' || (typeof input === 'string' && /^\d{9,11}$/.test(input))) {
        const d = new Date(Number(input) * 1000); // timestamp Unix en segundos
        return isNaN(d.getTime()) ? null : d;
    }

    if (typeof input !== 'string') return null;

    const dateOnly = /^(\d{4})-(\d{2})-(\d{2})$/.exec(input.trim());
    if (dateOnly) {
        return new Date(Number(dateOnly[1]), Number(dateOnly[2]) - 1, Number(dateOnly[3]));
    }

    // "YYYY-MM-DD HH:mm:ss" (formato de MySQL, hora del servidor = America/Lima) → hora local
    const d = new Date(input.trim().replace(/^(\d{4}-\d{2}-\d{2}) (\d)/, '$1T$2'));
    return isNaN(d.getTime()) ? null : d;
}

/** "6 dic. 2026" (es-PE); `fallback` si no hay fecha válida. */
export function formatDateEs(input: unknown, fallback = '-'): string {
    const d = parseDate(input);

    return d ? d.toLocaleDateString('es-PE', { day: 'numeric', month: 'short', year: 'numeric' }) : fallback;
}
