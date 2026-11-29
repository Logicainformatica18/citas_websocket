// Pestaña "Resultados en staging" (solo lectura): lo que la IA clasificó en la copia local antes de llevarlo a producción.
import axios from "axios";
import { useEffect, useState } from "react";
import { Ban, Briefcase, CheckCircle2, Database, ExternalLink, HelpCircle, Hourglass, Layers, Newspaper, RefreshCw, Search, Shuffle, Sparkles, TrendingUp, VolumeX } from "lucide-react";
import { ENTITY_TYPE, fmt, fmtDate, usdExact } from "./shared";
import { Info, Intro, Pills, SectionTitle, StatCard, btnSecondary, card, muted, strong } from "./ui";

type ListKind = "titles" | "offers" | "trends";
type Row = { s: string; o: string; n: number };

const OFFER_STATUS = [["ti", "De TI"], ["no_ti", "No son de TI"], ["dudosa", "Por revisar"]] as const;
const TREND_STATUS = [["relevante", "Relevantes"], ["ruido", "Ruido"], ["dudosa", "Por revisar"]] as const;
const LABEL: Record<string, string> = { ti: "De TI", no_ti: "No es de TI", dudosa: "Por revisar", relevante: "Relevante", ruido: "Ruido" };
const BADGE: Record<string, string> = {
    ti: "bg-teal-400/15 text-teal-700 dark:text-teal-300", relevante: "bg-teal-400/15 text-teal-700 dark:text-teal-300",
    no_ti: "bg-slate-400/15 text-slate-700 dark:text-slate-300", ruido: "bg-slate-400/15 text-slate-700 dark:text-slate-300",
    dudosa: "bg-amber-400/15 text-amber-700 dark:text-amber-300",
};
const sum = (rows: Row[], s?: string, o?: string) => rows.filter((r) => (!s || r.s === s) && (!o || r.o === o)).reduce((a, r) => a + Number(r.n), 0);

function Badge({ s }: { s: string }) {
    return <span className={`inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold ${BADGE[s] ?? ""}`}>{LABEL[s] ?? s}</span>;
}

function Confidence({ p }: { p: number | null }) {
    if (p == null) return null;
    return <span className={`shrink-0 text-xs ${muted}`} title="Qué tan segura estaba la IA (0 a 100)">confianza {p}</span>;
}

/** Una fila de listado o de ejemplo (título, oferta o tendencia). */
function Item({ kind, r }: { kind: ListKind; r: any }) {
    return (
        <div className="rounded-xl border p-3 text-sm dark:border-[#1E3A4A]">
            <div className="flex flex-wrap items-center gap-2">
                <Badge s={r.status} />
                {kind === "trends" && r.entity && (
                    <span className="rounded-full bg-teal-400/10 px-2.5 py-0.5 text-xs font-semibold text-teal-700 dark:text-teal-300">{ENTITY_TYPE[r.entity_type] ?? "Tema"}: {r.entity}</span>
                )}
                <span className={`font-semibold ${strong}`}>{r.title || "(sin título)"}</span>
                {kind === "offers" && r.company && <span className={`text-xs ${muted}`}>· {r.company}{r.source ? ` · ${r.source}` : ""}</span>}
                <span className="ml-auto flex items-center gap-2">
                    {kind === "titles" && r.d ? <span className={`text-xs ${muted}`} title="El título solo no basta: las ofertas con descripción se revisaron una por una">depende de la descripción</span> : null}
                    {r.origin === "regla" && <span className={`text-xs ${muted}`}>por regla</span>}
                    {kind === "offers" && Number(r.pass) === 2 && <span className={`text-xs ${muted}`} title="Su título quedó en duda y se revisó con la descripción">segunda revisión</span>}
                    <Confidence p={r.confidence} />
                </span>
            </div>
            {r.reason && (
                <p className="mt-2 flex items-start gap-2 text-xs">
                    <Sparkles className="mt-0.5 h-3.5 w-3.5 shrink-0 text-teal-500" />
                    <span className={muted}>{r.reason}</span>
                </p>
            )}
            {(r.url || r.source_url) && (
                <a href={r.url || r.source_url} target="_blank" rel="noreferrer" className="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-teal-600 hover:underline dark:text-teal-300">
                    {kind === "trends" ? "Abrir el artículo" : "Ver oferta"}<ExternalLink className="h-3 w-3" />
                </a>
            )}
        </div>
    );
}

