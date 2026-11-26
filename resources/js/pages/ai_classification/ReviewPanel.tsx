import axios from "axios";
import Swal from "sweetalert2";
import { useEffect, useState } from "react";
import { Ban, Building2, CheckCircle2, ChevronDown, ChevronUp, ExternalLink, PartyPopper, Search, Sparkles, TrendingUp, VolumeX } from "lucide-react";
import { ENTITY_TYPE, fmt } from "./shared";
import { Info, Pills, btnSecondary, card, muted, strong } from "./ui";

type Kind = "offers" | "trends";
const OFFER_FILTERS = [["dudosa", "Por revisar"], ["no_ti", "Marcadas como no TI"], ["ti", "Marcadas como TI"]] as const;
const TREND_FILTERS = [["dudosa", "Por revisar"], ["ruido", "Marcados como ruido"], ["relevante", "Marcados como relevantes"]] as const;

const bigYes = "inline-flex min-w-40 items-center justify-center gap-2 rounded-xl bg-teal-400 px-5 py-3 text-base font-bold text-white shadow-md transition hover:bg-teal-500 disabled:opacity-50";
const bigNo = "inline-flex min-w-40 items-center justify-center gap-2 rounded-xl border-2 border-slate-300 bg-white px-5 py-3 text-base font-bold text-slate-700 shadow-sm transition hover:border-slate-500 disabled:opacity-50 dark:bg-transparent dark:border-slate-500 dark:text-slate-100";
const smallBtn = "inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 text-xs font-semibold transition hover:border-teal-400 dark:border-[#1E3A4A]";

const date = (s?: string | null) => (s ? s.slice(0, 10).split("-").reverse().join("/") : "");

