// Requisitos y funciones: pestañas "Sin match ISIL", "Matriz de oportunidad" y "Perfil por nivel".
// Cobertura: requirement_item_coverage (RequirementCoverage, IA con evidencia del sílabo). Niveles: requirement_level_period.
import { useState } from "react";
import { AlertTriangle, CheckCircle2, CircleDashed, Info, XCircle } from "lucide-react";

export type CoverageStatus = "cubierto" | "parcial" | "no_cubierto";
export type Coverage = {
    status: CoverageStatus;
    course: string | null;
    careers: { id: number; name: string }[];
    competency: string | null;
    evidence: string | null;
    zone: "proposito" | "temario" | null;
    reason: string | null;
};
export type CoverageItem = Coverage & { key: string; class: "requisito" | "funcion"; type: string; item_id: number; n: number; pct: number };
export type CoverageData = { available: boolean; threshold: number; pending: number; items: CoverageItem[] };
type LevelItem = { key: string; type: string | null; item_id: number | null; n: number; pct: number };
type Level = { key: string; name: string; n: number; pct: number; small: boolean; technical: LevelItem[]; soft: LevelItem[]; languages: LevelItem[]; functions: LevelItem[] };
export type LevelsData = { levels: Level[]; peru: { junior: number; total: number } | null };
type OpenItem = (item: { class: "requisito" | "funcion"; item_id: number | null; type: string | null; key: string }) => void;

const nf = new Intl.NumberFormat("es-PE");
const pctText = (x: number) => `${x.toLocaleString("es-PE", { maximumFractionDigits: 1 })} %`;

const STATUS: Record<CoverageStatus, { label: string; chip: string; Icon: typeof CheckCircle2 }> = {
    cubierto: { label: "Cubierto", chip: "bg-emerald-50 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300", Icon: CheckCircle2 },
    parcial: { label: "Parcial", chip: "bg-amber-50 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300", Icon: CircleDashed },
    no_cubierto: { label: "No cubierto", chip: "bg-rose-50 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300", Icon: XCircle },
};

export function StatusChip({ status }: { status: CoverageStatus }) {
    const { label, chip, Icon } = STATUS[status];
    return (
        <span className={`inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium ${chip}`}>
            <Icon className="h-3.5 w-3.5" aria-hidden /> {label}
        </span>
    );
}

/** Curso, cita del sílabo, motivo y competencia. También se usa en el panel de detalle. */
export function CoverageEvidence({ c, careerId = null }: { c: Coverage; careerId?: number | null }) {
    const outside = careerId !== null && c.careers.length > 0 && !c.careers.some((a) => a.id === careerId);
    return (
        <div className="space-y-1.5 text-sm text-slate-600 dark:text-slate-300">
            {c.course && (
                <p>
                    <span className="text-slate-500 dark:text-slate-400">{c.status === "no_cubierto" ? "Curso más cercano: " : "Curso: "}</span>
                    <b className="font-semibold text-[#0A2540] dark:text-slate-100">{c.course}</b>
                    {c.careers.length > 0 && <span className="text-slate-500 dark:text-slate-400"> · {c.careers.map((a) => a.name).join(", ")}</span>}
                </p>
            )}
            {outside && <p className="text-xs font-medium text-amber-700 dark:text-amber-300">Se enseña en otra carrera, no en la elegida.</p>}
            {c.evidence && (
                <blockquote className="border-l-2 border-sky-300 pl-3 text-[13px] italic leading-relaxed dark:border-sky-700">
                    «{c.evidence}» <span className="not-italic text-slate-500 dark:text-slate-400">({c.zone === "proposito" ? "propósito y logros" : "temario"} del sílabo)</span>
                </blockquote>
            )}
            {c.reason && <p className="text-[13px]">{c.reason}</p>}
            {c.competency && <p className="text-xs text-slate-500 dark:text-slate-400">Competencia relacionada: {c.competency}</p>}
        </div>
    );
}

function Note({ children, warn = false }: { children: React.ReactNode; warn?: boolean }) {
    const Icon = warn ? AlertTriangle : Info;
    return (
        <div
            role="status"
            className={`flex gap-3 rounded-2xl border p-4 text-sm ${
                warn
                    ? "border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200"
                    : "border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300"
            }`}
        >
            <Icon className="mt-0.5 h-5 w-5 shrink-0" aria-hidden />
            <p>{children}</p>
        </div>
    );
}

