// Totalizador del dashboard principal: tarjetas con las cifras generales y, al hacer clic, un panel con el desglose.
// Todo llega precalculado en la prop "summary" (SummaryFacts, paso "resumen" de indicators:refresh-all), con el mismo
// criterio que los indicadores; aquí no se hace ninguna petición.
import { ReactNode, useState } from "react";
import { Link } from "@inertiajs/react";
import { ArrowUpRight, Briefcase, Building2, CalendarClock, Globe2, GraduationCap, MapPin, Newspaper, Rss, Sparkles, Users, type LucideIcon } from "lucide-react";
import HelpIcon from "@/components/ui/HelpIcon";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@/components/ui/sheet";

type Row = { name: string; n: number; pct: number };
type SourceRow = Row & { full_pct: number; last_at: string | null; active: boolean };
type CareerRow = Row & { roles: number; secondary: number };

type ScopeData = {
    year: number | null;
    period: string | null;
    label: string;
    calculated_at: string;
    offers: { total: number; full_pct: number; pending_pct: number; last_at: string | null };
    sources: { total: number; active: number; rows: SourceRow[] };
    countries: { total: number; unknown: number; unknown_pct: number; rows: Row[] };
    region: { pe: number; pe_pct: number; latam: number; latam_pct: number; rest: number; rest_pct: number; rows: Row[] };
    companies: { total: number; offers: number; rows: Row[] };
    trends: { total: number; mentions: number; pending_pct: number; last_at: string | null; types: Row[]; rows: Row[] };
    roles: { total: number; catalog: number; offers: number; rows: Row[] };
    careers: { total: number; catalog: number; rows: CareerRow[] };
    emerging: { total: number; catalog: number; offers: number; offers_pct: number; rows: Row[] };
};
export type Summary = { actual: ScopeData; total: ScopeData };

type Key = "offers" | "trends" | "companies" | "countries" | "sources" | "roles" | "careers" | "emerging" | "region" | "updated";
type Card = { key: Key; icon: LucideIcon; title: string; value: string; note: string; help: string };

const nf = new Intl.NumberFormat("es-PE");
const pf = new Intl.NumberFormat("es-PE", { maximumFractionDigits: 1 });
const pct = (x: number) => `${pf.format(x)}\u00a0%`;

function cards(d: ScopeData, semester: boolean): Card[] {
    const when = semester ? `publicadas en ${d.label}` : "de todo el histórico";
    return [
        { key: "offers", icon: Briefcase, title: "Vacantes TI", value: nf.format(d.offers.total), note: `Última: ${d.offers.last_at ?? "—"}`,
            help: `Ofertas de empleo ${when}, sin ofertas que no son de TI, sin cursos de academias y sin avisos repetidos. Es la misma base de los indicadores.` },
        { key: "trends", icon: Newspaper, title: "Tendencias", value: nf.format(d.trends.total), note: `${nf.format(d.trends.mentions)} menciones`,
            help: "Publicaciones distintas (artículos, informes, estudios y eventos) que hablan de una tecnología, lenguaje, certificación o metodología activa del Observatorio." },
        { key: "companies", icon: Building2, title: "Empresas", value: nf.format(d.companies.total), note: "con vacantes TI",
            help: "Empresas distintas con al menos una vacante TI válida y región conocida. Es la misma cifra del indicador de Empresas." },
        { key: "countries", icon: Globe2, title: "Países", value: nf.format(d.countries.total), note: d.countries.rows[0] ? `1.º ${d.countries.rows[0].name}` : "—",
            help: "Países distintos con vacantes TI válidas. Las formas de escribir un mismo país se cuentan una vez; remoto y mundial no cuentan como país." },
        { key: "sources", icon: Rss, title: "Fuentes activas", value: nf.format(d.sources.active), note: `de ${d.sources.total} con vacantes`,
            help: "Bolsas de empleo que entregaron vacantes TI válidas en los 30 días anteriores al último cálculo." },
        { key: "roles", icon: Users, title: "Roles pedidos", value: nf.format(d.roles.total), note: `de ${d.roles.catalog} del catálogo`,
            help: "Roles del catálogo con al menos una oferta confirmada como TI. Sale de Hallazgos por rol, que no cuenta las ofertas dudosas o sin clasificar." },
        { key: "careers", icon: GraduationCap, title: "Carreras ISIL", value: `${d.careers.total} de ${d.careers.catalog}`, note: "con roles demandados",
            help: "Carreras activas de ISIL que cubren, como principal o secundaria, al menos un rol con demanda." },
        { key: "emerging", icon: Sparkles, title: "Oportunidades", value: nf.format(d.emerging.total), note: `${pct(d.emerging.offers_pct)} de las ofertas`,
            help: "Oportunidades emergentes: roles con demanda que ninguna carrera de ISIL cubre hoy. El porcentaje es sobre las ofertas con rol." },
        { key: "region", icon: MapPin, title: "Perú y LatAm", value: pct(d.region.latam_pct), note: `Perú: ${pct(d.region.pe_pct)}`,
            help: "Porcentaje de las vacantes TI que son de Latinoamérica (Perú incluido) y, debajo, solo de Perú." },
        { key: "updated", icon: CalendarClock, title: "Actualizado", value: d.calculated_at.slice(0, 10), note: `${d.calculated_at.slice(11)} (hora de Perú)`,
            help: "Fecha del último cálculo de estas cifras. Se recalculan cada día junto con los indicadores." },
    ];
}

