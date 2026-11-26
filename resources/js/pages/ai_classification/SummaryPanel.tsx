import axios from "axios";
import { useState } from "react";
import { Ban, Briefcase, CheckCircle2, CircleDollarSign, Filter, HelpCircle, History, Hourglass, Newspaper, RefreshCw, TrendingUp, VolumeX } from "lucide-react";
import { fmt, usd } from "./shared";
import { Info, Intro, ProgressBar, SectionTitle, StatCard, btnSecondary, card, muted, strong } from "./ui";

type Row = { s: string; o: string | null; n: number | string };

const sum = (rows: Row[], s: string | string[], o?: string) =>
    rows.filter((r) => (Array.isArray(s) ? s.includes(r.s) : r.s === s) && (o === undefined || r.o === o)).reduce((a, r) => a + Number(r.n), 0);

export default function SummaryPanel({ summary, onChange, onReview }: { summary: any; onChange: (s: any) => void; onReview: (k: "offers" | "trends") => void }) {
    const [loading, setLoading] = useState(false);
    const refresh = async () => {
        setLoading(true);
        try { onChange((await axios.get("/ai-classification/summary")).data); } finally { setLoading(false); }
    };
    const st = summary.settings;
    const o: Row[] = summary.offers;
    const t: Row[] = summary.trends;

    const oTi = sum(o, "ti"), oNo = sum(o, "no_ti"), oDud = sum(o, "dudosa"), oPend = sum(o, ["pendiente", "en_proceso"]);
    const tRel = sum(t, "relevante"), tRui = sum(t, "ruido"), tDud = sum(t, "dudosa"), tPend = sum(t, ["pendiente", "en_proceso"]);
    const histOffers = Math.max(0, oPend - Number(summary.pending_new?.offers ?? 0));
    const histTrends = Math.max(0, tPend - Number(summary.pending_new?.trends ?? 0));
    const inProcess = sum(o, "en_proceso") + sum(t, "en_proceso");

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-start gap-3">
                <div className="flex-1 min-w-72">
                    <Intro>
                        Cómo va la clasificación: cuántas ofertas son de TI, cuántas no, cuántas necesitan que alguien las revise y cuántas
                        esperan su turno. Haz clic en <b>Por revisar</b> para decidirlas.
                    </Intro>
                </div>
                <span className="inline-flex items-center gap-1">
                    <button onClick={refresh} disabled={loading} className={btnSecondary}>
                        <RefreshCw className={`h-4 w-4 ${loading ? "animate-spin" : ""}`} />Actualizar
                    </button>
                    <Info text={`Vuelve a leer los números. Se recalculan solos tras cada clasificación y cada 10 minutos (últimos: ${summary.counts_label ?? "—"}).`} />
                </span>
            </div>

            {/* ===== Ofertas ===== */}
            <section className={`${card} space-y-5 p-6`}>
                <SectionTitle icon={Briefcase} title="Ofertas de empleo"
                    help="Cada oferta tiene un solo estado. Los indicadores dejan fuera solo las que no son de TI." />
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatCard icon={CheckCircle2} tone="teal" label="De TI" value={oTi}
                        help="Ofertas que la IA o una persona confirmaron como de TI. Cuentan en todos los indicadores." />
                    <StatCard icon={Ban} tone="slate" label="No son de TI" value={oNo}
                        help="Ofertas que no son de TI (ventas, atención al cliente, etc.). No cuentan en los indicadores."
                        detail={<>{fmt(sum(o, "no_ti", "keyword"))} descartadas por palabra clave · {fmt(sum(o, "no_ti", "ia"))} clasificadas automáticamente · {fmt(sum(o, "no_ti", "manual"))} revisadas a mano</>} />
                    <StatCard icon={HelpCircle} tone="amber" label="Por revisar" value={oDud} onClick={() => onReview("offers")}
                        help="La IA no pudo decidir (por ejemplo, «Product Manager» sin descripción). Siguen contando en los indicadores hasta que alguien decida, para no perder ofertas que sí podrían ser de TI."
                        detail={oDud > 0 ? <span className="font-semibold text-teal-600 dark:text-teal-300">Revisar ahora →</span> : "Nada pendiente de revisión"} />
                    <StatCard icon={Hourglass} tone="gray" label="Pendientes" value={oPend}
                        help="Ofertas que la IA todavía no revisó. Mientras tanto cuentan en los indicadores. Las nuevas se clasifican una vez al día."
                        detail={<>{fmt(histOffers)} del histórico · {fmt(summary.pending_new?.offers ?? 0)} nuevas</>} />
                </div>
                <ProgressBar label="Avance de la clasificación de ofertas"
                    help="Parte de las ofertas que ya tienen una decisión (de TI, no de TI o por revisar). Lo gris aún no se revisa."
                    parts={[
                        { label: "De TI", value: oTi, tone: "teal" }, { label: "No son de TI", value: oNo, tone: "slate" },
                        { label: "Por revisar", value: oDud, tone: "amber" }, { label: "Pendientes", value: oPend, tone: "gray" },
                    ]} />
            </section>

            {/* ===== Tendencias ===== */}
            <section className={`${card} space-y-5 p-6`}>
                <SectionTitle icon={Newspaper} title="Reportes de tendencias"
                    help="Artículos encontrados en internet sobre cada tecnología, certificación o lenguaje. Solo los relevantes deberían sumar en los rankings." />
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatCard icon={TrendingUp} tone="teal" label="Relevantes" value={tRel}
                        help="Artículos cuyo tema principal es la tecnología, certificación o lenguaje. Son los que valen como tendencia." />
                    <StatCard icon={VolumeX} tone="slate" label="Ruido" value={tRui}
                        help="Artículos que solo la mencionan de paso, perfiles, cursos, ofertas de empleo o páginas de producto. No aportan a la tendencia."
                        detail={<>{fmt(sum(t, "ruido", "regla"))} descartados por regla · {fmt(sum(t, "ruido", "ia"))} clasificados automáticamente · {fmt(sum(t, "ruido", "manual"))} revisados a mano</>} />
                    <StatCard icon={HelpCircle} tone="amber" label="Por revisar" value={tDud} onClick={() => onReview("trends")}
                        help="La IA no pudo decidir si el artículo trata realmente del tema. Siguen contando hasta que alguien decida."
                        detail={tDud > 0 ? <span className="font-semibold text-teal-600 dark:text-teal-300">Revisar ahora →</span> : "Nada pendiente de revisión"} />
                    <StatCard icon={Hourglass} tone="gray" label="Pendientes" value={tPend}
                        help="Artículos que todavía no se revisan. Los nuevos se clasifican una vez al día."
                        detail={<>{fmt(histTrends)} del histórico · {fmt(summary.pending_new?.trends ?? 0)} nuevos</>} />
                </div>
                <ProgressBar label="Avance de la clasificación de tendencias"
                    help="Parte de los artículos que ya tienen una decisión. Lo gris aún no se revisa."
                    parts={[
                        { label: "Relevantes", value: tRel, tone: "teal" }, { label: "Ruido", value: tRui, tone: "slate" },
                        { label: "Por revisar", value: tDud, tone: "amber" }, { label: "Pendientes", value: tPend, tone: "gray" },
                    ]} />
            </section>

            {/* ===== Tarjetas pequeñas ===== */}
            <div className="grid gap-4 md:grid-cols-3">
                <div className={`${card} p-5`}>
                    <div className="flex items-center gap-2">
                        <CircleDollarSign className="h-5 w-5 text-teal-500" />
                        <span className={`text-sm font-semibold ${muted}`}>Costo del mes</span>
                        <Info text="Lo que se pagó al proveedor de IA este mes por las clasificaciones. Lo nuevo de cada día cuesta centavos; revisar a mano no cuesta nada." />
                    </div>
                    <p className={`mt-2 text-2xl font-extrabold ${strong}`}>{usd(summary.cost_month)}</p>
                    <p className={`text-xs ${muted}`}>Desde el inicio: {usd(summary.cost_total)}</p>
                </div>

                <div className={`${card} p-5`}>
                    <div className="flex items-center gap-2">
                        <History className="h-5 w-5 text-teal-500" />
                        <span className={`text-sm font-semibold ${muted}`}>Clasificación del histórico</span>
                        <Info text="Las ofertas y artículos que ya existían antes de instalar el módulo se clasifican una sola vez, en paquetes que la IA devuelve en hasta 24 horas. Se inicia solo con la autorización del área usuaria, después de conocer el costo." />
                    </div>
                    {st.history_submitted_at ? (
                        <>
                            <p className={`mt-2 text-lg font-bold ${strong}`}>{inProcess > 0 || summary.batches_in_flight > 0 ? "En curso" : "Enviado"}</p>
                            <p className={`text-xs ${muted}`}>
                                Iniciada el {st.history_submitted_label ?? st.history_submitted_at}. {summary.batches_in_flight > 0 ? `${fmt(summary.batches_in_flight)} paquetes en proceso; ` : ""}
                                {fmt(histOffers)} ofertas y {fmt(histTrends)} artículos por clasificar.
                            </p>
                        </>
                    ) : (
                        <>
                            <p className={`mt-2 text-lg font-bold ${strong}`}>Aún no iniciada</p>
                            <p className={`text-xs ${muted}`}>{fmt(histOffers)} ofertas y {fmt(histTrends)} artículos esperan la autorización para clasificarse.</p>
                        </>
                    )}
                </div>

                <div className={`${card} p-5`}>
                    <div className="flex items-center gap-2">
                        <Filter className="h-5 w-5 text-teal-500" />
                        <span className={`text-sm font-semibold ${muted}`}>Tendencias en los rankings</span>
                        <Info text="Cuando se active, los rankings dejarán de sumar los artículos marcados como ruido. Se activa después de clasificar el histórico y revisar su efecto." />
                    </div>
                    <p className={`mt-2 text-lg font-bold ${strong}`}>{st.trends_filter_enabled ? "Solo cuentan los relevantes" : "Todavía cuentan todos"}</p>
                    <p className={`text-xs ${muted}`}>{st.trends_filter_enabled ? "El ruido ya no suma en los rankings." : "El ruido aún suma en los rankings (filtro no activado)."}</p>
                </div>
            </div>
        </div>
    );
}