function CoverageNotes({ data }: { data: CoverageData }) {
    if (data.items.length === 0) {
        return <Note>La cobertura de ISIL todavía no está evaluada para este filtro y semestre.</Note>;
    }
    return data.pending > 0 ? (
        <Note>
            {data.pending === 1 ? "Falta evaluar 1 elemento" : `Falta evaluar ${data.pending} elementos`} de alta demanda en este filtro: no {data.pending === 1 ? "aparece" : "aparecen"} aquí todavía.
        </Note>
    ) : null;
}

type Kind = "" | "requisito" | "funcion";
function KindFilter({ value, onChange }: { value: Kind; onChange: (k: Kind) => void }) {
    return (
        <div className="flex flex-wrap gap-2" role="group" aria-label="Tipo de elemento">
            {(
                [
                    ["", "Todo"],
                    ["requisito", "Requisitos técnicos"],
                    ["funcion", "Funciones"],
                ] as [Kind, string][]
            ).map(([k, label]) => (
                <button
                    key={k}
                    onClick={() => onChange(k)}
                    aria-pressed={value === k}
                    className={`min-h-9 rounded-full border px-3 py-1 text-[13px] font-medium ${
                        value === k ? "border-sky-600 bg-sky-600 text-white" : "bg-white text-slate-700 hover:bg-slate-50 dark:bg-slate-900 dark:text-slate-300"
                    }`}
                >
                    {label}
                </button>
            ))}
        </div>
    );
}

/* ================= SIN MATCH ISIL ================= */

export function NoMatchTab({ data, careerId, dim, onOpen }: { data: CoverageData; careerId: number | null; dim: boolean; onOpen: OpenItem }) {
    const [kind, setKind] = useState<Kind>("");
    const [status, setStatus] = useState<"" | "parcial" | "no_cubierto">("");
    const gaps = data.items.filter((i) => i.pct >= data.threshold && i.status !== "cubierto" && (!kind || i.class === kind));
    const rows = gaps.filter((i) => !status || i.status === status);
    const count = (s: CoverageStatus) => gaps.filter((i) => i.status === s).length;

    return (
        <section className="space-y-4">
            <p className="text-sm text-slate-600 dark:text-slate-400">
                Lo que pide el {data.threshold} % o más de las ofertas y ninguna carrera de ISIL enseña por completo. Cada uno muestra el curso más cercano y, si es parcial, la cita del
                sílabo.
            </p>
            <CoverageNotes data={data} />
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                <KindFilter value={kind} onChange={setKind} />
                <div className="flex flex-wrap gap-2" role="group" aria-label="Cobertura">
                    {(["no_cubierto", "parcial"] as const).map((s) => (
                        <button
                            key={s}
                            onClick={() => setStatus(status === s ? "" : s)}
                            aria-pressed={status === s}
                            className={`min-h-9 rounded-full px-1.5 ring-sky-600 ${status === s ? "ring-2" : "ring-0"}`}
                        >
                            <span className="flex items-center gap-1 text-[13px] text-slate-700 dark:text-slate-300">
                                <StatusChip status={s} /> {count(s)}
                            </span>
                        </button>
                    ))}
                </div>
            </div>
            <ul className={`divide-y rounded-2xl border bg-white shadow-sm dark:bg-slate-900 ${dim ? "opacity-60" : ""}`}>
                {rows.map((r) => (
                    <li key={r.item_id} className="grid gap-3 p-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)] md:gap-6">
                        <div className="min-w-0 space-y-2">
                            <button
                                onClick={() => onOpen(r)}
                                className="block min-h-9 text-left text-[15px] font-semibold leading-snug text-[#0A2540] hover:underline dark:text-slate-100"
                                title="Ver detalle y ofertas de ejemplo"
                            >
                                {r.key}
                            </button>
                            <div className="flex flex-wrap items-center gap-2">
                                <StatusChip status={r.status} />
                                <span className="text-xs text-slate-500 dark:text-slate-400">{r.class === "funcion" ? "Función" : "Requisito técnico"}</span>
                            </div>
                            <p className="text-sm text-slate-600 dark:text-slate-300">
                                <b className="text-[#0A2540] dark:text-slate-100">{pctText(r.pct)}</b> de las ofertas ({nf.format(r.n)})
                            </p>
                        </div>
                        <CoverageEvidence c={r} careerId={careerId} />
                    </li>
                ))}
                {rows.length === 0 && <li className="p-6 text-center text-sm text-slate-500">Sin elementos de alta demanda por cubrir en este filtro.</li>}
            </ul>
        </section>
    );
}

/* ================= MATRIZ DE OPORTUNIDAD ================= */

const PREVIEW = 8;

