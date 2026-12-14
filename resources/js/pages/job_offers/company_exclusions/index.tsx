import AppLayout from "@/layouts/app-layout";
import { type BreadcrumbItem } from "@/types";
import { usePage, Link } from "@inertiajs/react";
import { useState } from "react";
import axios from "axios";
import Swal from "sweetalert2";
import { Plus, Pencil, Eye, ShieldOff, X, AlertTriangle, ArrowLeft, RefreshCw, GraduationCap } from "lucide-react";
import { stickyFirstCol, tapArea, tapAreaCheckbox } from "@/lib/responsive";

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Ofertas de Empleo", href: "/job-offers" },
    { title: "Exclusión por empresa", href: "/job-offers/company-exclusions" },
];

type Exclusion = {
    id: number;
    company: string;
    match_mode: "exact" | "contains";
    source: string | null;
    reason: string;
    notes: string | null;
    is_active: boolean;
    origin: "seed" | "manual" | "sospechosa";
    matches_count: number | null;
    counted_at: string | null;
    marked: number;
    created_by: string | null;
};
type Suspect = {
    company: string;
    offers: number;
    counting: number;
    sources: string[];
    titles: { title: string; n: number }[];
    signals: Record<string, number>;
    max_score: number;
    last: string | null;
};
type Suspects = { computed_at: string; seconds: number; min_signals: number; companies: Suspect[]; offers: number } | null;

const fmt = (n: number | undefined | null) => (n ?? 0).toLocaleString("es-PE");
const ORIGIN = { seed: "semilla", manual: "manual", sospechosa: "sospechosa" } as const;
const SIGNAL_LABEL: Record<string, string> = {
    fees: "course fees", refund: "refund", guarantee: "job guarantee", programme: "programa / traineeship",
    payment: "pago / financiamiento", no_experience: "sin experiencia",
};
const btn = "px-4 py-2 rounded-md flex items-center gap-2 disabled:opacity-50 pointer-coarse:min-h-11";

