// Pestaña "Catálogo de roles" (Bloque 12): los roles que pide el mercado TI, con su carrera ISIL. El área usuaria
// los revisa en Excel (descargar → revisar → cargar → ver cambios → aplicar). Al aplicar,
// se reclasifican con IA solo los títulos afectados (cola default).
import axios from "axios";
import Swal from "sweetalert2";
import { useEffect, useMemo, useRef, useState } from "react";
import { AlertTriangle, BadgeCheck, Briefcase, CheckCircle2, Coins, Download, GraduationCap, Hourglass, Search, Sparkles, Upload, Users } from "lucide-react";
import { fmt } from "./shared";
import { HelpButton, Info, Intro, Pills, SectionTitle, StatCard, btnPrimary, btnSecondary, card, muted, strong } from "./ui";

type Row = {
    id: number; name: string; family: string; kind: "carrera" | "emergente" | "transversal"; kind_label: string;
    career: string | null; career2: string | null; description: string | null; examples: string | null; rationale: string | null;
    status: "propuesto" | "aprobado" | "rechazado"; status_label: string; active: boolean; review_note: string | null;
    reviewed_by: string | null; reviewed_at: string | null;
};
type Preview = {
    token: string; sin_cambios: number;
    reclasificar: { titulos: number; ofertas: number; usd: number };
    nuevos: { row: number; name: string; career: string; kind: string }[];
    cambios: { id: number; row: number; name: string; changes: { field: string; old: string; new: string }[] }[];
    errores: { row: number; name: string; errors: string[] }[];
};

const STATUS_BADGE: Record<string, string> = {
    propuesto: "bg-amber-400/15 text-amber-700 dark:text-amber-300",
    aprobado: "bg-teal-400/15 text-teal-700 dark:text-teal-300",
    rechazado: "bg-slate-400/15 text-slate-600 dark:text-slate-300",
};
const KIND_BADGE: Record<string, string> = {
    emergente: "bg-orange-400/15 text-orange-700 dark:text-orange-300",
    transversal: "bg-slate-400/15 text-slate-600 dark:text-slate-300",
};
const usd = (n: number) => `${n.toLocaleString("es-PE", { minimumFractionDigits: 2, maximumFractionDigits: 2 })} USD`;

