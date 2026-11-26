// Utilidades y tipos compartidos del módulo "Clasificación con IA" (aparte de index.tsx para no crear una
// importación circular: Vite dejaría la página sin entrada propia en el manifiesto).
export type PromptVersion = {
    id: number; version: number; body: string; model: string; note: string | null; status: "borrador" | "activa" | "retirada";
    created_by: string | null; created_at: string; activated_by: string | null; activated_at: string | null; decisions: number;
};
export type Prompt = { id: number; kind: "offers" | "trends"; name: string; active_version_id: number; versions: PromptVersion[] };

export const fmt = (n: number | string | undefined | null) => Number(n ?? 0).toLocaleString("es-PE");
export const usd = (n: number | string | undefined | null) => `${Number(n ?? 0).toLocaleString("es-PE", { minimumFractionDigits: 2, maximumFractionDigits: 2 })} USD`;
export const usdExact = (n: number | string | undefined | null) => `${Number(n ?? 0).toLocaleString("es-PE", { minimumFractionDigits: 2, maximumFractionDigits: 4 })} USD`;
export const pct = (part: number, total: number) => (total > 0 ? Math.round((1000 * part) / total) / 10 : 0);
export const KIND_LABEL = { offers: "Ofertas", trends: "Tendencias" } as const;

/** "2026-11-26 11:21:05" (hora de Perú, zona de la aplicación) → "26/11/2026 11:21 a. m." */
export function fmtDate(s: string | null | undefined): string {
    if (!s) return "—";
    const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(s);
    if (!m) return s;
    const h = Number(m[4]);
    const h12 = h % 12 === 0 ? 12 : h % 12;
    return `${m[3]}/${m[2]}/${m[1]} ${String(h12).padStart(2, "0")}:${m[5]} ${h < 12 ? "a. m." : "p. m."}`;
}

/** "Ana Pérez <ana@isil.pe>" → "Ana Pérez"; "migración" → "Instalación inicial". */
export function person(s: string | null | undefined): string {
    if (!s) return "—";
    if (s === "migración") return "Instalación inicial";
    return s.replace(/\s*<[^>]*>\s*$/, "").trim() || s;
}

export const ENTITY_TYPE: Record<string, string> = {
    technology: "Tecnología", certification: "Certificación", language: "Lenguaje", methodology: "Metodología",
};