export default function SummaryCards({ summary }: { summary: Summary }) {
    const [scope, setScope] = useState<"actual" | "total">("actual");
    const [open, setOpen] = useState<Key | null>(null);
    const d = summary[scope];
    const list = cards(d, scope === "actual");
    const active = list.find((c) => c.key === open);

    return (
        <section aria-label="Resumen general" className="@container mb-6">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-base font-semibold text-[#0A4E61] dark:text-slate-100">Resumen general</h2>
                <div role="group" aria-label="Periodo del resumen" className="inline-flex rounded-xl border border-[#A7E5F6] bg-white p-1 dark:border-slate-700 dark:bg-slate-800">
                    {(["actual", "total"] as const).map((s) => (
                        <button
                            key={s}
                            type="button"
                            aria-pressed={scope === s}
                            onClick={() => setScope(s)}
                            className={`min-h-9 rounded-lg px-3 text-xs font-medium transition ${
                                scope === s ? "bg-[#0A4E61] text-white dark:bg-sky-600" : "text-[#0A4E61] hover:bg-[#ECFAFD] dark:text-slate-200 dark:hover:bg-slate-700"
                            }`}
                        >
                            {s === "actual" ? `Semestre actual (${summary.actual.label})` : "Todo el histórico"}
                        </button>
                    ))}
                </div>
            </div>

            <div className="grid grid-cols-2 gap-3 @xl:grid-cols-3 @3xl:grid-cols-5">
                {list.map((c) => (
                    <div
                        key={c.key}
                        className={`relative rounded-xl border border-[#D9EEF5] bg-white transition hover:border-[#1CBCE8] hover:shadow-sm dark:border-slate-700 dark:bg-slate-900 ${
                            c.key === "updated" ? "@xl:col-span-3 @3xl:col-span-1" : ""
                        }`}
                    >
                        <button
                            type="button"
                            aria-haspopup="dialog"
                            aria-label={`${c.title}: ${c.value}. Ver desglose`}
                            onClick={() => setOpen(c.key)}
                            className="flex h-full w-full flex-col items-start rounded-xl p-3 text-left focus-visible:outline-2 focus-visible:outline-[#1CBCE8]"
                        >
                            <span className="flex w-full items-center gap-1.5 pr-6 text-xs font-medium text-[#3B6E7C] dark:text-slate-400">
                                <c.icon className="h-4 w-4 shrink-0 text-[#1192B5]" aria-hidden />
                                <span className="truncate">{c.title}</span>
                            </span>
                            <span className="mt-1 text-xl font-bold tabular-nums text-[#0A4E61] dark:text-slate-100">{c.value}</span>
                            <span className="text-xs text-slate-500 dark:text-slate-400">{c.note}</span>
                        </button>
                        {/* fuera del botón: un control no puede ir dentro de otro */}
                        <span className="absolute right-2 top-2.5">
                            <HelpIcon text={c.help} />
                        </span>
                    </div>
                ))}
            </div>

            <Sheet open={!!active} onOpenChange={(o) => !o && setOpen(null)}>
                <SheetContent side="right" className="w-full gap-0 overflow-y-auto p-0 sm:max-w-2xl">
                    {active && (
                        <>
                            <SheetHeader className="border-b bg-gradient-to-r from-sky-50 to-cyan-50 p-6 pr-12 dark:from-[#0A2540] dark:to-[#0d3354]">
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{d.label}</p>
                                <SheetTitle className="text-2xl font-extrabold text-sky-700 dark:text-sky-300">
                                    {active.title}: {active.value}
                                </SheetTitle>
                                <SheetDescription className="text-sm text-slate-600 dark:text-slate-300">{active.help}</SheetDescription>
                            </SheetHeader>
                            <div className="space-y-6 p-6">
                                <Detail k={active.key} d={d} />
                            </div>
                        </>
                    )}
                </SheetContent>
            </Sheet>
        </section>
    );
}

function Detail({ k, d }: { k: Key; d: ScopeData }) {
    const q = d.year ? `?year=${d.year}&period=${d.period}` : "";
    switch (k) {
        case "offers":
            return (
                <>
                    {d.offers.pending_pct >= 5 && (
                        <Note>
                            El {pct(d.offers.pending_pct)} de estas vacantes aún no pasa por la clasificación con IA, así que puede haber ofertas que no son de TI. La
                            cifra bajará cuando se clasifiquen.
                        </Note>
                    )}
                    <Sources d={d} />
                </>
            );
        case "sources":
            return <Sources d={d} />;
        case "trends":
            return (
                <>
                    {d.trends.pending_pct >= 5 && (
                        <Note>El {pct(d.trends.pending_pct)} de las menciones aún no tiene revisión de relevancia con IA; puede incluir algunas poco relacionadas.</Note>
                    )}
                    <Bars title="Por tipo de publicación" unit="Publicaciones" rows={d.trends.types} />
                    <Bars title="Temas con más publicaciones" unit="Publicaciones" rows={d.trends.rows} hint="Una publicación puede tratar varios temas." />
                    <p className="text-xs text-slate-500">Última tendencia encontrada: {d.trends.last_at ?? "—"}.</p>
                </>
            );
        case "companies":
            return (
                <>
                    <Bars title="Empresas con más vacantes" unit="Vacantes" rows={d.companies.rows} hint="Incluye consultoras y agencias de selección que publican para otras empresas." />
                    <More href={`/dashboard/indicators/companies${q}`}>Ver el indicador de Empresas</More>
                </>
            );
        case "countries":
            return (
                <>
                    <Bars title="Países con más vacantes" unit="Vacantes" rows={d.countries.rows} />
                    <p className="text-xs text-slate-500">
                        {nf.format(d.countries.unknown)} vacantes ({pct(d.countries.unknown_pct)}) no indican un país: son remotas, mundiales o de varios países.
                    </p>
                </>
            );
        case "region":
            return (
                <>
                    <Bars
                        title="Distribución"
                        unit="Vacantes"
                        rows={[
                            { name: "Perú", n: d.region.pe, pct: d.region.pe_pct },
                            { name: "Resto de Latinoamérica", n: d.region.latam - d.region.pe, pct: Math.round(10 * (d.region.latam_pct - d.region.pe_pct)) / 10 },
                            { name: "Resto del mundo y sin país", n: d.region.rest, pct: d.region.rest_pct },
                        ]}
                    />
                    <Bars title="Países de Latinoamérica" unit="Vacantes" rows={d.region.rows} />
                </>
            );
        case "roles":
            return (
                <>
                    <Bars title="Roles más pedidos" unit="Ofertas" rows={d.roles.rows} hint={rolesHint(d)} />
                    <More href={`/dashboard/indicators/roles${q}`}>Ver Hallazgos por rol</More>
                </>
            );
        case "careers":
            return (
                <>
                    <Bars
                        title="Demanda por carrera"
                        unit="Ofertas"
                        rows={d.careers.rows}
                        extra={(r) => `${(r as CareerRow).roles} roles como principal y ${(r as CareerRow).secondary} como secundaria`}
                        hint="Las ofertas cuentan en la carrera principal de cada rol. El porcentaje es sobre las ofertas con rol; el resto son roles emergentes y transversales."
                    />
                    <More href={`/dashboard/indicators/roles${q}`}>Ver Hallazgos por rol</More>
                </>
            );
        case "emerging":
            return (
                <>
                    <Bars title="Roles que ISIL no cubre hoy" unit="Ofertas" rows={d.emerging.rows} hint={rolesHint(d)} />
                    <More href={`/dashboard/indicators/roles${q}`}>Ver Hallazgos por rol</More>
                </>
            );
        case "updated":
            return (
                <dl className="divide-y rounded-xl border text-sm dark:divide-slate-700 dark:border-slate-700">
                    {[
                        ["Último cálculo de este resumen", `${d.calculated_at} (hora de Perú)`],
                        ["Última vacante recibida", d.offers.last_at ?? "—"],
                        ["Última tendencia encontrada", d.trends.last_at ?? "—"],
                    ].map(([t, v]) => (
                        <div key={t} className="flex flex-wrap justify-between gap-2 p-3">
                            <dt className="text-slate-600 dark:text-slate-300">{t}</dt>
                            <dd className="font-semibold text-[#0A2540] dark:text-slate-100">{v}</dd>
                        </div>
                    ))}
                </dl>
            );
    }
}

const rolesHint = (d: ScopeData) =>
    `Solo ofertas confirmadas como TI y con rol asignado (${nf.format(d.roles.offers)})${d.year ? "" : ", desde 2024"}; por eso son menos que las vacantes.`;

function Sources({ d }: { d: ScopeData }) {
    return (
        <div>
            <h3 className="mb-2 text-sm font-semibold text-[#0A2540] dark:text-slate-100">Vacantes por fuente</h3>
            <div className="overflow-x-auto rounded-xl border dark:border-slate-700">
                <table className="w-full text-sm">
                    <thead className="bg-slate-50 text-left text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <tr>
                            <th className="p-2.5 font-semibold">Fuente</th>
                            <th className="p-2.5 text-right font-semibold">Vacantes</th>
                            <th className="hidden p-2.5 text-right font-semibold sm:table-cell">% del total</th>
                            <th className="p-2.5 text-right font-semibold">Descripción completa</th>
                            <th className="hidden p-2.5 text-right font-semibold sm:table-cell">Última recibida</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y dark:divide-slate-700">
                        {d.sources.rows.map((r) => (
                            <tr key={r.name} className="text-slate-700 dark:text-slate-300">
                                <td className="p-2.5">
                                    <span className="font-medium text-[#0A2540] dark:text-slate-100">{r.name}</span>
                                    {!r.active && <span className="block w-fit whitespace-nowrap rounded-full sm:ml-1.5 sm:inline bg-slate-100 px-2 py-0.5 text-[11px] text-slate-600 dark:bg-slate-700 dark:text-slate-300">sin novedades</span>}
                                    <span className="block text-xs text-slate-500 sm:hidden">Última: {r.last_at ?? "—"}</span>
                                </td>
                                <td className="p-2.5 text-right tabular-nums">
                                    {nf.format(r.n)}
                                    <span className="block text-xs text-slate-500 sm:hidden">{share(r)}</span>
                                </td>
                                <td className="hidden p-2.5 text-right tabular-nums sm:table-cell">{share(r)}</td>
                                <td className="p-2.5 text-right tabular-nums">{pct(r.full_pct)}</td>
                                <td className="hidden whitespace-nowrap p-2.5 text-right tabular-nums sm:table-cell">{r.last_at ?? "—"}</td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot className="border-t bg-slate-50 font-semibold text-[#0A2540] dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        <tr>
                            <td className="p-2.5">Total</td>
                            <td className="p-2.5 text-right tabular-nums">{nf.format(d.offers.total)}</td>
                            <td className="hidden p-2.5 text-right sm:table-cell">100 %</td>
                            <td className="p-2.5 text-right tabular-nums">{pct(d.offers.full_pct)}</td>
                            <td className="hidden whitespace-nowrap p-2.5 text-right tabular-nums sm:table-cell">{d.offers.last_at ?? "—"}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p className="mt-2 text-xs text-slate-500">
                Descripción completa: el aviso guardado tiene al menos 1,000 caracteres; algunas fuentes solo entregan un extracto. "Sin novedades": sin vacantes nuevas en
                los 30 días anteriores al cálculo.
            </p>
        </div>
    );
}

/** "0 %" con vacantes confunde: se muestra "< 0.1 %". */
const share = (r: Row) => (r.n > 0 && r.pct === 0 ? "<\u00a00.1\u00a0%" : pct(r.pct));

function Bars({ title, unit, rows, hint, extra }: { title: string; unit: string; rows: Row[]; hint?: string; extra?: (r: Row) => string }) {
    const max = Math.max(1, ...rows.map((r) => r.n));
    return (
        <div>
            <div className="mb-2 flex items-baseline justify-between gap-2">
                <h3 className="text-sm font-semibold text-[#0A2540] dark:text-slate-100">{title}</h3>
                <span className="text-xs text-slate-500">{unit}</span>
            </div>
            <ul className="space-y-2.5">
                {rows.map((r) => (
                    <li key={r.name} className="text-sm">
                        <div className="flex justify-between gap-3">
                            <span className="min-w-0 text-slate-700 dark:text-slate-300">{r.name}</span>
                            <span className="whitespace-nowrap tabular-nums text-slate-500 dark:text-slate-400">
                                <b className="text-[#0A2540] dark:text-slate-100">{nf.format(r.n)}</b> · {share(r)}
                            </span>
                        </div>
                        <div className="mt-1 h-1.5 rounded-full bg-slate-100 dark:bg-slate-800" aria-hidden>
                            <div className="h-full rounded-full bg-[#1CBCE8]" style={{ width: `${Math.max(1, (100 * r.n) / max)}%` }} />
                        </div>
                        {extra && <p className="mt-0.5 text-xs text-slate-500">{extra(r)}</p>}
                    </li>
                ))}
                {rows.length === 0 && <li className="text-sm text-slate-500">Sin datos en este periodo.</li>}
            </ul>
            {hint && <p className="mt-2 text-xs text-slate-500">{hint}</p>}
        </div>
    );
}

function Note({ children }: { children: ReactNode }) {
    return <p className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">{children}</p>;
}

function More({ href, children }: { href: string; children: ReactNode }) {
    return (
        <Link href={href} className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-sky-700 hover:underline dark:text-sky-300">
            {children} <ArrowUpRight className="h-4 w-4" aria-hidden />
        </Link>
    );
}