/**
 * Títulos excluidos por palabra clave que la IA considera de TI (posibles falsos positivos de las keywords).
 * Solo informa: no cambia las ofertas; la persona decide si agrega una excepción en "Exclusión por título".
 */
function KeywordReview({ summary }: { summary: any }) {
    const [status, setStatus] = useState<"ti" | "dudosa" | "no_ti">("ti");
    const [search, setSearch] = useState("");
    const [page, setPage] = useState(1);
    const [list, setList] = useState<any>(null);
    const load = async (p = page) => {
        setList((await axios.get("/ai-classification/staging/list", { params: { kind: "keywords", status, search: search || undefined, page: p } })).data);
    };
    useEffect(() => { setPage(1); load(1); }, [status]);
    const by = summary?.by_status ?? {};
    const reviewed = ["ti", "no_ti", "dudosa"].reduce((a, s) => a + (by[s]?.titles ?? 0), 0);
    const pages = list ? Math.max(1, Math.ceil(list.total / list.per)) : 1;

    return (
        <section className={`${card} space-y-4 p-6`}>
            <SectionTitle icon={Ban} title="Excluidas por palabra clave que parecen de TI"
                help="La IA revisó, agrupadas por título, las ofertas que una palabra clave marcó como «no TI». Si la IA dice que el puesto sí es de TI, puede ser un falso positivo de la palabra clave. Esto NO cambia ninguna oferta: si estás de acuerdo, agrega una excepción en «Exclusión por título»." />
            <div className="grid gap-4 sm:grid-cols-3">
                <StatCard icon={CheckCircle2} tone="teal" label="Parecen de TI" value={by.ti?.titles ?? 0}
                    onClick={() => setStatus("ti")} help="Títulos excluidos por palabra clave que la IA considera de TI: candidatos a excepción."
                    detail={<>{fmt(by.ti?.offers ?? 0)} ofertas excluidas con esos títulos</>} />
                <StatCard icon={HelpCircle} tone="amber" label="En duda" value={by.dudosa?.titles ?? 0}
                    onClick={() => setStatus("dudosa")} help="La IA no pudo decidir solo con el título."
                    detail={<>{fmt(by.dudosa?.offers ?? 0)} ofertas</>} />
                <StatCard icon={Ban} tone="slate" label="Bien excluidas" value={by.no_ti?.titles ?? 0}
                    onClick={() => setStatus("no_ti")} help="La IA coincide con la palabra clave: no son de TI."
                    detail={<>{fmt(reviewed)} títulos revisados en total</>} />
            </div>
            <div className="flex flex-wrap items-center gap-3">
                <Pills value={status} onChange={setStatus} options={[["ti", "Parecen de TI"], ["dudosa", "En duda"], ["no_ti", "Bien excluidas"]] as const} />
                <form className="ml-auto flex items-center gap-2" onSubmit={(e) => { e.preventDefault(); setPage(1); load(1); }}>
                    <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Buscar título o palabra clave"
                        className="w-64 rounded-xl border bg-white px-3 py-2 text-sm dark:bg-[#0A2540] dark:border-[#1E3A4A]" />
                    <button type="submit" className={btnSecondary}><Search className="h-4 w-4" />Buscar</button>
                </form>
            </div>
            <p className={`text-sm ${muted}`}>{list ? `${fmt(list.total)} títulos, primero los que tienen más ofertas` : "…"}</p>
            <div className="space-y-2">
                {(list?.rows ?? []).map((r: any) => (
                    <div key={r.id} className="rounded-xl border p-3 text-sm dark:border-[#1E3A4A]">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge s={r.status} />
                            <span className={`font-semibold ${strong}`}>{r.title}</span>
                            <span className="ml-auto flex items-center gap-3">
                                <span className={`text-xs ${muted}`}>{fmt(r.offers)} {Number(r.offers) === 1 ? "oferta" : "ofertas"}</span>
                                <Confidence p={r.confidence} />
                            </span>
                        </div>
                        <p className="mt-1 text-xs">
                            <span className={muted}>Excluida por la palabra clave </span>
                            <code className="rounded bg-slate-100 px-1.5 py-0.5 text-xs dark:bg-[#0A2540]">{r.pattern ?? "—"}</code>
                        </p>
                        {r.reason && (
                            <p className="mt-1 flex items-start gap-2 text-xs">
                                <Sparkles className="mt-0.5 h-3.5 w-3.5 shrink-0 text-teal-500" /><span className={muted}>{r.reason}</span>
                            </p>
                        )}
                    </div>
                ))}
            </div>
            {list && pages > 1 && (
                <div className="flex items-center justify-center gap-3">
                    <button disabled={page <= 1} onClick={() => { setPage(page - 1); load(page - 1); }} className={btnSecondary}>Anterior</button>
                    <span className={`text-sm ${muted}`}>Página {fmt(page)} de {fmt(pages)}</span>
                    <button disabled={page >= pages} onClick={() => { setPage(page + 1); load(page + 1); }} className={btnSecondary}>Siguiente</button>
                </div>
            )}
        </section>
    );
}