export default function ReviewPanel({ initialKind }: { initialKind: Kind }) {
    const [kind, setKind] = useState<Kind>(initialKind);
    const [status, setStatus] = useState("dudosa");
    const [search, setSearch] = useState("");
    const [page, setPage] = useState(1);
    const [data, setData] = useState<any>(null);
    const [open, setOpen] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);
    const [busy, setBusy] = useState<string | null>(null);

    const load = async (p = page) => {
        setLoading(true);
        try {
            const url = kind === "offers" ? "/ai-classification/review/offers" : "/ai-classification/review/trends";
            setData((await axios.get(url, { params: { status, search: search || undefined, page: p } })).data);
        } finally { setLoading(false); }
    };
    useEffect(() => { setPage(1); load(1); }, [kind, status]);

    const fail = (e: any) => Swal.fire({ icon: "error", title: "No se pudo guardar", text: e.response?.data?.message ?? e.message });
    const toast = (title: string) => Swal.fire({ toast: true, position: "top-end", icon: "success", title, timer: 1800, showConfirmButton: false });

    const decideGroup = async (g: any, to: "ti" | "no_ti") => {
        const label = to === "ti" ? "es de TI" : "no es de TI";
        const ok = await Swal.fire({
            icon: "question", title: `«${g.title}» ${label}`,
            text: g.generic
                ? `Se marcan solo estas ${fmt(g.offers)} ofertas. Es un título general, así que las futuras con este título se seguirán revisando una por una.`
                : `Se marcan las ${fmt(g.offers)} ofertas con este título, y las que lleguen con el mismo título se clasificarán igual.`,
            showCancelButton: true, confirmButtonText: "Confirmar", cancelButtonText: "Cancelar", confirmButtonColor: "#2dd4bf",
        });
        if (!ok.isConfirmed) return;
        setBusy(g.title_key);
        try {
            const { data: r } = await axios.post("/ai-classification/review/offers/group", { title_key: g.title_key, from: status, to });
            toast(r.message);
            await load();
        } catch (e) { fail(e); } finally { setBusy(null); }
    };
    const decideOffer = async (id: number, to: "ti" | "no_ti") => {
        setBusy(`o${id}`);
        try { await axios.post(`/ai-classification/review/offers/${id}`, { to }); toast(to === "ti" ? "Marcada como de TI" : "Marcada como no TI"); await load(); }
        catch (e) { fail(e); } finally { setBusy(null); }
    };
    const decideTrend = async (id: number, to: "relevante" | "ruido") => {
        setBusy(`t${id}`);
        try { await axios.post(`/ai-classification/review/trends/${id}`, { to }); toast(to === "relevante" ? "Marcado como relevante" : "Marcado como ruido"); await load(); }
        catch (e) { fail(e); } finally { setBusy(null); }
    };

    const filters = kind === "offers" ? OFFER_FILTERS : TREND_FILTERS;
    const pages = data ? Math.max(1, Math.ceil(data.total / data.per)) : 1;
    const reviewing = status === "dudosa";
    const items = kind === "offers" ? data?.groups ?? [] : data?.rows ?? [];

    return (
        <div className="space-y-6">
            <p className={`text-[15px] leading-relaxed ${muted}`}>
                Aquí decides los casos que la IA no pudo resolver, o corriges una decisión. Cada decisión cuenta de inmediato en los indicadores
                y queda registrada con tu nombre.
            </p>

            <div className="flex flex-wrap items-center gap-3">
                <Pills value={kind} onChange={(k) => { setKind(k); setStatus("dudosa"); setSearch(""); }} options={[["offers", "Ofertas de empleo"], ["trends", "Reportes de tendencias"]] as const} />
                <Pills value={status} onChange={setStatus} options={filters} />
                <Info text={reviewing ? "«Por revisar»: la IA no pudo decidir. Las otras opciones muestran lo ya decidido, por si quieres corregir algo." : "Lo que la IA o una persona ya decidió. Puedes corregirlo con el botón contrario."} />
            </div>

            {/* Contador */}
            <div className={`${card} flex flex-wrap items-center gap-4 p-5`}>
                <div>
                    <p className={`text-sm font-semibold ${muted}`}>{reviewing ? "Quedan por revisar" : "En esta lista"}</p>
                    <p className={`text-4xl font-extrabold tracking-tight ${strong}`}>{data ? fmt(data.total) : "…"}</p>
                    <p className={`text-sm ${muted}`}>
                        {kind === "offers" ? <>títulos de puesto{data?.offers_total != null && <> · {fmt(data.offers_total)} ofertas</>}</> : "artículos"}
                    </p>
                </div>
                <form className="ml-auto flex items-center gap-2" onSubmit={(e) => { e.preventDefault(); setPage(1); load(1); }}>
                    <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={kind === "offers" ? "Buscar un título de puesto" : "Buscar artículo o tecnología"}
                        className="w-64 rounded-xl border bg-white px-3 py-2 text-sm dark:bg-[#0A2540] dark:border-[#1E3A4A]" />
                    <button type="submit" className={btnSecondary}><Search className="h-4 w-4" />Buscar</button>
                </form>
            </div>

            {data && items.length === 0 && (
                <div className={`${card} flex flex-col items-center gap-2 p-10 text-center`}>
                    <PartyPopper className="h-10 w-10 text-teal-400" />
                    <p className={`text-lg font-bold ${strong}`}>{reviewing ? "¡No queda nada por revisar!" : "No hay elementos en esta lista."}</p>
                    <p className={`text-sm ${muted}`}>{reviewing ? "Cuando la IA tenga dudas sobre algo nuevo, aparecerá aquí." : search ? "Prueba con otra búsqueda." : ""}</p>
                </div>
            )}

            {/* ===== Ofertas: una tarjeta por título ===== */}
            {kind === "offers" && items.map((g: any) => {
                const examples = open === g.title_key ? g.examples : g.examples.slice(0, 2);
                const reason = g.title_decision?.reason ?? g.examples.find((e: any) => e.reason)?.reason;
                return (
                    <article key={g.title_key} className={`${card} space-y-4 p-6 ${busy === g.title_key ? "opacity-60" : ""}`}>
                        <div className="flex flex-wrap items-start gap-3">
                            <div className="flex-1 min-w-64">
                                <h3 className={`text-xl font-bold ${strong}`}>{g.title}</h3>
                                <p className={`text-sm ${muted}`}>
                                    {fmt(g.offers)} {g.offers === 1 ? "oferta" : "ofertas"} con este título
                                    {g.manual > 0 && <> · {fmt(g.manual)} ya revisadas a mano</>}
                                </p>
                                {g.generic && (
                                    <span className="mt-2 inline-flex items-center gap-1 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">
                                        Título general: se decide oferta por oferta
                                        <Info text="Títulos como «Product Manager» o «Analista» pueden ser o no de TI según la empresa. Decide cada oferta con sus propios botones, o todas las de esta tarjeta a la vez." />
                                    </span>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {status !== "ti" && <button disabled={!!busy} onClick={() => decideGroup(g, "ti")} className={bigYes}><CheckCircle2 className="h-5 w-5" />Es de TI</button>}
                                {status !== "no_ti" && <button disabled={!!busy} onClick={() => decideGroup(g, "no_ti")} className={bigNo}><Ban className="h-5 w-5" />No es de TI</button>}
                                <Info text={g.generic
                                    ? "Marca todas las ofertas de esta tarjeta. Las futuras con este título se seguirán revisando una por una."
                                    : "Marca todas las ofertas con este título. Las que lleguen después con el mismo título se clasifican igual, sin usar la IA."} />
                            </div>
                        </div>

                        {reason && (
                            <p className="flex items-start gap-2 rounded-xl bg-teal-50 p-3 text-sm dark:bg-[#0A2540]">
                                <Sparkles className="mt-0.5 h-4 w-4 shrink-0 text-teal-500" />
                                <span><b>La IA dice:</b> {reason}{g.title_decision?.depends ? " Depende de la descripción de cada oferta." : ""}</span>
                            </p>
                        )}

                        <div className="space-y-2">
                            <p className={`text-xs font-semibold uppercase tracking-wide ${muted}`}>Ejemplos</p>
                            {examples.map((e: any) => (
                                <div key={e.id} className="rounded-xl border p-3 text-sm dark:border-[#1E3A4A]">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Building2 className="h-4 w-4 text-teal-500" />
                                        <span className={`font-semibold ${strong}`}>{e.company || "Empresa no indicada"}</span>
                                        <span className={`text-xs ${muted}`}>{e.source} · {date(e.published_at)}</span>
                                        {e.url && <a href={e.url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-xs font-semibold text-teal-600 hover:underline dark:text-teal-300">Ver oferta<ExternalLink className="h-3 w-3" /></a>}
                                        {g.generic && (
                                            <span className="ml-auto flex gap-1">
                                                {status !== "ti" && <button disabled={!!busy} onClick={() => decideOffer(e.id, "ti")} className={smallBtn}><CheckCircle2 className="h-3 w-3 text-teal-500" />Es de TI</button>}
                                                {status !== "no_ti" && <button disabled={!!busy} onClick={() => decideOffer(e.id, "no_ti")} className={smallBtn}><Ban className="h-3 w-3" />No es de TI</button>}
                                            </span>
                                        )}
                                    </div>
                                    {e.title !== g.title && <p className="mt-1 text-xs">{e.title}</p>}
                                    <p className={`mt-1 line-clamp-3 text-xs ${muted}`}>{e.d || "La oferta no trae descripción."}</p>
                                </div>
                            ))}
                            {g.examples.length > 2 && (
                                <button onClick={() => setOpen(open === g.title_key ? null : g.title_key)} className="inline-flex items-center gap-1 text-sm font-semibold text-teal-600 hover:underline dark:text-teal-300">
                                    {open === g.title_key ? <><ChevronUp className="h-4 w-4" />Ver menos</> : <><ChevronDown className="h-4 w-4" />Ver {g.examples.length - 2} ejemplos más</>}
                                </button>
                            )}
                        </div>
                    </article>
                );
            })}

            {/* ===== Tendencias: una tarjeta por artículo ===== */}
            {kind === "trends" && items.map((r: any) => (
                <article key={r.id} className={`${card} space-y-3 p-6 ${busy === `t${r.id}` ? "opacity-60" : ""}`}>
                    <div className="flex flex-wrap items-start gap-3">
                        <div className="flex-1 min-w-64 space-y-1">
                            <p className="text-sm">
                                <span className="rounded-full bg-teal-400/15 px-3 py-1 text-xs font-semibold text-teal-700 dark:text-teal-300">{ENTITY_TYPE[r.entity_type] ?? "Tema"}: {r.entity}</span>
                                <span className={`ml-2 text-xs ${muted}`}>{r.year}, trimestre {r.quarter}</span>
                            </p>
                            <h3 className={`text-lg font-bold ${strong}`}>{r.source_title || r.trend_name}</h3>
                            <a href={r.source_url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-sm font-semibold text-teal-600 hover:underline dark:text-teal-300">
                                Abrir el artículo<ExternalLink className="h-4 w-4" />
                            </a>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {status !== "relevante" && <button disabled={!!busy} onClick={() => decideTrend(r.id, "relevante")} className={bigYes}><TrendingUp className="h-5 w-5" />Relevante</button>}
                            {status !== "ruido" && <button disabled={!!busy} onClick={() => decideTrend(r.id, "ruido")} className={bigNo}><VolumeX className="h-5 w-5" />Ruido</button>}
                            <Info text={`Relevante: el artículo trata principalmente de ${r.entity}. Ruido: solo lo menciona de paso, o es un curso, un perfil, una oferta de empleo o una página de producto.`} />
                        </div>
                    </div>
                    {r.source_snippet && <p className={`line-clamp-4 text-sm ${muted}`}>{r.source_snippet}</p>}
                    {r.reason && (
                        <p className="flex items-start gap-2 rounded-xl bg-teal-50 p-3 text-sm dark:bg-[#0A2540]">
                            <Sparkles className="mt-0.5 h-4 w-4 shrink-0 text-teal-500" />
                            <span><b>{r.relevance_origin === "manual" ? "Revisado a mano" : r.relevance_origin === "regla" ? "Descartado por regla:" : "La IA dice:"}</b> {r.relevance_origin === "manual" ? "" : r.reason}</span>
                        </p>
                    )}
                </article>
            ))}

            {data && pages > 1 && (
                <div className="flex items-center justify-center gap-3">
                    <button disabled={page <= 1 || loading} onClick={() => { setPage(page - 1); load(page - 1); }} className={btnSecondary}>Anterior</button>
                    <span className={`text-sm ${muted}`}>Página {fmt(page)} de {fmt(pages)}</span>
                    <button disabled={page >= pages || loading} onClick={() => { setPage(page + 1); load(page + 1); }} className={btnSecondary}>Siguiente</button>
                </div>
            )}
        </div>
    );
}
