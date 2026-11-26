// Piezas visuales del módulo "Clasificación con IA", con el estilo de las páginas de rankings
// (tarjetas blancas / #0F2A3A, acento teal, ícono (i) de ayuda).
import HelpIcon from "@/components/ui/HelpIcon";
import { type LucideIcon } from "lucide-react";
import { type ReactNode } from "react";
import { fmt } from "./shared";

export const card = "rounded-2xl border bg-white border-gray-200 shadow-sm dark:bg-[#0F2A3A] dark:border-[#1E3A4A]";
export const muted = "text-slate-500 dark:text-slate-400";
export const strong = "text-[#0A2540] dark:text-slate-100";

export function Info({ text }: { text: string }) {
    return <HelpIcon text={text} />;
}

/** Línea al inicio de cada sección: para qué sirve. */
export function Intro({ children }: { children: ReactNode }) {
    return <p className={`text-[15px] leading-relaxed ${muted}`}>{children}</p>;
}

export function SectionTitle({ icon: Icon, title, help, right }: { icon: LucideIcon; title: string; help?: string; right?: ReactNode }) {
    return (
        <div className="flex flex-wrap items-center gap-2">
            <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-teal-400/15 text-teal-600 dark:text-teal-300">
                <Icon className="h-4 w-4" />
            </span>
            <h2 className={`text-lg font-bold ${strong}`}>{title}</h2>
            {help && <Info text={help} />}
            {right && <div className="ml-auto">{right}</div>}
        </div>
    );
}

export type Tone = "teal" | "slate" | "amber" | "gray" | "rose";
export const TONE: Record<Tone, { text: string; bg: string; bar: string }> = {
    teal: { text: "text-teal-600 dark:text-teal-300", bg: "bg-teal-400/15", bar: "bg-teal-400" },
    slate: { text: "text-slate-600 dark:text-slate-300", bg: "bg-slate-400/15", bar: "bg-slate-400" },
    rose: { text: "text-rose-600 dark:text-rose-300", bg: "bg-rose-400/15", bar: "bg-rose-400" },
    amber: { text: "text-amber-600 dark:text-amber-300", bg: "bg-amber-400/15", bar: "bg-amber-400" },
    gray: { text: "text-gray-500 dark:text-gray-400", bg: "bg-gray-400/15", bar: "bg-gray-300 dark:bg-gray-600" },
};

/** Tarjeta grande con un número clave. */
export function StatCard({ icon: Icon, label, value, help, tone, detail, onClick }: {
    icon: LucideIcon; label: string; value: number; help: string; tone: Tone; detail?: ReactNode; onClick?: () => void;
}) {
    const t = TONE[tone];
    const Tag = onClick ? "button" : "div";
    return (
        <Tag onClick={onClick} className={`${card} flex h-full w-full flex-col items-stretch justify-start p-5 text-left ${onClick ? "transition hover:border-teal-400 hover:shadow-md" : ""}`}>
            <div className="flex items-center gap-2">
                <span className={`flex h-9 w-9 items-center justify-center rounded-xl ${t.bg} ${t.text}`}><Icon className="h-5 w-5" /></span>
                <span className={`text-sm font-semibold ${muted}`}>{label}</span>
                <span className="ml-auto"><Info text={help} /></span>
            </div>
            <p className={`mt-3 text-3xl font-extrabold tracking-tight ${strong}`}>{fmt(value)}</p>
            {detail && <div className={`mt-1 text-xs ${muted}`}>{detail}</div>}
        </Tag>
    );
}

/** Barra de avance apilada con leyenda. */
export function ProgressBar({ parts, help, label }: { parts: { label: string; value: number; tone: Tone }[]; help: string; label: string }) {
    const total = parts.reduce((a, p) => a + p.value, 0);
    const done = parts.filter((p) => p.tone !== "gray").reduce((a, p) => a + p.value, 0);
    const p = total ? Math.round((1000 * done) / total) / 10 : 0;
    return (
        <div className="space-y-2">
            <div className="flex items-center gap-2 text-sm">
                <span className={`font-semibold ${strong}`}>{label}</span>
                <Info text={help} />
                <span className={`ml-auto font-bold ${strong}`}>{p.toLocaleString("es-PE")} %</span>
                <span className={muted}>clasificado</span>
            </div>
            <div className="flex h-3 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-[#0A2540]">
                {parts.map((x) => x.value > 0 && (
                    <div key={x.label} className={TONE[x.tone].bar} style={{ width: `${(100 * x.value) / total}%` }} title={`${x.label}: ${fmt(x.value)}`} />
                ))}
            </div>
            <div className={`flex flex-wrap gap-x-4 gap-y-1 text-xs ${muted}`}>
                {parts.map((x) => (
                    <span key={x.label} className="inline-flex items-center gap-1">
                        <span className={`h-2.5 w-2.5 rounded-full ${TONE[x.tone].bar}`} />{x.label}: <b className={strong}>{fmt(x.value)}</b>
                    </span>
                ))}
            </div>
        </div>
    );
}

/** Selector de pastillas (Ofertas / Tendencias, filtros). */
export function Pills<T extends string>({ value, options, onChange }: { value: T; options: readonly (readonly [T, string])[]; onChange: (v: T) => void }) {
    return (
        <div className="inline-flex overflow-hidden rounded-xl border bg-white shadow-sm dark:bg-[#0F2A3A] dark:border-[#1E3A4A]">
            {options.map(([v, l]) => (
                <button key={v} onClick={() => onChange(v)}
                    className={`px-4 py-2 text-sm font-semibold transition ${value === v ? "bg-teal-400 text-white" : "text-teal-700 hover:bg-teal-50 dark:text-teal-300 dark:hover:bg-[#0A2540]"}`}>
                    {l}
                </button>
            ))}
        </div>
    );
}

export const btnPrimary = "inline-flex items-center justify-center gap-2 rounded-xl bg-teal-400 px-4 py-2 text-sm font-semibold text-white shadow-md transition hover:bg-teal-500 disabled:opacity-50";
export const btnSecondary = "inline-flex items-center justify-center gap-2 rounded-xl border bg-white px-4 py-2 text-sm font-semibold text-[#0A2540] shadow-sm transition hover:border-teal-400 disabled:opacity-50 dark:bg-[#0F2A3A] dark:border-[#1E3A4A] dark:text-slate-100";

/** Botón con su ayuda (i) al lado. */
export function HelpButton({ help, ...props }: React.ButtonHTMLAttributes<HTMLButtonElement> & { help: string }) {
    return (
        <span className="inline-flex items-center gap-1">
            <button {...props} />
            <Info text={help} />
        </span>
    );
}