export default function StagingPanel() {
    const [data, setData] = useState<any>(null);
    const [loading, setLoading] = useState(false);
    const [exKind, setExKind] = useState<ListKind>("titles");
    const [kind, setKind] = useState<ListKind>("titles");
    const [status, setStatus] = useState<string>("dudosa");
    const [search, setSearch] = useState("");
    const [page, setPage] = useState(1);
    const [list, setList] = useState<any>(null);

    const loadOverview = async () => {
        setLoading(true);
        try { setData((await axios.get("/ai-classification/staging")).data); } finally { setLoading(false); }
    };
    const loadList = async (p = page) => {
        setList((await axios.get("/ai-classification/staging/list", { params: { kind, status: status || undefined, search: search || undefined, page: p } })).data);
    };
    useEffect(() => { loadOverview(); }, []);
    useEffect(() => { setPage(1); loadList(1); }, [kind, status]);

    if (!data) return <p className={muted}>Cargando…</p>;
    if (!data.available) {
        return (
            <div className={`${card} p-6`}>
                <Intro>Todavía no existen las tablas de staging en esta base. Se crean con la migración <code>2026_11_29_000001_create_ai_staging_tables</code>.</Intro>
            </div>
        );
    }

    const t = data.titles ?? {};
    const o: Row[] = data.offers ?? [];
    const tr: Row[] = data.trends ?? [];
    const totalTitles = (t.ti ?? 0) + (t.no_ti ?? 0) + (t.dudosa ?? 0);
    const impact = data.impact;
    const statusOptions = kind === "trends" ? TREND_STATUS : OFFER_STATUS;
    const pages = list ? Math.max(1, Math.ceil(list.total / list.per)) : 1;
    const ex = data.examples?.[exKind] ?? {};

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-start gap-3">
                <div className="min-w-72 flex-1">
                    <Intro>
                        Lo que la IA clasificó en la <b>copia local</b> de la base, antes de llevarlo a producción. <b>Nada de esto cambia todavía las ofertas
                        ni los indicadores</b>: sirve para revisar los resultados. En producción se aplican con un comando que respeta lo que ya está decidido.
                    </Intro>
                </div>
                <span className="inline-flex items-center gap-1">
                    <button onClick={() => { loadOverview(); loadList(); }} disabled={loading} className={btnSecondary}>
                        <RefreshCw className={`h-4 w-4 ${loading ? "animate-spin" : ""}`} />Actualizar
                    </button>
                    <Info text="Vuelve a leer los resultados guardados en staging." />
                </span>
            </div>

            {/* ===== Totales ===== */}
            <section className={`${card} space-y-5 p-6`}>
                <SectionTitle icon={Briefcase} title="Títulos de puesto clasificados"
                    help="La IA decide por título: todas las ofertas con el mismo título (sin contar paréntesis ni «(m/w/d)») reciben la misma decisión. Los títulos generales se deciden oferta por oferta." />
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatCard icon={Layers} tone="gray" label="Títulos" value={totalTitles}
                        help="Títulos distintos que la IA ya clasificó en staging."
                        detail={<>{fmt(data.titles_depend)} dependen de la descripción</>} />
                    <StatCard icon={CheckCircle2} tone="teal" label="De TI" value={t.ti ?? 0} help="Títulos cuyo puesto es de tecnología." />
                    <StatCard icon={Ban} tone="slate" label="No son de TI" value={t.no_ti ?? 0} help="Títulos de puestos que no son de TI (ventas, salud, logística…)." />
                    <StatCard icon={HelpCircle} tone="amber" label="Por revisar" value={t.dudosa ?? 0}
                        onClick={() => { setKind("titles"); setStatus("dudosa"); }}
                        help="La IA no pudo decidir solo con el título. Las ofertas con descripción se revisan una por una; las demás quedarán para revisión manual."
                        detail={(t.dudosa ?? 0) > 0 ? <span className="font-semibold text-teal-600 dark:text-teal-300">Ver la lista →</span> : undefined} />
                </div>
                <p className={`text-sm ${muted}`}>
                    Ofertas revisadas una por una (títulos generales o en duda, con su descripción): <b className={strong}>{fmt(sum(o))}</b>
                    {" "}— {fmt(sum(o, "ti"))} de TI, {fmt(sum(o, "no_ti"))} no de TI, {fmt(sum(o, "dudosa"))} por revisar
                    {sum(o, undefined, "regla") > 0 && <> ({fmt(sum(o, "dudosa", "regla"))} por regla: título general sin descripción)</>}.
                    <Info text="Títulos como «Analista» o «Product Manager» no dicen qué hace la persona: cada oferta se clasifica con su descripción. Si no tiene descripción, queda por revisar sin gastar en la IA." />
                </p>
            </section>

            <section className={`${card} space-y-5 p-6`}>
                <SectionTitle icon={Newspaper} title="Reportes de tendencias clasificados"
                    help="Artículos sobre cada tecnología, certificación o lenguaje. Los descartados por regla (generados por GPT sin búsqueda web, cursos, perfiles, empleos, portadas) no usan la IA." />
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatCard icon={TrendingUp} tone="teal" label="Relevantes" value={sum(tr, "relevante")} help="El artículo trata principalmente del tema." />
                    <StatCard icon={VolumeX} tone="slate" label="Ruido" value={sum(tr, "ruido")} help="Solo lo menciona de paso, o es un curso, un perfil, una oferta de empleo o una página de producto."
                        detail={<>{fmt(sum(tr, "ruido", "regla"))} por regla · {fmt(sum(tr, "ruido", "ia"))} por la IA</>} />
                    <StatCard icon={HelpCircle} tone="amber" label="Por revisar" value={sum(tr, "dudosa")}
                        onClick={() => { setKind("trends"); setStatus("dudosa"); }}
                        help="La IA no pudo decidir si el artículo trata del tema." />
                    <StatCard icon={Database} tone="gray" label="Total" value={sum(tr)} help="Reportes con una decisión en staging." />
                </div>
            </section>

            {/* ===== Efecto estimado ===== */}
            <section className={`${card} space-y-4 p-6`}>
                <SectionTitle icon={Hourglass} title="Si se aplica en esta base"
                    help="Estimación de cuántas ofertas y artículos cambiarían de estado al aplicar los resultados. Las decisiones que ya existen (manuales, por palabra clave o ya clasificadas) se respetan." />
                {impact ? (
                    <>
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="rounded-xl border p-4 dark:border-[#1E3A4A]">
                                <p className={`text-sm font-semibold ${muted}`}>Ofertas que se clasificarían</p>
                                <p className={`mt-1 text-2xl font-extrabold ${strong}`}>{fmt(impact.totals.offers.ti + impact.totals.offers.no_ti + impact.totals.offers.dudosa)}</p>
                                <p className={`text-sm ${muted}`}>{fmt(impact.totals.offers.ti)} de TI · {fmt(impact.totals.offers.no_ti)} no de TI · {fmt(impact.totals.offers.dudosa)} por revisar</p>
                                <p className={`mt-2 text-xs ${muted}`}>Seguirían pendientes: <b className={strong}>{fmt(impact.totals.offers.pending_after)}</b> (de {fmt(impact.offers.pending_now)} pendientes hoy)</p>
                            </div>
                            <div className="rounded-xl border p-4 dark:border-[#1E3A4A]">
                                <p className={`text-sm font-semibold ${muted}`}>Artículos de tendencias que se clasificarían</p>
                                <p className={`mt-1 text-2xl font-extrabold ${strong}`}>{fmt(impact.totals.trends.relevante + impact.totals.trends.ruido + impact.totals.trends.dudosa)}</p>
                                <p className={`text-sm ${muted}`}>{fmt(impact.totals.trends.relevante)} relevantes · {fmt(impact.totals.trends.ruido)} ruido · {fmt(impact.totals.trends.dudosa)} por revisar</p>
                                <p className={`mt-2 text-xs ${muted}`}>Seguirían pendientes: <b className={strong}>{fmt(impact.totals.trends.pending_after)}</b> (de {fmt(impact.trends.pending_now)} pendientes hoy)</p>
                            </div>
                        </div>
                        <p className={`text-xs ${muted}`}>
                            Calculado el {fmtDate(impact.at)} contra esta base. Se recalcula al recoger resultados (<code>ai:classify-history --staging --collect</code>)
                            o con <code>ai:apply-staging --dry-run</code>; en producción el número real puede variar porque allí hay ofertas nuevas.
                        </p>
                    </>
                ) : (
                    <p className={`text-sm ${muted}`}>
                        Todavía no se calculó. Se calcula al recoger resultados (<code>php artisan ai:classify-history --staging --collect</code>)
                        o con <code>php artisan ai:apply-staging --dry-run</code>.
                    </p>
                )}
            </section>

            {/* ===== Revisión de las exclusiones por palabra clave ===== */}
            {data.keywords && <KeywordReview summary={data.keywords} />}

            {/* ===== Ejemplos al azar ===== */}
            <section className={`${card} space-y-4 p-6`}>
                <SectionTitle icon={Shuffle} title="Ejemplos al azar"
                    help="Cinco ejemplos de cada decisión, elegidos al azar cada vez que se actualiza. Sirven para comprobar rápido si la IA está decidiendo bien."
                    right={<Pills value={exKind} onChange={setExKind} options={[["titles", "Títulos"], ["offers", "Ofertas una por una"], ["trends", "Tendencias"]] as const} />} />
                <div className="grid gap-4 lg:grid-cols-3">
                    {(exKind === "trends" ? TREND_STATUS : OFFER_STATUS).map(([s, label]) => (
                        <div key={s} className="space-y-2">
                            <p className={`text-sm font-bold ${strong}`}>{label}</p>
                            {(ex[s] ?? []).length === 0 && <p className={`text-xs ${muted}`}>Sin ejemplos.</p>}
                            {(ex[s] ?? []).map((r: any, i: number) => <Item key={`${s}${i}`} kind={exKind} r={{ ...r, status: s }} />)}
                        </div>
                    ))}
                </div>
            </section>

            {/* ===== Listado ===== */}
            <section className={`${card} space-y-4 p-6`}>
                <SectionTitle icon={Search} title="Buscar en los resultados"
                    help="Todos los resultados guardados en staging, ordenados de menor a mayor confianza (primero lo más dudoso)." />
                <div className="flex flex-wrap items-center gap-3">
                    <Pills value={kind} onChange={(k) => { setKind(k); setStatus("dudosa"); setSearch(""); }}
                        options={[["titles", "Títulos"], ["offers", "Ofertas una por una"], ["trends", "Tendencias"]] as const} />
                    <Pills value={status} onChange={setStatus} options={statusOptions} />
                    <form className="ml-auto flex items-center gap-2" onSubmit={(e) => { e.preventDefault(); setPage(1); loadList(1); }}>
                        <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={kind === "trends" ? "Buscar artículo o tecnología" : "Buscar un título de puesto"}
                            className="w-64 rounded-xl border bg-white px-3 py-2 text-sm dark:bg-[#0A2540] dark:border-[#1E3A4A]" />
                        <button type="submit" className={btnSecondary}><Search className="h-4 w-4" />Buscar</button>
                    </form>
                </div>
                <p className={`text-sm ${muted}`}>{list ? `${fmt(list.total)} resultados` : "…"}</p>
                <div className="space-y-2">
                    {(list?.rows ?? []).map((r: any, i: number) => <Item key={`${kind}${r.id ?? r.title}${i}`} kind={kind} r={r} />)}
                </div>
                {list && pages > 1 && (
                    <div className="flex items-center justify-center gap-3">
                        <button disabled={page <= 1} onClick={() => { setPage(page - 1); loadList(page - 1); }} className={btnSecondary}>Anterior</button>
                        <span className={`text-sm ${muted}`}>Página {fmt(page)} de {fmt(pages)}</span>
                        <button disabled={page >= pages} onClick={() => { setPage(page + 1); loadList(page + 1); }} className={btnSecondary}>Siguiente</button>
                    </div>
                )}
            </section>

            {/* ===== Datos técnicos ===== */}
            <p className={`text-xs ${muted}`}>
                Paquetes de staging: {fmt(data.batches_done)} recogidos, {fmt(data.batches_in_flight)} en proceso · costo {usdExact(data.cost)}
                {data.submitted_at && <> · iniciado el {data.submitted_at}</>}
                {data.last_run_label && <> · última recogida {data.last_run_label}</>}
                {" "}· versiones de prompt usadas: {(data.prompts ?? []).map((p: any) => `${p.kind === "offers" ? "ofertas" : "tendencias"} v${p.version}${p.was_active ? " (activa)" : ""}`).join(", ") || "—"}
            </p>
        </div>
    );
}
