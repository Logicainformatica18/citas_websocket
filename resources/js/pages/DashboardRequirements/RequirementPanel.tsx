// Requisitos y funciones: panel lateral con el detalle de un requisito o función (variantes, portales, países y ejemplos
// de ofertas con el fragmento del aviso) y diálogo del catálogo para I+D (descargar y cargar el Excel revisado).
// El detalle llega por JSON de /dashboard/indicators/requirements/item, paginado de 25 en 25.
import { useEffect, useState } from "react";
import axios from "axios";
import { Download, ExternalLink, FileUp, Loader2 } from "lucide-react";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { type Coverage, CoverageEvidence, StatusChip } from "./OpportunityTabs";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";

export type PanelTarget = { class: "requisito" | "funcion"; item_id: number | null; type: string | null; key: string };
type Count = { key: string; n: number };
type Example = {
    id: number;
    title: string;
    company: string | null;
    country: string | null;
    source: string | null;
    url: string | null;
    published_at: string;
    required: boolean;
    phrase: string;
    fragment: [string, string, string] | null;
};
type Detail = {
    class: "requisito" | "funcion";
    item_id: number | null;
    name: string;
    type: string | null;
    family: string | null;
    status: string | null;
    coverage: Coverage | null;
    aliases: number;
    total: number;
    required: number;
    by_scope: Record<"pe" | "latam" | "resto", number>;
    by_source: Count[];
    by_country: Count[];
    variants: { text: string; n: number }[];
    examples: Example[];
    page: number;
    pages: number;
};

const nf = new Intl.NumberFormat("es-PE");
const STATUS: Record<string, string> = { propuesto: "En revisión por I+D", aprobado: "Aprobado por I+D", descartado: "Descartado" };