function Quadrant({ title, hint, tone, items, onOpen }: { title: string; hint: string; tone: string; items: CoverageItem[]; onOpen: OpenItem }) {
    const [all, setAll] = useState(false);
    const shown = all ? items : items.slice(0, PREVIEW);
    return (
        <div className={`min-w-0 rounded-2xl border border-t-4 bg-white p-4 shadow-sm dark:bg-slate-900 ${tone}`}>
            <h3 className="flex items-baseline justify-between gap-2 font-semibold text-[#0A2540] dark:text-slate-100">
                {title} <span className="text-lg">{items.length}</span>
            </h3>
            <p className="text-xs text-slate-500 dark:text-slate-400">{hint}</p>
            <ul className="mt-3 space-y-1">
                {shown.map((i) => (
                    <li key={i.item_id}>
                        <button
                            onClick={() => onOpen(i)}
                            className="flex min-h-9 w-full items-center justify-between gap-3 rounded-lg px-2 py-1 text-left text-sm hover:bg-sky-50 dark:hover:bg-slate-800"
                        >
                            <span className="min-w-0 text-slate-700 dark:text-slate-300">
                                {i.key}
                                {i.status === "parcial" && <span className="text-xs text-amber-700 dark:text-amber-300"> · parcial</span>}
                            </span>
                            <b className="shrink-0 text-[#0A2540] dark:text-slate-100">{pctText(i.pct)}</b>
                        </button>
                    </li>
                ))}
                {items.length === 0 && <li className="px-2 text-sm text-slate-500">Ninguno</li>}
            </ul>
            {items.length > PREVIEW && (
                <button onClick={() => setAll(!all)} className="mt-2 min-h-9 px-2 text-sm font-semibold text-sky-700 hover:underline dark:text-sky-300">
                    {all ? "Ver menos" : `Ver los ${items.length}`}
                </button>
            )}
        </div>
    );
}

export function MatrixTab({ data, careerId, dim, onOpen }: { data: CoverageData; careerId: number | null; dim: boolean; onOpen: OpenItem }) {
    const [kind, setKind] = useState<Kind>("");
    const items = data.items.filter((i) => !kind || i.class === kind);
    const high = (i: CoverageItem) => i.pct >= data.threshold;
    const covered = (i: CoverageItem) => i.status === "cubierto";
    const urgent = items.filter((i) => high(i) && i.status === "no_cubierto");

    return (
        <section className={`space-y-4 ${dim ? "opacity-60" : ""}`}>
            <p className="text-sm text-slate-600 dark:text-slate-400">
                Cruza lo que piden las ofertas con lo que enseña ISIL. Alta demanda: {data.threshold} % o más de las ofertas del filtro. Baja demanda: del 1 % a menos del {data.threshold} %, solo lo ya
                evaluado.
            </p>
            <CoverageNotes data={data} />
            <KindFilter value={kind} onChange={setKind} />
            {data.items.length > 0 && (
                <>
                    <div className="grid gap-4 md:grid-cols-2">
                        <Quadrant
                            key={`a${kind}`}
                            title="Oportunidad"
                            hint="Alta demanda · parcial o no cubierto"
                            tone="border-t-rose-400"
                            items={items.filter((i) => high(i) && !covered(i))}
                            onOpen={onOpen}
                        />
                        <Quadrant key={`b${kind}`} title="Fortaleza" hint="Alta demanda · cubierto" tone="border-t-emerald-400" items={items.filter((i) => high(i) && covered(i))} onOpen={onOpen} />
                        <Quadrant
                            key={`c${kind}`}
                            title="En observación"
                            hint="Baja demanda · parcial o no cubierto"
                            tone="border-t-amber-300"
                            items={items.filter((i) => !high(i) && !covered(i))}
                            onOpen={onOpen}
                        />
                        <Quadrant key={`d${kind}`} title="Mantener" hint="Baja demanda · cubierto" tone="border-t-sky-300" items={items.filter((i) => !high(i) && covered(i))} onOpen={onOpen} />
                    </div>
                    <div className="rounded-2xl border bg-white p-4 shadow-sm dark:bg-slate-900">
                        <h3 className="font-semibold text-[#0A2540] dark:text-slate-100">Alta demanda y no cubierto ({urgent.length})</h3>
                        <p className="text-xs text-slate-500 dark:text-slate-400">Ningún curso los enseña, ni siquiera en parte.</p>
                        <ol className="mt-2 divide-y">
                            {urgent.map((i, n) => (
                                <li key={i.item_id} className="grid gap-1 py-3 sm:grid-cols-[2rem_minmax(0,1fr)_minmax(0,1fr)] sm:gap-4">
                                    <span className="hidden text-sm font-semibold text-slate-500 sm:block">{n + 1}</span>
                                    <div className="min-w-0">
                                        <button onClick={() => onOpen(i)} className="min-h-9 text-left font-medium text-[#0A2540] hover:underline dark:text-slate-100">
                                            {i.key}
                                        </button>
                                        <p className="text-sm text-slate-600 dark:text-slate-300">
                                            {pctText(i.pct)} de las ofertas ({nf.format(i.n)})
                                        </p>
                                    </div>
                                    <CoverageEvidence c={i} careerId={careerId} />
                                </li>
                            ))}
                            {urgent.length === 0 && <li className="py-3 text-sm text-slate-500">Ninguno en este filtro.</li>}
                        </ol>
                    </div>
                </>
            )}
        </section>
    );
}

