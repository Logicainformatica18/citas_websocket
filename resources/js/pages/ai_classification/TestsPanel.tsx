import axios from "axios";
import Swal from "sweetalert2";
import { useState } from "react";
import { ArrowRight, CheckCircle2, ChevronDown, ChevronUp, Clock, ExternalLink, Loader2, Plus, RefreshCw, XCircle } from "lucide-react";
import PromptEditor from "./PromptEditor";
import { StatusBadge, activateVersion } from "./PromptsPanel";
import { fmt, fmtDate, person, type Prompt } from "./shared";
import { Info, Pills, btnPrimary, btnSecondary, card, muted, strong } from "./ui";

const CLS: Record<string, string> = { ti: "De TI", no_ti: "No es de TI", dudosa: "Por revisar", relevante: "Relevante", ruido: "Ruido" };
const cls = (c?: string | null) => (c ? CLS[c] ?? c : "sin respuesta");

function Step({ n, title, help, children, done }: { n: number; title: string; help: string; children: React.ReactNode; done?: boolean }) {
    return (
        <section className={`${card} p-6`}>
            <div className="flex items-start gap-4">
                <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-bold ${done ? "bg-teal-400 text-white" : "bg-teal-400/15 text-teal-700 dark:text-teal-300"}`}>
                    {done ? <CheckCircle2 className="h-5 w-5" /> : n}
                </span>
                <div className="flex-1 space-y-3">
                    <div>
                        <h2 className={`text-lg font-bold ${strong}`}>{n}. {title}</h2>
                        <p className={`text-sm ${muted}`}>{help}</p>
                    </div>
                    {children}
                </div>
            </div>
        </section>
    );
}

export default function TestsPanel({ prompts, models, tests, onTests, onPrompts }: {
    prompts: Prompt[]; models: string[]; tests: any[]; onTests: (t: any[]) => void; onPrompts: (p: Prompt[]) => void;
}) {
    const [kind, setKind] = useState<"offers" | "trends">("offers");
    const prompt = prompts.find((p) => p.kind === kind)!;
    const active = prompt.versions.find((v) => v.id === prompt.active_version_id);
    const drafts = prompt.versions.filter((v) => v.status === "borrador");
    const [draftId, setDraftId] = useState<number | null>(drafts[0]?.id ?? null);
    const [creating, setCreating] = useState(false);
    const [size, setSize] = useState(100);
    const [open, setOpen] = useState<number | null>(null);
    const [loading, setLoading] = useState(false);
    const noun = kind === "offers" ? "ofertas" : "artículos";
    const draft = drafts.find((d) => d.id === draftId) ?? null;

    const switchKind = (k: "offers" | "trends") => {
        setKind(k); setCreating(false);
        setDraftId(prompts.find((p) => p.kind === k)!.versions.find((v) => v.status === "borrador")?.id ?? null);
    };
    const refresh = async () => {
        setLoading(true);
        try { onTests((await axios.get("/ai-classification/tests")).data); } finally { setLoading(false); }
    };
    const start = async () => {
        if (!draft) return;
        try {
            const { data } = await axios.post("/ai-classification/tests", { version_id: draft.id, sample_size: size });
            onTests(data.tests);
            Swal.fire({ icon: "success", title: "Prueba registrada", text: `Se comparará con ${size} ${noun} en la próxima actualización diaria. No cambia ninguna clasificación.` });
        } catch (e: any) {
            Swal.fire({ icon: "error", title: "No se pudo registrar", text: e.response?.data?.message ?? e.message });
        }
    };

    const mine = tests.filter((t) => t.kind === kind);

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-center gap-4">
                <p className={`flex-1 min-w-72 text-[15px] leading-relaxed ${muted}`}>
                    Antes de activar un cambio en las instrucciones, compruébalo: la IA clasifica una misma muestra con la versión vigente y
                    con tu borrador, y te muestra en qué casos cambiaría la decisión. <b>Probar no cambia ninguna clasificación.</b>
                </p>
                <Pills value={kind} onChange={switchKind} options={[["offers", "Ofertas de empleo"], ["trends", "Reportes de tendencias"]] as const} />
            </div>

            <Step n={1} title="Edita el prompt" done={!!draft && !creating}
                help="Elige un borrador que ya guardaste o crea uno nuevo a partir de las instrucciones vigentes.">
                {creating ? (
                    <PromptEditor kind={kind} models={models} initial={{ body: active?.body ?? "", model: active?.model ?? models[0] }}
                        onCancel={() => setCreating(false)}
                        onSaved={(p, id) => { onPrompts(p); setDraftId(id); setCreating(false); }} />
                ) : (
                    <div className="space-y-2">
                        {drafts.length === 0 && <p className={`text-sm ${muted}`}>Todavía no hay borradores de {kind === "offers" ? "ofertas" : "tendencias"}.</p>}
                        {drafts.map((d) => (
                            <label key={d.id} className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm transition hover:border-teal-400 dark:border-[#1E3A4A] ${draftId === d.id ? "border-teal-400 bg-teal-50 dark:bg-[#0A2540]" : ""}`}>
                                <input type="radio" className="mt-1 accent-teal-500" checked={draftId === d.id} onChange={() => setDraftId(d.id)} />
                                <span className="flex-1">
                                    <span className={`font-bold ${strong}`}>Versión {d.version}</span> <StatusBadge v={d} />
                                    <span className={`block text-xs ${muted}`}>{fmtDate(d.created_at)} · {person(d.created_by)}</span>
                                    <span className="block">{d.note || <span className={muted}>Sin nota</span>}</span>
                                </span>
                            </label>
                        ))}
                        <span className="inline-flex items-center gap-1">
                            <button onClick={() => setCreating(true)} className={btnSecondary}><Plus className="h-4 w-4" />Crear un borrador nuevo</button>
                            <Info text="Abre una copia de las instrucciones vigentes para que la cambies." />
                        </span>
                    </div>
                )}
            </Step>

            <Step n={2} title="Elige la muestra" done={mine.some((t) => t.draft_version_id === draftId)}
                help={`Se toman ${noun} al azar y se clasifican con las dos versiones. Más ${noun} dan una comparación más confiable; cuesta unos centavos.`}>
                <div className="flex flex-wrap items-center gap-4">
                    <input type="range" min={50} max={200} step={10} value={size} onChange={(e) => setSize(Number(e.target.value))} className="w-64 accent-teal-500" />
                    <span className={`text-2xl font-extrabold ${strong}`}>{size}</span><span className={muted}>{noun}</span>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <button onClick={start} disabled={!draft} className={btnPrimary}><ArrowRight className="h-4 w-4" />Iniciar la prueba</button>
                    <Info text="La prueba se ejecuta en la próxima actualización diaria (o antes, si el equipo técnico la lanza). Los resultados aparecen en el paso 3." />
                    {!draft && <span className={`text-sm ${muted}`}>Primero elige o crea un borrador en el paso 1.</span>}
                    {draft && <span className={`text-sm ${muted}`}>Vigente (versión {active?.version}) contra borrador (versión {draft.version}).</span>}
                </div>
            </Step>

            <Step n={3} title="Revisa los resultados"
                help="Cuántas decisiones cambiarían con el borrador y cuáles. Si los cambios te parecen correctos, activa el borrador.">
                <button onClick={refresh} disabled={loading} className={btnSecondary}><RefreshCw className={`h-4 w-4 ${loading ? "animate-spin" : ""}`} />Ver si hay resultados nuevos</button>
                {mine.length === 0 && <p className={`text-sm ${muted}`}>Todavía no hay pruebas de {kind === "offers" ? "ofertas" : "tendencias"}.</p>}
                <ul className="space-y-3">
                    {mine.map((t) => {
                        const changed = t.result ? t.result.compared - t.result.same : 0;
                        const draftV = prompt.versions.find((v) => v.id === t.draft_version_id);
                        return (
                            <li key={t.id} className="rounded-xl border p-4 text-sm dark:border-[#1E3A4A]">
                                <div className="flex flex-wrap items-center gap-2">
                                    {t.status === "terminada" ? <CheckCircle2 className="h-5 w-5 text-teal-500" />
                                        : t.status === "fallida" ? <XCircle className="h-5 w-5 text-rose-500" />
                                        : t.status === "en_curso" ? <Loader2 className="h-5 w-5 animate-spin text-teal-500" /> : <Clock className="h-5 w-5 text-amber-500" />}
                                    <span className={`font-bold ${strong}`}>Borrador versión {t.draft_version} frente a la versión {t.base_version}</span>
                                    <span className={`text-xs ${muted}`}>{fmtDate(t.created_at)} · {person(t.created_by)}</span>
                                </div>
                                <p className="mt-2 text-base">
                                    {t.status === "terminada" && t.result && <>Cambiaría la clasificación de <b>{fmt(changed)} de {fmt(t.result.compared)}</b> {noun} ({fmt(t.result.same)} quedan igual).</>}
                                    {t.status === "pendiente" && <>En espera: se ejecutará en la próxima actualización diaria con {fmt(t.sample_size)} {noun}.</>}
                                    {t.status === "en_curso" && <>Ejecutándose ahora…</>}
                                    {t.status === "fallida" && <>No se pudo completar. Vuelve a intentarlo o avisa al equipo técnico.</>}
                                </p>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {t.result && changed > 0 && (
                                        <button onClick={() => setOpen(open === t.id ? null : t.id)} className={btnSecondary}>
                                            {open === t.id ? <ChevronUp className="h-4 w-4" /> : <ChevronDown className="h-4 w-4" />}{open === t.id ? "Ocultar los cambios" : "Ver los cambios"}
                                        </button>
                                    )}
                                    {t.status === "terminada" && draftV && draftV.status !== "activa" && (
                                        <span className="inline-flex items-center gap-1">
                                            <button onClick={() => activateVersion(draftV, false, onPrompts)} className={btnPrimary}><CheckCircle2 className="h-4 w-4" />Activar este borrador</button>
                                            <Info text="La IA usará el borrador desde la próxima clasificación diaria. Lo ya clasificado no cambia." />
                                        </span>
                                    )}
                                </div>
                                {open === t.id && t.result && (
                                    <ul className="mt-3 space-y-2">
                                        {t.result.items.filter((i: any) => i.base?.c !== i.draft?.c).map((i: any) => (
                                            <li key={i.id} className="rounded-lg bg-gray-50 p-3 dark:bg-[#0A2540]">
                                                <div className={`font-semibold ${strong}`}>
                                                    {i.title}
                                                    {i.url && <a href={i.url} target="_blank" rel="noreferrer" className="ml-1 inline-flex text-teal-600"><ExternalLink className="h-3 w-3" /></a>}
                                                </div>
                                                {i.company && <div className={`text-xs ${muted}`}>{i.company}</div>}
                                                <div className="mt-1 flex flex-wrap items-center gap-2">
                                                    <span className="rounded-full bg-gray-200 px-2 py-0.5 text-xs font-semibold dark:bg-gray-700">Hoy: {cls(i.base?.c)}</span>
                                                    <ArrowRight className="h-3 w-3" />
                                                    <span className="rounded-full bg-teal-100 px-2 py-0.5 text-xs font-semibold text-teal-800 dark:bg-teal-900/40 dark:text-teal-200">Con el borrador: {cls(i.draft?.c)}</span>
                                                </div>
                                                {i.draft?.m && <div className={`mt-1 text-xs ${muted}`}>Motivo: {i.draft.m}</div>}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </li>
                        );
                    })}
                </ul>
            </Step>
        </div>
    );
}