export function RequirementSheet({
    target,
    params,
    typeLabel,
    sampleN,
    onClose,
}: {
    target: PanelTarget | null;
    params: Record<string, string | number>;
    typeLabel: (t: string | null) => string;
    sampleN: number;
    onClose: () => void;
}) {
    const [data, setData] = useState<Detail | null>(null);
    const [page, setPage] = useState(1);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => setPage(1), [target]);
    useEffect(() => {
        if (!target) return;
        let alive = true;
        setLoading(true);
        setError(null);
        axios
            .get("/dashboard/indicators/requirements/item", {
                params: { ...params, class: target.class, item: target.item_id ?? undefined, type: target.type ?? undefined, key: target.key, page },
            })
            .then((r) => alive && setData(r.data))
            .catch((e) => alive && setError(e.response?.data?.message ?? "No se pudo cargar el detalle."))
            .finally(() => alive && setLoading(false));
        return () => {
            alive = false;
        };
    }, [target, page, params]);

    const d = data && target && (data.item_id === target.item_id || (!target.item_id && data.name === target.key)) ? data : null;
    const pct = (x: number) => (sampleN > 0 ? Math.round((1000 * x) / sampleN) / 10 : 0);

    return (
        <Sheet open={!!target} onOpenChange={(o) => !o && onClose()}>
            <SheetContent side="right" className="w-full gap-0 overflow-y-auto p-0 sm:max-w-2xl">
                <SheetHeader className="border-b bg-gradient-to-r from-sky-50 to-cyan-50 p-6 pr-12 dark:from-[#0A2540] dark:to-[#0d3354]">
                    <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        {target?.class === "funcion" ? "Función" : typeLabel(target?.type ?? null)}
                        {d?.family ? ` · ${d.family}` : ""}
                    </p>
                    <SheetTitle className="text-2xl font-extrabold text-sky-700 dark:text-sky-300">{target?.key}</SheetTitle>
                    <SheetDescription className="text-sm text-slate-600 dark:text-slate-300">
                        {d ? (
                            <>
                                Lo piden <b>{nf.format(d.total)}</b> de {nf.format(sampleN)} ofertas con texto completo ({pct(d.total)} %)
                                {target?.class === "requisito" && <>; como obligatorio en {nf.format(d.required)}</>}.
                                {d.status && <span className="ml-1 rounded-full bg-white/70 px-2 py-0.5 text-[11px] dark:bg-slate-800">{STATUS[d.status] ?? d.status}</span>}
                            </>
                        ) : (
                            "Cargando…"
                        )}
                    </SheetDescription>
                </SheetHeader>

                {error && <p className="m-6 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700">{error}</p>}
                {!d && loading && (
                    <p className="flex items-center gap-2 p-6 text-sm text-slate-500">
                        <Loader2 className="h-4 w-4 animate-spin" /> Cargando…
                    </p>
                )}

                {d && (
                    <div className={`space-y-6 p-6 ${loading ? "opacity-60" : ""}`}>
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Counts title="Ámbito" items={[
                                { key: "Perú", n: d.by_scope.pe },
                                { key: "LatAm", n: d.by_scope.latam },
                                { key: "Resto del mundo", n: d.by_scope.resto },
                            ]} />
                            <Counts title="Portales" items={d.by_source} />
                            <Counts title="Países" items={d.by_country} />
                        </div>

                        {d.coverage && (
                            <div>
                                <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold text-[#0A2540] dark:text-slate-100">
                                    Cobertura en ISIL <StatusChip status={d.coverage.status} />
                                </h3>
                                <CoverageEvidence c={d.coverage} />
                            </div>
                        )}

                        {d.variants.length > 0 && (
                            <div>
                                <h3 className="mb-2 text-sm font-semibold text-[#0A2540] dark:text-slate-100">
                                    Cómo lo escriben las ofertas{" "}
                                    <span className="font-normal text-slate-500">
                                        ({d.aliases} {d.aliases === 1 ? "variante" : "variantes"} en el catálogo)
                                    </span>
                                </h3>
                                <div className="flex flex-wrap gap-1.5">
                                    {d.variants.map((v) => (
                                        <span key={v.text} className="rounded-full border bg-slate-50 px-2.5 py-0.5 text-xs text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                            {v.text} <span className="text-slate-400">{v.n}</span>
                                        </span>
                                    ))}
                                </div>
                            </div>
                        )}

                        <div>
                            <h3 className="mb-2 text-sm font-semibold text-[#0A2540] dark:text-slate-100">
                                Ofertas de ejemplo <span className="font-normal text-slate-500">(más recientes primero)</span>
                            </h3>
                            <ul className="space-y-3">
                                {d.examples.map((e) => (
                                    <li key={e.id} className="rounded-xl border p-3 text-sm dark:border-slate-700">
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="font-medium text-[#0A2540] dark:text-slate-100">{e.title}</p>
                                                <p className="text-xs text-slate-500">
                                                    {[e.company, e.country, e.source, e.published_at].filter(Boolean).join(" · ")}
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-2">
                                                {target?.class === "requisito" && (
                                                    <span
                                                        className={`rounded-full px-2 py-0.5 text-[11px] ${
                                                            e.required ? "bg-sky-600 text-white" : "bg-sky-100 text-sky-800 dark:bg-sky-900 dark:text-sky-200"
                                                        }`}
                                                    >
                                                        {e.required ? "obligatorio" : "deseable"}
                                                    </span>
                                                )}
                                                {e.url && (
                                                    <a href={e.url} target="_blank" rel="noopener noreferrer" className="text-sky-600 hover:text-sky-800" aria-label="Ver aviso original">
                                                        <ExternalLink className="h-4 w-4" />
                                                    </a>
                                                )}
                                            </div>
                                        </div>
                                        {e.fragment ? (
                                            <p className="mt-2 text-[13px] leading-relaxed text-slate-600 dark:text-slate-300">
                                                {e.fragment[0]}
                                                <mark className="rounded bg-amber-200 px-0.5 text-slate-900">{e.fragment[1]}</mark>
                                                {e.fragment[2]}
                                            </p>
                                        ) : null}
                                        {(!e.fragment || target?.class === "funcion") && (
                                            <p className="mt-1 text-xs text-slate-500">
                                                Frase extraída: <span className="italic">«{e.phrase}»</span>
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                            {d.pages > 1 && (
                                <div className="mt-3 flex items-center justify-between text-sm">
                                    <button
                                        disabled={d.page <= 1}
                                        onClick={() => setPage(d.page - 1)}
                                        className="min-h-10 rounded-lg border px-3 py-1.5 disabled:opacity-40"
                                    >
                                        Anterior
                                    </button>
                                    <span className="text-slate-500">
                                        Página {d.page} de {d.pages}
                                    </span>
                                    <button
                                        disabled={d.page >= d.pages}
                                        onClick={() => setPage(d.page + 1)}
                                        className="min-h-10 rounded-lg border px-3 py-1.5 disabled:opacity-40"
                                    >
                                        Siguiente
                                    </button>
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </SheetContent>
        </Sheet>
    );
}

function Counts({ title, items }: { title: string; items: Count[] }) {
    const total = items.reduce((s, i) => s + i.n, 0);
    return (
        <div className="rounded-xl border p-3 dark:border-slate-700">
            <h4 className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{title}</h4>
            <ul className="space-y-1 text-sm">
                {items
                    .filter((i) => i.n > 0)
                    .slice(0, 6)
                    .map((i) => (
                        <li key={i.key} className="flex justify-between gap-2">
                            <span className="truncate text-slate-700 dark:text-slate-300">{i.key || "—"}</span>
                            <span className="text-slate-500">{total ? Math.round((100 * i.n) / total) : 0} %</span>
                        </li>
                    ))}
                {total === 0 && <li className="text-slate-400">—</li>}
            </ul>
        </div>
    );
}

type ImportResult = { summary: Record<string, number>; changes: string[]; errors: string[]; applied: boolean; message: string | null };

export function CatalogDialog({ open, onClose, items }: { open: boolean; onClose: () => void; items: number }) {
    const [file, setFile] = useState<File | null>(null);
    const [result, setResult] = useState<ImportResult | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const send = (apply: boolean) => {
        if (!file) return;
        const form = new FormData();
        form.append("file", file);
        form.append("apply", apply ? "1" : "0");
        setBusy(true);
        setError(null);
        axios
            .post("/dashboard/indicators/requirements/catalog/import", form)
            .then((r) => setResult(r.data))
            .catch((e) => setError(e.response?.data?.message ?? "No se pudo leer el archivo."))
            .finally(() => setBusy(false));
    };
    const labels: Record<string, string> = {
        renombrados: "renombrados",
        fusionados: "fusionados",
        estado: "cambios de estado",
        comentarios: "comentarios",
        variantes_movidas: "variantes movidas",
        elementos_nuevos: "elementos nuevos",
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(o) => {
                if (!o) {
                    onClose();
                    setResult(null);
                    setFile(null);
                }
            }}
        >
            <DialogContent className="flex max-h-[85vh] flex-col gap-4 overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Catálogo de requisitos y funciones</DialogTitle>
                    <DialogDescription>
                        {nf.format(items)} elementos agrupados por la IA. I+D revisa el Excel (nombres, estado, fusiones y variantes) y lo vuelve a cargar aquí.
                    </DialogDescription>
                </DialogHeader>
                <a
                    href="/dashboard/indicators/requirements/catalog/excel"
                    className="inline-flex min-h-10 w-fit items-center gap-2 rounded-xl bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-700"
                >
                    <Download className="h-4 w-4" /> Descargar Excel del catálogo
                </a>
                <div className="space-y-2 rounded-xl border p-4 dark:border-slate-700">
                    <label className="flex flex-col gap-1 text-sm font-medium">
                        Cargar Excel revisado
                        <input
                            type="file"
                            accept=".xlsx"
                            onChange={(e) => {
                                setFile(e.target.files?.[0] ?? null);
                                setResult(null);
                            }}
                            className="text-sm"
                        />
                    </label>
                    <div className="flex flex-wrap gap-2">
                        <button
                            disabled={!file || busy}
                            onClick={() => send(false)}
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl border px-4 py-2 text-sm font-semibold disabled:opacity-40"
                        >
                            {busy ? <Loader2 className="h-4 w-4 animate-spin" /> : <FileUp className="h-4 w-4" />} Ver cambios
                        </button>
                        <button
                            disabled={!file || busy || !result || result.applied || result.changes.length === 0}
                            onClick={() => send(true)}
                            className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-[#0A2540] px-4 py-2 text-sm font-semibold text-white disabled:opacity-40"
                        >
                            Aplicar cambios
                        </button>
                    </div>
                </div>
                {error && <p className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700">{error}</p>}
                {result && (
                    <div className="space-y-2 text-sm">
                        <p className="font-semibold">
                            {result.applied ? "Aplicado" : "Cambios encontrados"}:{" "}
                            {Object.entries(result.summary)
                                .filter(([, v]) => v > 0)
                                .map(([k, v]) => `${v} ${labels[k] ?? k}`)
                                .join(", ") || "ninguno"}
                        </p>
                        {result.message && <p className="text-emerald-700 dark:text-emerald-400">{result.message}</p>}
                        {result.errors.length > 0 && (
                            <ul className="list-disc space-y-0.5 pl-5 text-rose-700">
                                {result.errors.slice(0, 20).map((e) => (
                                    <li key={e}>{e}</li>
                                ))}
                            </ul>
                        )}
                        <ul className="max-h-60 list-disc space-y-0.5 overflow-y-auto pl-5 text-slate-600 dark:text-slate-300">
                            {result.changes.slice(0, 200).map((c, i) => (
                                <li key={i}>{c}</li>
                            ))}
                        </ul>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
