import axios from "axios";
import Swal from "sweetalert2";
import { useState } from "react";
import { CheckCircle2, Eye, FileText, FlaskConical, GitCompare, History, Pencil, RotateCcw } from "lucide-react";
import PromptEditor, { RECLASSIFY_NOTE } from "./PromptEditor";
import { fmtDate, person, type Prompt, type PromptVersion } from "./shared";
import { Info, Intro, Pills, SectionTitle, btnPrimary, btnSecondary, card, muted, strong } from "./ui";

type Diff = { version: number; previous: number | null; diff: [string, string][] };

export const PROMPT_EXPLAIN = {
    offers: "Le dice a la IA cómo decidir si una oferta de empleo es de TI: importa lo que hace la persona en el puesto, no el rubro de la empresa. Incluye qué puestos cuentan como TI (desarrollo, datos, redes, soporte, ciberseguridad…), cuáles no (ventas, atención al cliente, reclutamiento…) y cuándo dejarla para revisión.",
    trends: "Le dice a la IA cuándo un artículo de internet trata realmente de una tecnología, certificación o lenguaje (relevante) y cuándo solo la menciona de paso, es un curso, un perfil o una página de producto (ruido).",
} as const;

const STATUS: Record<PromptVersion["status"], { label: string; cls: string; help: string }> = {
    activa: { label: "Vigente", cls: "bg-teal-400 text-white", help: "Es la que usa la IA ahora." },
    borrador: { label: "Borrador", cls: "bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200", help: "Guardada pero sin usar. Pruébala y actívala si da mejores resultados." },
    retirada: { label: "Anterior", cls: "bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300", help: "Se usó antes. Puedes volver a ella." },
};