/* ================= PERFIL POR NIVEL ================= */

const RANGE: Record<string, string> = {
    junior: "0 a 2 años, o título junior o practicante",
    semi_senior: "3 a 5 años",
    senior: "6 años o más",
    no_indica: "El aviso no pide años",
};

function LevelList({ title, items, cls, onOpen }: { title: string; items: LevelItem[]; cls: "requisito" | "funcion"; onOpen: OpenItem }) {
    return (
        <div>
            <h4 className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{title}</h4>
            <ul className="mt-1">
                {items.map((i) => (
                    <li key={(i.type ?? "") + i.key}>
                        <button
                            onClick={() => onOpen({ class: cls, item_id: i.item_id, type: i.type === "funcion" ? null : i.type, key: i.key })}
                            className="flex min-h-9 w-full items-center justify-between gap-2 rounded-lg px-1 py-1 text-left text-sm hover:bg-sky-50 dark:hover:bg-slate-800"
                        >
                            <span className="min-w-0 text-slate-700 dark:text-slate-300">{i.key}</span>
                            <b className="shrink-0 text-[#0A2540] dark:text-slate-100">{pctText(i.pct)}</b>
                        </button>
                    </li>
                ))}
                {items.length === 0 && <li className="px-1 text-sm text-slate-500">Sin datos</li>}
            </ul>
        </div>
    );
}

export function LevelsTab({ data, onOpen }: { data: LevelsData; onOpen: OpenItem }) {
    if (data.levels.length === 0 || data.levels.every((l) => l.n === 0)) {
        return <Note>El perfil por nivel todavía no está calculado para este semestre.</Note>;
    }
    return (
        <section className="space-y-4">
            <p className="text-sm text-slate-600 dark:text-slate-400">
                Qué se pide en cada nivel, según los años de experiencia mínimos del aviso. Los porcentajes son sobre las ofertas de cada nivel.
            </p>
            {data.peru && (
                <Note>
                    El perfil junior se inclina a Perú: aporta el {pctText(data.peru.junior)} de las ofertas junior y el {pctText(data.peru.total)} del total. Para comparar niveles sin ese efecto,
                    elige un ámbito.
                </Note>
            )}
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                {data.levels.map((l) => (
                    <div key={l.key} className={`min-w-0 space-y-4 rounded-2xl border bg-white p-4 shadow-sm dark:bg-slate-900 ${l.key === "no_indica" ? "border-dashed" : ""}`}>
                        <div>
                            <h3 className="text-lg font-bold text-[#0A2540] dark:text-slate-100">{l.name}</h3>
                            <p className="text-xs text-slate-500 dark:text-slate-400">{RANGE[l.key]}</p>
                            <p className="mt-1 text-sm text-slate-700 dark:text-slate-300">
                                <b>{nf.format(l.n)}</b> ofertas · {pctText(l.pct)}
                            </p>
                            {l.small && (
                                <p className="mt-2 flex items-center gap-1.5 rounded-lg bg-amber-50 px-2 py-1 text-xs font-medium text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                                    <AlertTriangle className="h-3.5 w-3.5 shrink-0" aria-hidden /> Muestra pequeña: menos de 20 ofertas
                                </p>
                            )}
                        </div>
                        <div className={`space-y-4 ${l.small ? "opacity-60" : ""}`}>
                            <LevelList title="Requisitos técnicos" items={l.technical} cls="requisito" onOpen={onOpen} />
                            <LevelList title="Habilidades blandas" items={l.soft} cls="requisito" onOpen={onOpen} />
                            <LevelList title="Idiomas" items={l.languages} cls="requisito" onOpen={onOpen} />
                            <LevelList title="Funciones" items={l.functions} cls="funcion" onOpen={onOpen} />
                        </div>
                    </div>
                ))}
            </div>
        </section>
    );
}