export default function RolesPanel() {
    const [data, setData] = useState<any>(null);
    const [view, setView] = useState<"carrera" | "emergente" | "transversal" | "todos">("carrera");
    const [career, setCareer] = useState("");
    const [status, setStatus] = useState("");
    const [q, setQ] = useState("");
    const [preview, setPreview] = useState<Preview | null>(null);
    const [busy, setBusy] = useState(false);
    const fileRef = useRef<HTMLInputElement>(null);

    const load = () => axios.get("/ai-classification/roles").then((r) => setData(r.data));
    useEffect(() => { load(); }, []);

    const rows: Row[] = data?.rows ?? [];
    const careers = useMemo(() => [...new Set(rows.map((r) => r.career).filter(Boolean) as string[])].sort(), [rows]);
    const filtered = rows.filter((r) =>
        (view === "todos" || r.kind === view)
        && (!career || r.career === career || r.career2 === career)
        && (!status || r.status === status)
        && (!q || `${r.name} ${r.examples ?? ""} ${r.family}`.toLowerCase().includes(q.toLowerCase())));
    const groups = useMemo(() => {
        const g = new Map<string, Row[]>();
        for (const r of filtered) {
            const k = view === "carrera" ? (r.career ?? "Sin carrera") : r.family;
            g.set(k, [...(g.get(k) ?? []), r]);
        }
        return [...g.entries()].sort((a, b) => a[0].localeCompare(b[0]));
    }, [filtered, view]);

    const upload = async (f: File) => {
        const form = new FormData();
        form.append("file", f);
        setBusy(true);
        try {
            const r = await axios.post("/ai-classification/roles/excel/preview", form);
            setPreview(r.data);
        } catch (e: any) {
            Swal.fire("No se pudo leer el Excel", e?.response?.data?.message ?? "Revisa que sea el archivo descargado del módulo.", "error");
        } finally {
            setBusy(false);
            if (fileRef.current) fileRef.current.value = "";
        }
    };
    const apply = async () => {
        if (!preview) return;
        setBusy(true);
        try {
            const r = await axios.post("/ai-classification/roles/excel/apply", { token: preview.token });
            setPreview(null);
            await load();
            Swal.fire("Cambios guardados", r.data.message, "success");
        } catch (e: any) {
            Swal.fire("No se aplicaron los cambios", e?.response?.data?.message ?? "Error inesperado", "error");
        } finally {
            setBusy(false);
        }
    };

    if (!data) return <div className={`${card} p-6 ${muted}`}>Cargando el catálogo…</div>;
    const s = data.stats;
    const est = data.estimate;

    return (
        <div className="space-y-6">
            <Intro>
                Estos son los roles que pide el mercado de TI, cada uno con la carrera ISIL que mejor lo forma. Con esta lista la IA
                asigna un rol a cada oferta para el indicador <b>"Hallazgos por rol"</b>. Revísala en Excel y vuelve a cargarla: al
                guardar, la IA reclasifica solo los títulos de los roles que cambiaron.
            </Intro>

            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard icon={Briefcase} tone="teal" label="Roles en el catálogo" value={s.total}
                    help="Roles activos. Los rechazados no se borran: quedan inactivos y no se usan." detail={`${s.con_carrera} con carrera ISIL`} />
                <StatCard icon={Hourglass} tone="amber" label="Por revisar" value={s.por_revisar}
                    help="Roles en estado Propuesto: falta que el área usuaria los apruebe, corrija o rechace." />
                <StatCard icon={BadgeCheck} tone="teal" label="Aprobados" value={s.aprobados}
                    help="Roles que el área usuaria ya revisó y aprobó." detail={s.rechazados ? `${s.rechazados} rechazados` : undefined} />
                <StatCard icon={Sparkles} tone="rose" label="Oportunidad emergente" value={s.emergentes}
                    help="Roles que ninguna carrera ISIL cubre. En el indicador aparecerán como 'Oportunidad emergente'."
                    detail={`${s.transversales} transversales (no cuentan como emergentes)`} />
            </div>

            <div className={`${card} space-y-4 p-5`}>
                <SectionTitle icon={Users} title="Revisar el catálogo en Excel"
                    help="El Excel trae listas desplegables para el tipo, las carreras y el estado, y una hoja con las competencias de cada malla como referencia." />
                <ol className={`list-decimal space-y-1 pl-5 text-sm ${muted}`}>
                    <li>Descarga el Excel con el catálogo actual.</li>
                    <li>Cambia lo que haga falta: carrera principal y secundaria, nombre, estado (Aprobado / Rechazado) y un comentario. Para agregar un rol, escribe una fila nueva sin ID.</li>
                    <li>Cárgalo aquí: verás los cambios y los errores antes de guardar nada.</li>
                </ol>
                <div className="flex flex-wrap items-center gap-3">
                    <HelpButton help="Descarga el catálogo actual con sus listas desplegables." className={btnPrimary}
                        onClick={() => { window.location.href = "/ai-classification/roles/excel"; }}>
                        <Download className="h-4 w-4" />Descargar Excel para revisar
                    </HelpButton>
                    <HelpButton help="Sube el Excel revisado. Primero verás qué cambia; nada se guarda hasta que confirmes." className={btnSecondary}
                        disabled={busy} onClick={() => fileRef.current?.click()}>
                        <Upload className="h-4 w-4" />{busy ? "Leyendo…" : "Cargar Excel revisado"}
                    </HelpButton>
                    <input ref={fileRef} type="file" accept=".xlsx" className="hidden" onChange={(e) => e.target.files?.[0] && upload(e.target.files[0])} />
                    {s.last_change && <span className={`text-xs ${muted}`}>Último cambio: {s.last_change.user}, {s.last_change.at}</span>}
                </div>

                {preview && (
                    <div className="space-y-3 rounded-xl border border-teal-400/50 bg-teal-50/50 p-4 dark:bg-[#0A2540]">
                        <p className={`text-sm font-semibold ${strong}`}>
                            Cambios encontrados: {preview.cambios.length} roles modificados · {preview.nuevos.length} nuevos · {preview.sin_cambios} sin cambios
                            {preview.errores.length > 0 && <span className="text-rose-600"> · {preview.errores.length} filas con errores</span>}
                        </p>
                        {preview.errores.length > 0 && (
                            <div className="space-y-1 rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950/30 dark:text-rose-300">
                                <p className="flex items-center gap-2 font-semibold"><AlertTriangle className="h-4 w-4" />Corrige estas filas en el Excel y vuelve a cargarlo:</p>
                                {preview.errores.map((e) => <p key={e.row}>Fila {e.row} ({e.name || "sin nombre"}): {e.errors.join("; ")}</p>)}
                            </div>
                        )}
                        <div className="max-h-80 space-y-2 overflow-auto text-sm">
                            {preview.cambios.map((c) => (
                                <div key={c.id}>
                                    <b className={strong}>{c.name}</b>
                                    {c.changes.map((x) => <p key={x.field} className={muted}>· {x.field}: {x.old} → <b className={strong}>{x.new}</b></p>)}
                                </div>
                            ))}
                            {preview.nuevos.map((n) => <p key={n.row}><b className={strong}>Nuevo: {n.name}</b> <span className={muted}>({n.kind}; {n.career})</span></p>)}
                        </div>
                        {preview.reclasificar.titulos + preview.reclasificar.ofertas > 0 && (
                            <p className={`text-sm ${muted}`}>
                                Al aplicar, la IA reclasificará <b className={strong}>{fmt(preview.reclasificar.titulos + preview.reclasificar.ofertas)} títulos</b>{" "}
                                afectados (costo estimado: {preview.reclasificar.usd.toLocaleString("es-PE", { maximumFractionDigits: 3 })} USD).
                            </p>
                        )}
                        <div className="flex gap-3">
                            <button className={btnPrimary} disabled={busy || preview.errores.length > 0 || (!preview.cambios.length && !preview.nuevos.length)} onClick={apply}>
                                <CheckCircle2 className="h-4 w-4" />Aplicar cambios
                            </button>
                            <button className={btnSecondary} onClick={() => setPreview(null)}>Cancelar</button>
                        </div>
                    </div>
                )}
            </div>

            {est && (
                <div className={`${card} flex flex-wrap items-center gap-4 p-5`}>
                    <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-400/15 text-amber-600"><Coins className="h-5 w-5" /></span>
                    <div className="text-sm">
                        <p className={`font-semibold ${strong}`}>Costo estimado de asignar los roles con IA <Info text="Cálculo sin llamar a la IA: títulos TI distintos × el prompt con este catálogo. El histórico va con la Batch API (mitad de precio); lo nuevo, a diario. Se recalcula con 'roles:catalog --estimate'." /></p>
                        <p className={muted}>
                            Histórico: <b className={strong}>{usd(est.historico.usd)}</b> ({fmt(est.titulos_ti)} títulos de {fmt(est.ofertas_ti)} ofertas TI) ·
                            Cada mes: <b className={strong}>{usd(est.mensual.usd)}</b> (≈ {fmt(est.titulos_nuevos_mes)} títulos nuevos) · calculado el {est.calculado}
                        </p>
                    </div>
                </div>
            )}

            <div className={`${card} space-y-4 p-5`}>
                <SectionTitle icon={GraduationCap} title="Roles por carrera"
                    help="Con carrera: agrupados por carrera principal. Emergentes y transversales: agrupados por familia." />
                <div className="flex flex-wrap items-center gap-3">
                    <Pills value={view} onChange={setView} options={[["carrera", "Con carrera ISIL"], ["emergente", "Oportunidad emergente"], ["transversal", "Transversales"], ["todos", "Todos"]] as const} />
                    <select value={career} onChange={(e) => setCareer(e.target.value)} className="rounded-xl border px-3 py-2 text-sm dark:bg-[#0F2A3A] dark:border-[#1E3A4A]">
                        <option value="">Todas las carreras</option>
                        {careers.map((c) => <option key={c}>{c}</option>)}
                    </select>
                    <select value={status} onChange={(e) => setStatus(e.target.value)} className="rounded-xl border px-3 py-2 text-sm dark:bg-[#0F2A3A] dark:border-[#1E3A4A]">
                        <option value="">Todos los estados</option>
                        <option value="propuesto">Por revisar</option>
                        <option value="aprobado">Aprobados</option>
                        <option value="rechazado">Rechazados</option>
                    </select>
                    <label className="relative">
                        <Search className="absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
                        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar rol o título de ejemplo"
                            className="rounded-xl border py-2 pl-9 pr-3 text-sm dark:bg-[#0F2A3A] dark:border-[#1E3A4A]" />
                    </label>
                    <span className={`text-sm ${muted}`}>{filtered.length} roles</span>
                </div>

                {groups.map(([g, list]) => (
                    <div key={g} className="space-y-2">
                        <h3 className={`text-base font-bold ${strong}`}>{g} <span className={`text-sm font-normal ${muted}`}>· {list.length}</span></h3>
                        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                            {list.map((r) => (
                                <div key={r.id} className={`rounded-xl border p-4 dark:border-[#1E3A4A] ${r.active ? "" : "opacity-60"}`}>
                                    <div className="flex items-start gap-2">
                                        <span className={`font-semibold ${strong}`}>{r.name}</span>
                                        <span className={`ml-auto shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold ${STATUS_BADGE[r.status]}`}>{r.status_label}</span>
                                    </div>
                                    <div className="mt-1 flex flex-wrap gap-1.5 text-xs">
                                        {r.kind !== "carrera" && <span className={`rounded-full px-2 py-0.5 font-semibold ${KIND_BADGE[r.kind]}`}>{r.kind_label}</span>}
                                        {r.career && <span className="rounded-full bg-teal-400/15 px-2 py-0.5 font-semibold text-teal-700 dark:text-teal-300">{r.career}</span>}
                                        {r.career2 && <span className="rounded-full border px-2 py-0.5 text-slate-600 dark:border-[#1E3A4A] dark:text-slate-300">{r.kind === "carrera" ? "también: " : "afín: "}{r.career2}</span>}
                                    </div>
                                    {r.description && <p className={`mt-2 text-sm ${muted}`}>{r.description}</p>}
                                    {r.examples && <p className={`mt-1 text-xs ${muted}`}><b>Ejemplos:</b> {r.examples}</p>}
                                    {r.rationale && <p className={`mt-1 text-xs ${muted}`}><b>Por qué esta carrera:</b> {r.rationale}</p>}
                                    {r.review_note && <p className="mt-1 text-xs text-amber-700 dark:text-amber-300"><b>Revisión:</b> {r.review_note}{r.reviewed_by ? ` (${r.reviewed_by}, ${r.reviewed_at})` : ""}</p>}
                                </div>
                            ))}
                        </div>
                    </div>
                ))}
                {groups.length === 0 && <p className={`text-sm ${muted}`}>Ningún rol coincide con los filtros.</p>}
            </div>
        </div>
    );
}
