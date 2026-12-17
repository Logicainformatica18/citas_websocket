// Hallazgos por rol: "Ver detalle" desplegable dentro de la tarjeta, con el texto redactado con IA (RoleAiDetail en el
// backend): qué hace el rol, cómo lo cubre ISIL o por qué no y, en los emergentes, la propuesta de carrera. I+D
// (permiso "administrar") puede corregir los textos o regenerarlos; lo corregido no se pierde al regenerar.
import { useId, useState } from "react";
import axios from "axios";
import { router } from "@inertiajs/react";
import { ChevronDown, Loader2, Pencil, RefreshCw, Sparkles } from "lucide-react";
import HelpIcon from "@/components/ui/HelpIcon";

export type AiDetail = {
    what: string;
    coverage: string;
    careers: string[];
    courses: { name: string; careers: string[] }[];
    gaps: string[];
    proposal?: string;
    proposal_type?: string;
    proposal_reason?: string;
    edited: string[];
    edited_at: string | null;
    model: string;
    version: string;
    generated_at: string;
};

type Field = "what" | "coverage" | "proposal" | "proposal_reason";
type Kind = "carrera" | "emergente" | "transversal";

const COVERAGE_TITLE: Record<Kind, string> = {
    carrera: "Cómo lo cubre ISIL",
    emergente: "Por qué no lo cubre ISIL",
    transversal: "Relación con las carreras de ISIL",
};