export default function CompanyExclusionsIndex() {
    const props = usePage().props as any;
    const [exclusions, setExclusions] = useState<Exclusion[]>(props.exclusions);
    const [summary, setSummary] = useState(props.summary);
    const [suspects, setSuspects] = useState<Suspects>(props.suspects);
    const [tab, setTab] = useState<"list" | "suspects">("list");
    const [editing, setEditing] = useState<Partial<Exclusion> | null>(null);
    const [busy, setBusy] = useState<string | null>(null);
    const [examples, setExamples] = useState<{ e: Exclusion; rows: { title: string; source: string; n: number; last: string }[] } | null>(null);

    const fail = (e: any) => Swal.fire({ icon: "warning", title: "No se pudo completar", text: e.response?.data?.message ?? "Error" });
    const upsert = (x: Exclusion) => setExclusions((l) => (l.some((y) => y.id === x.id) ? l.map((y) => (y.id === x.id ? x : y)) : [...l, x]));
    const excluded = new Set(exclusions.filter((e) => e.is_active).map((e) => e.company.toLowerCase()));

    const apply = async (dry: boolean) => {
        if (!dry) {
            const ok = await Swal.fire({
                icon: "question", title: "Aplicar la exclusión por empresa",
                html: "Marca <b>no TI</b> las ofertas de las empresas activas (no borra nada; guarda el estado anterior) y devuelve al estado anterior las de empresas desactivadas. Después hay que recalcular los indicadores.",
                showCancelButton: true, confirmButtonText: "Aplicar", cancelButtonText: "Cancelar",
            });
            if (!ok.isConfirmed) return;
        }
        setBusy(dry ? "dry" : "apply");
        try {
            const { data } = await axios.post("/job-offers/company-exclusions/apply", { dry_run: dry });
            setExclusions(data.exclusions);
            setSummary(data.summary);
            const rows = (data.result.exclusions as any[]).filter((r) => r.new || r.reverted)
                .map((r) => `<tr><td class="text-left pr-3">${r.company}</td><td class="text-right pr-3">${fmt(r.new)}</td><td class="text-right">${fmt(r.reverted)}</td></tr>`).join("");
            Swal.fire({
                icon: dry ? "info" : "success", title: data.message, width: 640,
                html: rows ? `<table class="mx-auto text-sm"><tr><th class="text-left pr-3">Empresa</th><th class="pr-3">A marcar</th><th>A revertir</th></tr>${rows}</table>` : "Nada que cambiar.",
            });
        } catch (e) {
            fail(e);
        } finally {
            setBusy(null);
        }
    };

    const toggle = async (x: Exclusion) => {
        try {
            const { data } = await axios.patch(`/job-offers/company-exclusions/${x.id}/toggle`);
            upsert(data.exclusion);
            setSummary((s: any) => ({ ...s, pending_changes: true }));
            Swal.fire({ icon: "success", title: data.message, timer: 1800, showConfirmButton: false });
        } catch (e) {
            fail(e);
        }
    };

    const showExamples = async (x: Exclusion) => {
        try {
            const { data } = await axios.get(`/job-offers/company-exclusions/${x.id}/examples`);
            setExamples({ e: x, rows: data.examples });
        } catch (e) {
            fail(e);
        }
    };

    const refreshSuspects = async () => {
        setBusy("suspects");
        try {
            const { data } = await axios.post("/job-offers/company-exclusions/suspects");
            setSuspects(data.suspects);
        } catch (e) {
            fail(e);
        } finally {
            setBusy(null);
        }
    };

    const visibleSuspects = (suspects?.companies ?? []).filter((s) => !excluded.has(s.company.toLowerCase()));
    const tabs = [["list", `Empresas (${exclusions.length})`], ["suspects", `Sospechosas (${visibleSuspects.length})`]] as const;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <div className="p-4 sm:p-6 lg:p-8 bg-gray-50 dark:bg-gray-900 text-gray-900 dark:text-gray-100 min-h-screen space-y-5">
                <div className="flex flex-wrap items-center gap-3 border-b pb-4 dark:border-gray-700">
                    <Link href="/job-offers" aria-label="Volver a Empleos" className={`text-gray-500 hover:text-gray-800 ${tapArea}`}><ArrowLeft className="w-5 h-5" /></Link>
                    <h1 className="text-2xl font-semibold text-[#0C647A] dark:text-[#1CBCE8] flex items-center gap-2">
                        <GraduationCap className="w-6 h-6" /> Exclusión por empresa (cursos presentados como oferta)
                    </h1>
                    <div className="ml-auto flex flex-wrap gap-2">
                        <button onClick={() => setEditing({ match_mode: "exact", is_active: true, reason: "curso/formación pagada" })} className={`${btn} bg-[#1CBCE8] hover:bg-[#17A8D0] text-white`}>
                            <Plus className="w-4 h-4" /> Agregar empresa
                        </button>
                        <button disabled={!!busy} onClick={() => apply(true)} className={`${btn} border bg-white dark:bg-gray-800 dark:border-gray-700`}>
                            <Eye className="w-4 h-4" /> {busy === "dry" ? "Contando…" : "Simular"}
                        </button>
                        <button disabled={!!busy} onClick={() => apply(false)} className={`${btn} bg-[#0C647A] hover:bg-[#0a5466] text-white`}>
                            <ShieldOff className="w-4 h-4" /> {busy === "apply" ? "Aplicando…" : "Aplicar"}
                        </button>
                    </div>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-3 gap-3 text-sm">
                    <div className="rounded-lg border dark:border-gray-700 bg-white dark:bg-gray-800 p-3">
                        <div className="text-xs text-gray-500">Ofertas marcadas no TI por empresa</div>
                        <div className="text-2xl font-semibold">{fmt(summary.marked)}</div>
                        <div className="text-xs text-gray-500">{summary.last_applied ? `última aplicación: ${summary.last_applied}` : "aún no se aplicó"}</div>
                    </div>
                    <div className="rounded-lg border dark:border-gray-700 bg-white dark:bg-gray-800 p-3">
                        <div className="text-xs text-gray-500">Empresas activas</div>
                        <div className="text-2xl font-semibold">{exclusions.filter((e) => e.is_active).length} <span className="text-sm text-gray-500">de {exclusions.length}</span></div>
                    </div>
                    {summary.pending_changes ? (
                        <div className="rounded-lg border border-amber-400 bg-amber-50 dark:bg-amber-900/20 p-3 flex gap-2">
                            <AlertTriangle className="w-5 h-5 text-amber-600 shrink-0" />
                            <div>La lista cambió después de la última aplicación. Las ofertas NUEVAS ya usan la lista activa; para las existentes, usa <b>Aplicar</b>.</div>
                        </div>
                    ) : (
                        <div className="rounded-lg border dark:border-gray-700 bg-white dark:bg-gray-800 p-3 text-gray-600 dark:text-gray-300">
                            Las ofertas se guardan, pero quedan no TI y no cuentan en los indicadores. Nada se borra: desactivar una empresa y aplicar devuelve sus ofertas al estado anterior.
                        </div>
                    )}
                </div>

                <div className="flex flex-wrap gap-1 border-b dark:border-gray-700">
                    {tabs.map(([key, label]) => (
                        <button key={key} onClick={() => setTab(key)}
                            className={`shrink-0 whitespace-nowrap px-4 py-2 -mb-px border-b-2 ${tab === key ? "border-[#1CBCE8] text-[#0C647A] dark:text-[#1CBCE8] font-semibold" : "border-transparent text-gray-500"}`}>
                            {label}
                        </button>
                    ))}
                </div>

                {tab === "list" && (
                    <div className="overflow-x-auto border rounded-xl shadow bg-white dark:bg-gray-900 dark:border-gray-700">
                        <table className={`min-w-full text-sm ${stickyFirstCol}`}>
                            <thead className="bg-[#1CBCE8]/90 dark:bg-[#1CBCE8]/30 text-white dark:text-[#1CBCE8] uppercase text-xs">
                                <tr>
                                    <th className="px-3 py-2 text-left">Empresa</th><th className="px-3 py-2">Comparación</th><th className="px-3 py-2">Fuente</th>
                                    <th className="px-3 py-2 text-left">Motivo</th>
                                    <th className="px-3 py-2" title="Ofertas de la empresa (última aplicación)">Coinciden</th>
                                    <th className="px-3 py-2" title="Ofertas con marca vigente">Marcadas</th>
                                    <th className="px-3 py-2">Origen</th><th className="px-3 py-2">Activa</th><th className="px-3 py-2">Acciones</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                {exclusions.map((x) => (
                                    <tr key={x.id} className={x.is_active ? "" : "opacity-50"}>
                                        <td className="px-3 py-1.5 font-medium" title={x.notes ?? ""}>{x.company}</td>
                                        <td className="px-3 py-1.5 text-center text-xs">{x.match_mode === "contains" ? "contiene" : "exacta"}</td>
                                        <td className="px-3 py-1.5 text-center text-xs">{x.source ?? "todas"}</td>
                                        <td className="px-3 py-1.5">{x.reason}</td>
                                        <td className="px-3 py-1.5 text-right" title={x.counted_at ? `contado el ${x.counted_at}` : "aún no aplicada"}>{x.matches_count === null ? "—" : fmt(x.matches_count)}</td>
                                        <td className="px-3 py-1.5 text-right">{fmt(x.marked)}</td>
                                        <td className="px-3 py-1.5 text-center text-xs">{ORIGIN[x.origin] ?? x.origin}</td>
                                        <td className="px-3 py-1.5 text-center"><label className={tapAreaCheckbox}><input type="checkbox" aria-label="Activa" checked={x.is_active} onChange={() => toggle(x)} /></label></td>
                                        <td className="px-3 py-1.5 whitespace-nowrap">
                                            <button onClick={() => showExamples(x)} className="text-[#1CBCE8] hover:underline mr-3 inline-flex items-center gap-1"><Eye className="w-4 h-4" /> ofertas</button>
                                            <button onClick={() => setEditing(x)} title="Editar"><Pencil className="w-4 h-4 inline" /></button>
                                        </td>
                                    </tr>
                                ))}
                                {!exclusions.length && <tr><td colSpan={9} className="px-3 py-4 text-center text-gray-500">Sin empresas en la lista.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                )}

                {tab === "suspects" && (
                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            <p className="text-gray-600 dark:text-gray-300">
                                Ofertas con descripción y {suspects?.min_signals ?? 3} o más señales de curso (course fees, refund, job guarantee, programa o traineeship, pago o
                                financiamiento, "no experience required"), de empresas que no están en la lista. <b>Solo para revisar</b>: nada se excluye hasta agregar la empresa y aplicar.
                            </p>
                            <button disabled={!!busy} onClick={refreshSuspects} className={`${btn} border bg-white dark:bg-gray-800 dark:border-gray-700 ml-auto`}>
                                <RefreshCw className={`w-4 h-4 ${busy === "suspects" ? "animate-spin" : ""}`} /> {busy === "suspects" ? "Recalculando…" : "Recalcular"}
                            </button>
                        </div>
                        <div className="text-xs text-gray-500">
                            {suspects ? `Calculado el ${suspects.computed_at} (${suspects.seconds} s).` : "Aún no se calculó: usa Recalcular (recorre las ofertas con descripción)."}
                        </div>
                        {suspects && (
                            <div className="overflow-x-auto border rounded-xl shadow bg-white dark:bg-gray-900 dark:border-gray-700">
                                <table className={`min-w-full text-sm ${stickyFirstCol}`}>
                                    <thead className="bg-[#1CBCE8]/90 dark:bg-[#1CBCE8]/30 text-white dark:text-[#1CBCE8] uppercase text-xs">
                                        <tr>
                                            <th className="px-3 py-2 text-left">Empresa</th><th className="px-3 py-2">Ofertas</th><th className="px-3 py-2" title="No son no TI: cuentan en los indicadores">Cuentan</th>
                                            <th className="px-3 py-2 text-left">Títulos más frecuentes</th><th className="px-3 py-2 text-left">Señales</th>
                                            <th className="px-3 py-2">Fuentes</th><th className="px-3 py-2">Última</th><th className="px-3 py-2"></th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                        {visibleSuspects.map((s) => (
                                            <tr key={s.company}>
                                                <td className="px-3 py-1.5 font-medium">{s.company}</td>
                                                <td className="px-3 py-1.5 text-right">{fmt(s.offers)}</td>
                                                <td className="px-3 py-1.5 text-right">{fmt(s.counting)}</td>
                                                <td className="px-3 py-1.5 text-xs">{s.titles.map((t) => `${t.title} (${t.n})`).join(" · ")}</td>
                                                <td className="px-3 py-1.5 text-xs">
                                                    {Object.entries(s.signals).filter(([, n]) => n > 0).map(([k, n]) => (
                                                        <span key={k} className="inline-block mr-1 mb-0.5 px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">{SIGNAL_LABEL[k] ?? k} {n}</span>
                                                    ))}
                                                </td>
                                                <td className="px-3 py-1.5 text-center text-xs">{s.sources.join(", ")}</td>
                                                <td className="px-3 py-1.5 text-center text-xs whitespace-nowrap">{s.last ?? "—"}</td>
                                                <td className="px-3 py-1.5 whitespace-nowrap">
                                                    <button onClick={() => setEditing({ company: s.company, match_mode: "exact", is_active: true, reason: "curso/formación pagada", notes: `Sospechosa: ${s.offers} ofertas con ${suspects.min_signals}+ señales (${suspects.computed_at}).` })}
                                                        className="text-[#0C647A] dark:text-[#1CBCE8] hover:underline inline-flex items-center gap-1">
                                                        <Plus className="w-4 h-4" /> agregar a la lista
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                        {!visibleSuspects.length && <tr><td colSpan={8} className="px-3 py-4 text-center text-gray-500">Ninguna empresa sospechosa fuera de la lista.</td></tr>}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                )}
            </div>

            {editing && (
                <ExclusionModal value={editing} fromSuspects={tab === "suspects"} onClose={() => setEditing(null)}
                    onSaved={(x, message) => {
                        upsert(x);
                        setSummary((s: any) => ({ ...s, pending_changes: true }));
                        setEditing(null);
                        Swal.fire({ icon: "success", title: message, timer: 2000, showConfirmButton: false });
                    }} />
            )}

            {examples && (
                <div className="fixed inset-0 bg-black/60 flex items-center justify-center z-50 p-4">
                    <div className="bg-white dark:bg-gray-900 rounded-xl shadow-lg p-6 w-full max-w-3xl max-h-[92vh] overflow-y-auto border dark:border-gray-700 max-sm:fixed max-sm:inset-0 max-sm:m-0 max-sm:h-dvh max-sm:max-h-dvh max-sm:w-full max-sm:max-w-none max-sm:rounded-none">
                        <div className="flex justify-between items-center mb-3">
                            <h2 className="text-lg font-bold">Ofertas de {examples.e.company}</h2>
                            <button onClick={() => setExamples(null)} aria-label="Cerrar" className="p-2 hover:bg-gray-200 dark:hover:bg-gray-700 rounded-full"><X className="w-5 h-5" /></button>
                        </div>
                        <table className="min-w-full text-sm">
                            <thead className="text-xs uppercase text-gray-500"><tr><th className="text-left py-1">Título</th><th>Fuente</th><th className="text-right">Ofertas</th><th className="text-right">Última</th></tr></thead>
                            <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                {examples.rows.map((r, i) => (
                                    <tr key={i}><td className="py-1">{r.title}</td><td className="text-center text-xs">{r.source}</td><td className="text-right">{fmt(r.n)}</td><td className="text-right text-xs">{r.last}</td></tr>
                                ))}
                                {!examples.rows.length && <tr><td colSpan={4} className="py-3 text-center text-gray-500">Sin ofertas con ese nombre.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}

/** Agregar o editar una empresa de la lista. */
function ExclusionModal({ value, fromSuspects, onClose, onSaved }: {
    value: Partial<Exclusion>; fromSuspects: boolean; onClose: () => void; onSaved: (x: Exclusion, message: string) => void;
}) {
    const sources: string[] = (usePage().props as any).sources ?? [];
    const [form, setForm] = useState({
        company: value.company ?? "", match_mode: value.match_mode ?? "exact", source: value.source ?? "",
        reason: value.reason ?? "curso/formación pagada", notes: value.notes ?? "", is_active: value.is_active ?? true,
    });
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const set = (k: string, v: any) => setForm((f) => ({ ...f, [k]: v }));

    const save = async () => {
        setSaving(true);
        setError(null);
        try {
            const { data } = value.id
                ? await axios.put(`/job-offers/company-exclusions/${value.id}`, form)
                : await axios.post("/job-offers/company-exclusions", { ...form, from_suspects: fromSuspects });
            onSaved(data.exclusion, data.message);
        } catch (e: any) {
            setError(e.response?.data?.message ?? "Error");
        } finally {
            setSaving(false);
        }
    };

    const input = "w-full border rounded-lg px-3 py-2 dark:bg-gray-800 dark:border-gray-700";

    return (
        <div className="fixed inset-0 bg-black/60 flex items-center justify-center z-50 p-4">
            <div className="bg-white dark:bg-gray-900 rounded-xl shadow-lg p-6 w-full max-w-lg border dark:border-gray-700 space-y-3 max-sm:fixed max-sm:inset-0 max-sm:m-0 max-sm:h-dvh max-sm:max-w-none max-sm:rounded-none max-sm:overflow-y-auto">
                <div className="flex justify-between items-center">
                    <h2 className="text-lg font-bold">{value.id ? "Editar empresa" : "Agregar empresa"}</h2>
                    <button onClick={onClose} aria-label="Cerrar" className="p-2 hover:bg-gray-200 dark:hover:bg-gray-700 rounded-full"><X className="w-5 h-5" /></button>
                </div>
                <label className="block text-sm">Empresa (como aparece en las ofertas)
                    <input className={input} value={form.company} onChange={(e) => set("company", e.target.value)} />
                </label>
                <div className="grid grid-cols-2 gap-3">
                    <label className="block text-sm">Comparación
                        <select className={input} value={form.match_mode} onChange={(e) => set("match_mode", e.target.value)}>
                            <option value="exact">Nombre exacto</option><option value="contains">Contiene el texto</option>
                        </select>
                    </label>
                    <label className="block text-sm">Fuente
                        <select className={input} value={form.source} onChange={(e) => set("source", e.target.value)}>
                            <option value="">Todas</option>{sources.map((s) => <option key={s}>{s}</option>)}
                        </select>
                    </label>
                </div>
                <label className="block text-sm">Motivo
                    <input className={input} value={form.reason} onChange={(e) => set("reason", e.target.value)} />
                </label>
                <label className="block text-sm">Notas
                    <textarea className={input} rows={3} value={form.notes} onChange={(e) => set("notes", e.target.value)} />
                </label>
                <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.is_active} onChange={(e) => set("is_active", e.target.checked)} /> Activa</label>
                {form.match_mode === "contains" && <p className="text-xs text-amber-700 dark:text-amber-300">"Contiene" marca toda empresa cuyo nombre incluya el texto: revisa las ofertas antes de aplicar.</p>}
                {error && <p className="text-sm text-red-600">{error}</p>}
                <div className="flex justify-end gap-2 pt-2">
                    <button onClick={onClose} className="px-4 py-2 rounded-md border dark:border-gray-700">Cancelar</button>
                    <button disabled={saving || form.company.trim().length < 3} onClick={save} className="px-4 py-2 rounded-md bg-[#0C647A] hover:bg-[#0a5466] text-white disabled:opacity-50">
                        {saving ? "Guardando…" : "Guardar"}
                    </button>
                </div>
            </div>
        </div>
    );
}