export function StatusBadge({ v }: { v: PromptVersion }) {
    const s = STATUS[v.status];
    return <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${s.cls}`} title={s.help}>{s.label}</span>;
}

export async function activateVersion(v: PromptVersion, isBack: boolean, onChange: (p: Prompt[]) => void) {
    const ok = await Swal.fire({
        icon: "warning", title: isBack ? `¿Volver a la versión ${v.version}?` : `¿Activar la versión ${v.version}?`,
        html: `<p>Desde la próxima clasificación diaria, la IA usará esta versión.</p><p style="margin-top:8px">${RECLASSIFY_NOTE}</p>`,
        showCancelButton: true, confirmButtonText: "Activar", cancelButtonText: "Cancelar", confirmButtonColor: "#2dd4bf",
    });
    if (!ok.isConfirmed) return false;
    try {
        const { data } = await axios.post(`/ai-classification/prompts/${v.id}/activate`);
        onChange(data.prompts);
        Swal.fire({ icon: "success", title: `Versión ${v.version} activada`, timer: 2000, showConfirmButton: false });
        return true;
    } catch (e: any) {
        Swal.fire({ icon: "error", title: "No se pudo activar", text: e.response?.data?.message ?? e.message });
        return false;
    }
}

export default function PromptsPanel({ prompts, models, onChange, onTest }: { prompts: Prompt[]; models: string[]; onChange: (p: Prompt[]) => void; onTest: () => void }) {
    const [kind, setKind] = useState<"offers" | "trends">("offers");
    const prompt = prompts.find((p) => p.kind === kind)!;
    const active = prompt.versions.find((v) => v.id === prompt.active_version_id) ?? null;
    const [viewId, setViewId] = useState<number | null>(null);
    const [editing, setEditing] = useState(false);
    const [diff, setDiff] = useState<Diff | null>(null);
    const view = prompt.versions.find((v) => v.id === viewId) ?? active;

    const switchKind = (k: "offers" | "trends") => { setKind(k); setViewId(null); setEditing(false); setDiff(null); };
    const showDiff = async (v: PromptVersion) => {
        try { setDiff((await axios.get(`/ai-classification/prompts/${v.id}/diff`)).data); setViewId(v.id); } catch { /* sin versión anterior */ }
    };

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-center gap-4">
                <div className="flex-1 min-w-72">
                    <Intro>
                        El <b>prompt</b> es el texto con las instrucciones que sigue la IA para clasificar. Aquí puedes leerlo, mejorarlo
                        y volver a una versión anterior. Cada cambio queda guardado como una versión nueva.
                    </Intro>
                </div>
                <Pills value={kind} onChange={switchKind} options={[["offers", "Ofertas de empleo"], ["trends", "Reportes de tendencias"]] as const} />
            </div>

            <div className="grid gap-6 lg:grid-cols-[1fr_22rem]">
                <section className={`${card} space-y-4 p-6`}>
                    {editing ? (
                        <>
                            <SectionTitle icon={Pencil} title="Editar instrucciones"
                                help="Se guarda como borrador: no cambia nada hasta que lo actives." />
                            <PromptEditor kind={kind} models={models} initial={{ body: view?.body ?? "", model: view?.model ?? models[0] }}
                                onCancel={() => setEditing(false)}
                                onSaved={(p, id) => { onChange(p); setEditing(false); setViewId(id); setDiff(null); }} />
                        </>
                    ) : view && (
                        <>
                            <SectionTitle icon={FileText} title={view.id === active?.id ? "Instrucciones vigentes" : `Versión ${view.version}`}
                                help="El texto exacto que recibe la IA junto con cada grupo de ofertas o artículos."
                                right={<StatusBadge v={view} />} />
                            <div className="rounded-xl bg-teal-50 p-4 text-sm leading-relaxed text-[#0A2540] dark:bg-[#0A2540] dark:text-slate-200">
                                <b>Qué hace: </b>{PROMPT_EXPLAIN[kind]}
                            </div>
                            <p className={`text-sm ${muted}`}>
                                Versión {view.version} · {view.status === "activa" && view.activated_at ? `vigente desde el ${fmtDate(view.activated_at)}` : `creada el ${fmtDate(view.created_at)}`} · {person(view.activated_by ?? view.created_by)}
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <span className="inline-flex items-center gap-1">
                                    <button onClick={() => { setEditing(true); setDiff(null); }} className={btnPrimary}><Pencil className="h-4 w-4" />Editar</button>
                                    <Info text="Abre una copia de este texto para cambiarla. Lo que guardes queda como borrador y no afecta nada hasta activarlo." />
                                </span>
                                {view.status !== "activa" && (
                                    <span className="inline-flex items-center gap-1">
                                        <button onClick={() => activateVersion(view, view.version < (active?.version ?? 0), onChange)} className={btnSecondary}>
                                            {view.version < (active?.version ?? 0) ? <><RotateCcw className="h-4 w-4" />Volver a esta versión</> : <><CheckCircle2 className="h-4 w-4" />Activar</>}
                                        </button>
                                        <Info text="La IA empieza a usar esta versión desde la próxima clasificación diaria. Lo ya clasificado no cambia." />
                                    </span>
                                )}
                                {view.status === "borrador" && (
                                    <span className="inline-flex items-center gap-1">
                                        <button onClick={onTest} className={btnSecondary}><FlaskConical className="h-4 w-4" />Probar esta versión</button>
                                        <Info text="Compara este borrador con la versión vigente sobre una muestra, sin cambiar nada." />
                                    </span>
                                )}
                                {view.version > 1 && (
                                    <span className="inline-flex items-center gap-1">
                                        <button onClick={() => (diff ? setDiff(null) : showDiff(view))} className={btnSecondary}>
                                            <GitCompare className="h-4 w-4" />{diff ? "Ver el texto completo" : "Qué cambió"}
                                        </button>
                                        <Info text="Muestra en verde lo que se agregó y en rojo lo que se quitó respecto de la versión anterior." />
                                    </span>
                                )}
                            </div>
                            {diff ? (
                                <div className="max-h-[36rem] overflow-auto rounded-xl border p-4 text-sm leading-relaxed dark:border-[#1E3A4A]">
                                    <p className={`mb-2 text-xs ${muted}`}>Cambios de la versión {diff.previous ?? "—"} a la {diff.version}</p>
                                    {diff.diff.filter(([op]) => op !== "=").length === 0 && <p className={muted}>Sin cambios en el texto.</p>}
                                    {diff.diff.map(([op, line], i) => op !== "=" && (
                                        <div key={i} className={op === "+" ? "rounded bg-teal-100 px-2 dark:bg-teal-900/40" : "rounded bg-rose-100 px-2 line-through dark:bg-rose-900/40"}>
                                            {line || " "}
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <div className="max-h-[36rem] overflow-auto whitespace-pre-wrap rounded-xl border bg-gray-50 p-4 text-sm leading-relaxed text-[#0A2540] dark:border-[#1E3A4A] dark:bg-[#0A2540] dark:text-slate-200">
                                    {view.body}
                                </div>
                            )}
                        </>
                    )}
                </section>

                <aside className={`${card} space-y-3 p-6`}>
                    <SectionTitle icon={History} title="Historial de versiones"
                        help="Todas las versiones guardadas, de la más nueva a la más antigua. Haz clic en una para leerla." />
                    <ul className="space-y-2">
                        {prompt.versions.map((v) => (
                            <li key={v.id}>
                                <button onClick={() => { setViewId(v.id); setEditing(false); setDiff(null); }}
                                    className={`w-full rounded-xl border p-3 text-left text-sm transition hover:border-teal-400 dark:border-[#1E3A4A] ${view?.id === v.id ? "border-teal-400 bg-teal-50 dark:bg-[#0A2540]" : ""}`}>
                                    <div className="flex items-center gap-2">
                                        <span className={`font-bold ${strong}`}>Versión {v.version}</span>
                                        <StatusBadge v={v} />
                                        <Eye className={`ml-auto h-4 w-4 ${muted}`} />
                                    </div>
                                    <div className={`mt-1 text-xs ${muted}`}>{fmtDate(v.created_at)} · {person(v.created_by)}</div>
                                    <div className="mt-1 text-xs">{v.note || <span className={muted}>Sin nota</span>}</div>
                                </button>
                            </li>
                        ))}
                    </ul>
                </aside>
            </div>
        </div>
    );
}