export default function RoleAiDetail({ slug, kind, detail, isAdmin }: { slug: string; kind: Kind; detail?: AiDetail; isAdmin: boolean }) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const id = useId();
    const url = `/dashboard/indicators/roles/${slug}/ai-detail`;

    if (!detail && !isAdmin) return null;

    const send = (request: Promise<unknown>, done?: () => void) => {
        setBusy(true);
        setError(null);
        request
            .then(() => {
                done?.();
                router.reload({ only: ["aiDetails"] });
            })
            .catch((e) => setError(e.response?.data?.message ?? "No se pudo completar. Inténtalo de nuevo."))
            .finally(() => setBusy(false));
    };
    const regenerate = () => send(axios.post(`${url}/regenerate`));

    return (
        // La tarjeta entera es un botón que abre el panel: aquí los clics y teclas no deben llegar a ella
        <div className="mt-3 border-t pt-2 dark:border-slate-700" onClick={(e) => e.stopPropagation()} onKeyDown={(e) => e.stopPropagation()}>
            <button
                type="button"
                aria-expanded={open}
                aria-controls={id}
                onClick={() => setOpen(!open)}
                className="flex min-h-9 w-full cursor-pointer items-center gap-1.5 text-sm font-semibold text-sky-700 hover:underline dark:text-sky-300"
            >
                <ChevronDown className={`h-4 w-4 transition-transform ${open ? "rotate-180" : ""}`} aria-hidden />
                {open ? "Ocultar detalle" : "Ver detalle"}
            </button>

            {open && (
                <div id={id} className="cursor-auto space-y-3 pb-1 pt-2 text-sm leading-relaxed text-slate-700 dark:text-slate-300">
                    {!detail && <p className="text-slate-500">Este rol aún no tiene detalle.</p>}
                    {detail && editing && (
                        <EditForm
                            detail={detail}
                            kind={kind}
                            busy={busy}
                            onCancel={() => setEditing(false)}
                            onSave={(values) => send(axios.put(url, values), () => setEditing(false))}
                        />
                    )}
                    {detail && !editing && (
                        <>
                            <Block title="Qué hace">{detail.what}</Block>
                            <Block title={COVERAGE_TITLE[kind]}>
                                {detail.coverage}
                                {detail.courses.length > 0 && (
                                    <Chips
                                        label={kind === "emergente" ? "Cursos más cercanos" : "Cursos relacionados"}
                                        items={detail.courses.map((c) => ({ text: c.name, title: c.careers.join(", ") }))}
                                        cls="bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300"
                                    />
                                )}
                                {detail.gaps.length > 0 && (
                                    <Chips
                                        label="No aparece en los cursos"
                                        help="Lo piden las ofertas de este rol y no está vinculado a ningún curso de ISIL ni se menciona en sus sílabos."
                                        items={detail.gaps.map((g) => ({ text: g }))}
                                        cls="bg-amber-50 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300"
                                    />
                                )}
                            </Block>
                            {kind === "emergente" && detail.proposal && (
                                <div className="rounded-xl bg-sky-50 p-3 dark:bg-sky-950">
                                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Encajaría en la propuesta</p>
                                    <p className="mt-0.5 font-semibold text-[#0A2540] dark:text-slate-100">
                                        {detail.proposal}
                                        {detail.proposal_type && <span className="font-normal text-slate-500 dark:text-slate-400"> · {detail.proposal_type}</span>}
                                    </p>
                                    {detail.proposal_reason && <p className="mt-0.5">{detail.proposal_reason}</p>}
                                </div>
                            )}
                            <p className="flex items-start gap-1.5 text-xs text-slate-500">
                                <Sparkles className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden />
                                <span>
                                    {detail.edited.length > 0
                                        ? `Redactado con IA el ${detail.generated_at} y corregido por I+D el ${detail.edited_at}.`
                                        : `Redactado con IA el ${detail.generated_at} con las ofertas, los cursos y los sílabos del Observatorio.`}
                                    {isAdmin && ` Modelo ${detail.model}, instrucciones ${detail.version}.`}
                                </span>
                            </p>
                        </>
                    )}
                    {error && (
                        <p role="alert" className="rounded-lg border border-rose-200 bg-rose-50 p-2 text-rose-700 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-200">
                            {error}
                        </p>
                    )}
                    {isAdmin && !editing && (
                        <div className="flex flex-wrap items-center gap-2">
                            {detail && (
                                <button type="button" disabled={busy} onClick={() => setEditing(true)} className={BTN}>
                                    <Pencil className="h-3.5 w-3.5" aria-hidden /> Editar
                                </button>
                            )}
                            <button type="button" disabled={busy} onClick={regenerate} className={BTN}>
                                {busy ? <Loader2 className="h-3.5 w-3.5 animate-spin" aria-hidden /> : <RefreshCw className="h-3.5 w-3.5" aria-hidden />}
                                {busy ? "Generando…" : detail ? "Regenerar" : "Generar detalle"}
                            </button>
                            <HelpIcon text="Vuelve a redactar el detalle con los datos actuales. Los textos corregidos por I+D se mantienen." />
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}

const BTN =
    "inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-lg border px-3 text-xs font-medium hover:bg-slate-50 disabled:opacity-50 dark:border-slate-600 dark:hover:bg-slate-800";

function Block({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <div>
            <h4 className="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{title}</h4>
            <div className="mt-0.5">{children}</div>
        </div>
    );
}

function Chips({ label, help, items, cls }: { label: string; help?: string; items: { text: string; title?: string }[]; cls: string }) {
    return (
        <div className="mt-2">
            <p className="flex items-center gap-1.5 text-xs text-slate-500">
                {label}
                {help && <HelpIcon text={help} />}
            </p>
            <div className="mt-1 flex flex-wrap gap-1.5">
                {items.map((i) => (
                    <span key={i.text} title={i.title} className={`rounded-full px-2.5 py-0.5 text-xs ${cls}`}>
                        {i.text}
                    </span>
                ))}
            </div>
        </div>
    );
}

function EditForm({
    detail,
    kind,
    busy,
    onSave,
    onCancel,
}: {
    detail: AiDetail;
    kind: Kind;
    busy: boolean;
    onSave: (values: Partial<Record<Field, string>>) => void;
    onCancel: () => void;
}) {
    const fields: { key: Field; label: string; max: number; rows: number; note?: string }[] = [
        { key: "what", label: "Qué hace", max: 600, rows: 3 },
        { key: "coverage", label: COVERAGE_TITLE[kind], max: 1200, rows: 5 },
        ...(kind === "emergente"
            ? ([
                  { key: "proposal", label: "Propuesta de carrera", max: 150, rows: 1, note: "Cambia también en los demás roles de esta propuesta." },
                  { key: "proposal_reason", label: "Motivo de la propuesta", max: 400, rows: 2 },
              ] as const)
            : []),
    ];
    const [values, setValues] = useState<Record<string, string>>(() => Object.fromEntries(fields.map((f) => [f.key, detail[f.key] ?? ""])));
    const formId = useId();

    return (
        <form
            className="space-y-3"
            onSubmit={(e) => {
                e.preventDefault();
                // Solo lo que cambió; un campo vacío vuelve al texto de la IA
                onSave(Object.fromEntries(fields.filter((f) => values[f.key].trim() !== (detail[f.key] ?? "")).map((f) => [f.key, values[f.key].trim()])));
            }}
        >
            {fields.map((f) => (
                <div key={f.key}>
                    <label htmlFor={`${formId}-${f.key}`} className="text-xs font-semibold text-slate-600 dark:text-slate-300">
                        {f.label}
                        {detail.edited.includes(f.key) && <span className="ml-1.5 font-normal text-slate-500">(corregido por I+D)</span>}
                    </label>
                    <textarea
                        id={`${formId}-${f.key}`}
                        rows={f.rows}
                        maxLength={f.max}
                        value={values[f.key]}
                        onChange={(e) => setValues({ ...values, [f.key]: e.target.value })}
                        className="mt-1 w-full rounded-lg border bg-white p-2 text-sm dark:border-slate-600 dark:bg-slate-900"
                    />
                    {f.note && <p className="text-xs text-slate-500">{f.note}</p>}
                </div>
            ))}
            <p className="text-xs text-slate-500">Deja un campo vacío para volver al texto de la IA.</p>
            <div className="flex gap-2">
                <button type="submit" disabled={busy} className="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-lg bg-sky-600 px-3 text-xs font-semibold text-white hover:bg-sky-700 disabled:opacity-50">
                    {busy && <Loader2 className="h-3.5 w-3.5 animate-spin" aria-hidden />} Guardar
                </button>
                <button type="button" disabled={busy} onClick={onCancel} className={BTN}>
                    Cancelar
                </button>
            </div>
        </form>
    );
}
