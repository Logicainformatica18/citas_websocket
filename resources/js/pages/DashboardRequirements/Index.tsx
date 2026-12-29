// Requisitos y funciones (docs/produccion/nuevos_indicadores/05_requisitos_funciones_propuesta.md §4).
// Lo que piden las ofertas TI con texto completo: requisitos (obligatorio / deseable), experiencia, formación, idiomas y
// funciones, por semestre, carrera ISIL, rol y ámbito. Datos: precálculo requirement_indicator_period (RequirementFacts,
// indicators:refresh-all). Filtros en la URL.
import AppLayout from "@/layouts/app-layout";
import { Head, router, usePage } from "@inertiajs/react";
import { type BreadcrumbItem } from "@/types";
import { useMemo, useState } from "react";
import { AlertTriangle, ArrowDownRight, ArrowUpRight, BookOpen, ChevronRight, Download, Info, Minus } from "lucide-react";
import HelpIcon from "@/components/ui/HelpIcon";
import { PERIOD_LABEL, PERIOD_OPTIONS, type Period, useCurrentSemester, yearOptions } from "@/lib/semester";
import { type CoverageData, LevelsTab, type LevelsData, MatrixTab, NoMatchTab } from "./OpportunityTabs";
import { CatalogDialog, type PanelTarget, RequirementSheet } from "./RequirementPanel";

type Scope = "todos" | "pe" | "latam" | "resto";
type Item = { key: string; req: number; des: number; pct: number; pct_req: number; pct_des: number };
type Requirement = Item & { type: string; item_id: number | null; variation: number | null };
type RoleOption = { id: number; slug: string; name: string; family: string; career_id: number | null; career2_id: number | null; n: number };

type Props = {
    filters: { year: number; period: Period; scope: Scope; career: number | null; role: string | null };
    meta: {
        year: number;
        period: Period;
        periodo_label: string;
        updated_at: string | null;
        catalog_reviewed: number;
        catalog: number;
        thresholds: { min: number; small: number; variation: number };
    };
    data: {
        n: number;
        vacancies: number;
        coverage_pct: number;
        scopes: Record<"pe" | "latam" | "resto", number> | null;
        langs: Item[];
        sources: Item[];
        sample: "insuficiente" | "pequena" | "ok";
        variation: boolean;
        variation_reason: string | null;
        previous: { year: number; period: Period; n: number };
        technical: Requirement[];
        soft: Requirement[];
        language_req: Requirement[];
        domain: Requirement[];
        functions: Requirement[];
        experience: Item[];
        education: Item[];
        education_area: Item[];
        languages: Item[];
        coverage: CoverageData;
        levels: LevelsData;
    };
    roles: RoleOption[];
    careers: { id: number; name: string }[];
};

const URL = "/dashboard/indicators/requirements";
const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: "/dashboard" },
    { title: "Requisitos y funciones", href: URL },
];
const nf = new Intl.NumberFormat("es-PE");

const SCOPES: { key: Scope; label: string }[] = [
    { key: "todos", label: "Todos" },
    { key: "pe", label: "Perú" },
    { key: "latam", label: "LatAm" },
    { key: "resto", label: "Resto del mundo" },
];

// Tipos de requisito: etiqueta y color del chip
const TYPES: { key: string; label: string; chip: string }[] = [
    { key: "tecnologia", label: "Tecnología / herramienta", chip: "bg-sky-50 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300" },
    { key: "conocimiento", label: "Conocimiento técnico", chip: "bg-violet-50 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300" },
    { key: "blando", label: "Habilidad blanda", chip: "bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300" },
    { key: "idioma", label: "Idioma", chip: "bg-rose-50 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300" },
    { key: "certificacion", label: "Certificación", chip: "bg-amber-50 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300" },
    { key: "dominio", label: "Sector / dominio", chip: "bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300" },
    { key: "otro", label: "Otro", chip: "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300" },
];
const TYPE = Object.fromEntries(TYPES.map((t) => [t.key, t]));

const LANG: Record<string, string> = { es: "español", en: "inglés", de: "alemán", pt: "portugués", fr: "francés", it: "italiano", otro: "otros" };
const EDU: Record<string, string> = { tecnico: "Técnico", universitario: "Universitario", posgrado: "Posgrado", "no indica": "No indica" };
const AREA: Record<string, string> = {
    sistemas: "Sistemas / informática",
    computacion: "Computación / software",
    ingenieria: "Otras ingenierías",
    afines: "Afines",
    no_indica: "No indica el área",
};
const LEVEL: Record<string, string> = { sin_nivel: "sin nivel", basico: "básico", intermedio: "intermedio", avanzado: "avanzado", nativo: "nativo" };

type Tab = "tecnicos" | "blandas" | "idiomas" | "perfil" | "funciones" | "sin_match" | "matriz" | "niveles";
const TECH_TYPES = ["tecnologia", "conocimiento", "certificacion"];

export default function RequirementFindingsPage() {
    const { filters, meta, data, roles, careers, permissions } = usePage<Props & { permissions: string[] }>().props;
    const currentSemester = useCurrentSemester();
    const [tab, setTab] = useState<Tab>("tecnicos");
    const [type, setType] = useState<string>("");
    const [roleSearch, setRoleSearch] = useState("");
    const [panel, setPanel] = useState<PanelTarget | null>(null);
    const [catalogOpen, setCatalogOpen] = useState(false);
    const isAdmin = (permissions ?? []).includes("administrar");
    // Filtros actuales (para el panel de detalle y el Excel)
    const params = useMemo(() => {
        const p: Record<string, string | number> = { year: meta.year, period: meta.period };
        if (filters.scope !== "todos") p.scope = filters.scope;
        if (filters.career) p.career = filters.career;
        if (filters.role) p.role = filters.role;
        return p;
    }, [meta.year, meta.period, filters.scope, filters.career, filters.role]);
    const exportUrl = `${URL}/export?${new URLSearchParams(Object.entries(params).map(([k, v]) => [k, String(v)])).toString()}`;
    const open = (cls: "requisito" | "funcion") => (r: Requirement) => setPanel({ class: cls, item_id: r.item_id, type: cls === "funcion" ? null : r.type, key: r.key });
    const openItem = (t: PanelTarget) => setPanel({ class: t.class, item_id: t.item_id, type: t.class === "funcion" ? null : t.type, key: t.key });

    type Query = { year: number; period: Period; scope: Scope; career: number | null; role: string | null };
    const go = (over: Partial<Query>) => {
        const q: Query = { year: meta.year, period: meta.period, scope: filters.scope, career: filters.career, role: filters.role, ...over };
        router.get(
            URL,
            {
                year: q.year,
                period: q.period,
                ...(q.scope !== "todos" ? { scope: q.scope } : {}),
                ...(q.career ? { career: q.career } : {}),
                ...(q.role ? { role: q.role } : {}),
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    // Roles de la carrera elegida (principal o secundaria), agrupados por familia, con búsqueda
    const roleGroups = useMemo(() => {
        const s = roleSearch.trim().toLowerCase();
        const list = roles.filter(
            (r) => (!filters.career || r.career_id === filters.career || r.career2_id === filters.career) && (!s || r.name.toLowerCase().includes(s)),
        );
        const groups = new Map<string, RoleOption[]>();
        for (const r of list) groups.set(r.family, [...(groups.get(r.family) ?? []), r]);
        return [...groups.entries()];
    }, [roles, filters.career, roleSearch]);

    const role = roles.find((r) => r.slug === filters.role) ?? null;
    const career = careers.find((c) => c.id === filters.career) ?? null;
    const subject = role ? role.name : career ? `Roles de ${career.name}` : "Todos los roles TI";
    const dim = data.sample === "insuficiente";
    const technical = data.technical.filter((r) => !type || r.type === type);
    const prevLabel = `${PERIOD_LABEL[data.previous.period]} ${data.previous.year}`;
    const variationProps = {
        prev: prevLabel,
        enabled: data.variation && !dim,
        reason: data.variation_reason ?? `Variación frente a ${prevLabel}: solo con ${meta.thresholds.variation} o más ofertas con texto en ambos semestres`,
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Requisitos y funciones" />

            <div className="flex flex-col gap-6 p-4 sm:p-6">
                {/* ================= HEADER ================= */}
                <header className="relative overflow-hidden rounded-3xl border border-sky-200 bg-gradient-to-r from-sky-50 to-cyan-100 p-6 sm:p-8 dark:border-sky-900 dark:from-[#0A2540] dark:to-[#0d3354]">
                    <div className="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                        <div className="max-w-3xl space-y-3">
                            <p className="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-300">
                                Roles y competencias
                                <span className="rounded-md bg-orange-400 px-2 py-0.5 text-[10px] font-bold text-white">NUEVO</span>
                            </p>
                            <h1 className="text-3xl font-extrabold tracking-tight text-sky-700 sm:text-4xl dark:text-sky-300">Requisitos y funciones</h1>
                            <p className="text-[15px] leading-relaxed text-slate-700 dark:text-slate-300">
                                Qué piden las ofertas TI para cada rol (como obligatorio o deseable) y qué hará la persona en el puesto. Se calcula sobre las
                                ofertas con el texto completo del aviso, extraído con IA.
                            </p>
                            {meta.updated_at && <p className="text-xs text-slate-500 dark:text-slate-400">Última actualización: {meta.updated_at}</p>}
                            <div className="flex flex-wrap gap-2 pt-1">
                                <a
                                    href={exportUrl}
                                    className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-white px-4 py-2 text-sm font-semibold text-sky-700 shadow-sm hover:bg-sky-50 dark:bg-slate-800 dark:text-sky-300"
                                >
                                    <Download className="h-4 w-4" /> Descargar Excel
                                </a>
                                {isAdmin && (
                                    <button
                                        onClick={() => setCatalogOpen(true)}
                                        className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-sky-300 bg-white/70 px-4 py-2 text-sm font-semibold text-sky-700 hover:bg-white dark:border-sky-800 dark:bg-slate-900/60 dark:text-sky-300"
                                    >
                                        <BookOpen className="h-4 w-4" /> Catálogo (I+D)
                                    </button>
                                )}
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-4 rounded-2xl border bg-white/80 p-4 shadow-sm backdrop-blur dark:bg-slate-900/60">
                            <label className="flex items-center gap-2">
                                <span className="text-sm font-semibold text-sky-700 dark:text-sky-300">Año</span>
                                <select
                                    value={meta.year}
                                    onChange={(e) => go({ year: Number(e.target.value) })}
                                    className="rounded-xl border bg-white px-3 py-2 text-sm font-semibold text-[#0A2540] dark:bg-slate-800 dark:text-slate-100"
                                >
                                    {yearOptions(currentSemester, 2025, meta.year).map((y) => (
                                        <option key={y} value={y}>
                                            {y}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <div className="flex items-center gap-2">
                                <span className="text-sm font-semibold text-sky-700 dark:text-sky-300">Semestre</span>
                                <div className="flex overflow-hidden rounded-xl border bg-white shadow-sm dark:bg-slate-800">
                                    {PERIOD_OPTIONS.map((s) => (
                                        <button
                                            key={s.value}
                                            onClick={() => go({ period: s.value })}
                                            className={`whitespace-nowrap px-4 py-2 text-sm font-semibold transition-all ${
                                                meta.period === s.value ? "bg-sky-500 text-white" : "text-sky-700 hover:bg-sky-50 dark:text-sky-300 dark:hover:bg-slate-700"
                                            }`}
                                        >
                                            {s.label}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        </div>
                    </div>
                </header>

                {/* ================= FILTROS ================= */}
                <div className="grid min-w-0 gap-3 md:grid-cols-2 md:items-end lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto]">
                    <label className="flex min-w-0 flex-col gap-1">
                        <span className="text-sm font-medium text-slate-700 dark:text-slate-300">Carrera ISIL</span>
                        <select
                            value={filters.career ?? ""}
                            onChange={(e) => go({ career: e.target.value ? Number(e.target.value) : null, role: null })}
                            className="w-full min-w-0 rounded-xl border bg-white px-4 py-2.5 text-[15px] dark:bg-slate-900 dark:text-slate-100"
                        >
                            <option value="">Todas las carreras ISIL</option>
                            {careers.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <div className="flex min-w-0 flex-col gap-1">
                        <span className="text-sm font-medium text-slate-700 dark:text-slate-300">Rol</span>
                        <div className="flex min-w-0 gap-2">
                            <input
                                value={roleSearch}
                                onChange={(e) => setRoleSearch(e.target.value)}
                                placeholder="Buscar rol…"
                                className="w-28 shrink-0 rounded-xl border sm:w-36 bg-white px-3 py-2.5 text-sm dark:bg-slate-900 dark:text-slate-100"
                            />
                            <select
                                value={filters.role ?? ""}
                                onChange={(e) => go({ role: e.target.value || null })}
                                className="w-full min-w-0 flex-1 rounded-xl border bg-white px-4 py-2.5 text-[15px] dark:bg-slate-900 dark:text-slate-100"
                            >
                                <option value="">{career ? "Todos los roles de la carrera" : "Todos los roles"}</option>
                                {roleGroups.map(([family, list]) => (
                                    <optgroup key={family} label={family}>
                                        {list.map((r) => (
                                            <option key={r.slug} value={r.slug}>
                                                {r.name} ({nf.format(r.n)})
                                            </option>
                                        ))}
                                    </optgroup>
                                ))}
                            </select>
                        </div>
                    </div>
                    <div className="flex min-w-0 flex-col gap-1 md:col-span-2 lg:col-span-1">
                        <span className="text-sm font-medium text-slate-700 dark:text-slate-300">Ámbito</span>
                        <div className="flex overflow-x-auto rounded-xl border bg-white shadow-sm dark:bg-slate-900">
                            {SCOPES.map((s) => (
                                <button
                                    key={s.key}
                                    onClick={() => go({ scope: s.key })}
                                    className={`flex-auto whitespace-nowrap px-2 py-2.5 text-[13px] font-semibold sm:px-3 sm:text-sm ${
                                        filters.scope === s.key ? "bg-sky-500 text-white" : "text-sky-700 hover:bg-sky-50 dark:text-sky-300 dark:hover:bg-slate-800"
                                    }`}
                                >
                                    {s.label}
                                </button>
                            ))}
                        </div>
                    </div>
                </div>

                {/* ================= BARRA DE MUESTRA ================= */}
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-2xl border bg-white p-4 text-sm text-slate-700 shadow-sm dark:bg-slate-900 dark:text-slate-300">
                    <span className="font-semibold text-[#0A2540] dark:text-slate-100">{subject}</span>
                    <span>·</span>
                    <span>
                        Calculado sobre <b>{nf.format(data.n)} ofertas con texto completo</b> de {nf.format(data.vacancies)} vacantes del semestre (
                        {data.coverage_pct} %)
                    </span>
                    {data.scopes && (
                        <span className="text-slate-500">
                            · Perú {nf.format(data.scopes.pe)} · LatAm {nf.format(data.scopes.latam)} · otros {nf.format(data.scopes.resto)}
                        </span>
                    )}
                    {data.sources.length > 0 && (
                        <span className="text-slate-500">· portales: {data.sources.slice(0, 3).map((l) => `${l.key} ${Math.round(l.pct)} %`).join(", ")}</span>
                    )}
                    {data.langs.length > 0 && (
                        <span className="text-slate-500">
                            · idiomas del aviso: {data.langs.slice(0, 4).map((l) => `${LANG[l.key] ?? l.key} ${Math.round(l.pct)} %`).join(", ")}
                        </span>
                    )}
                    <HelpIcon text="Texto completo: el aviso tiene al menos 1 000 caracteres de descripción. Los extractos cortos de Adzuna o Jooble no se usan porque cortan los requisitos. Se toma una oferta por vacante y hasta 200 por rol y semestre (Perú y LatAm, todas). Los porcentajes son sobre las ofertas con texto completo." />
                </div>

                {/* ================= AVISOS ================= */}
                {data.sample === "insuficiente" && (
                    <Notice tone="amber" title={`Muestra insuficiente: menos de ${meta.thresholds.min} ofertas con texto completo`}>
                        Los porcentajes se muestran atenuados y sin variación: con tan pocas ofertas no son representativos.
                    </Notice>
                )}
                {data.sample === "pequena" && (
                    <Notice tone="slate" title={`Muestra pequeña: ${data.n} ofertas (de ${meta.thresholds.min} a ${meta.thresholds.small - 1})`}>
                        Los porcentajes son orientativos: el margen de error puede ser de ±10 puntos o más.
                    </Notice>
                )}
                {meta.catalog === 0 ? (
                    <Notice tone="slate" title="Nombres provisionales: catálogo en preparación">
                        Cada requisito o función se muestra con la frase más frecuente; frases parecidas pueden aparecer por separado.
                    </Notice>
                ) : (
                    meta.catalog_reviewed < meta.catalog && (
                        <Notice tone="slate" title="Catálogo agrupado por IA, en revisión por I+D">
                            Las variantes de un mismo requisito («Go» y «Golang», «APIs REST» y «REST APIs») se cuentan juntas y las funciones se agrupan por
                            familia de roles. Los nombres pueden cambiar mientras I+D revisa el catálogo: {nf.format(meta.catalog_reviewed)} de{" "}
                            {nf.format(meta.catalog)} elementos aprobados.
                        </Notice>
                    )
                )}
                {data.sample !== "insuficiente" && data.variation_reason && data.previous.n > 0 && (
                    <Notice tone="slate" title={`Sin variación frente a ${prevLabel}`}>
                        {data.variation_reason}
                    </Notice>
                )}

                {/* ================= PESTAÑAS ================= */}
                <div className="flex flex-wrap gap-2 border-b pb-2">
                    {(
                        [
                            ["tecnicos", "Requisitos técnicos"],
                            ["blandas", "Habilidades blandas"],
                            ["idiomas", "Idiomas"],
                            ["perfil", "Experiencia y formación"],
                            ["funciones", "Funciones"],
                            ["sin_match", "Sin match ISIL"],
                            ["matriz", "Matriz de oportunidad"],
                            ["niveles", "Perfil por nivel"],
                        ] as [Tab, string][]
                    ).map(([k, label]) => (
                        <button
                            key={k}
                            onClick={() => setTab(k)}
                            className={`rounded-xl px-4 py-2 text-sm font-semibold ${
                                tab === k ? "bg-[#0A2540] text-white dark:bg-sky-600" : "text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                            }`}
                        >
                            {label}
                        </button>
                    ))}
                </div>

                {data.n === 0 ? (
                    <p className="rounded-2xl border border-dashed p-8 text-center text-slate-500">
                        No hay ofertas con texto completo extraídas para este filtro y semestre.
                    </p>
                ) : tab === "tecnicos" ? (
                    <section className="space-y-4">
                        <div className="flex flex-wrap items-center gap-2">
                            <Chip active={!type} onClick={() => setType("")}>
                                Todos
                            </Chip>
                            {TYPES.filter((t) => TECH_TYPES.includes(t.key)).map((t) => (
                                <Chip key={t.key} active={type === t.key} onClick={() => setType(t.key)}>
                                    {t.label}
                                </Chip>
                            ))}
                            <Legend />
                        </div>
                        <RankList rows={technical.slice(0, 40)} dim={dim} chips onOpen={open("requisito")} variation={variationProps} empty="Sin requisitos de este tipo." />
                    </section>
                ) : tab === "blandas" ? (
                    <section className="space-y-4">
                        <div className="flex flex-wrap items-center gap-2">
                            <p className="text-sm text-slate-500">Habilidades de comportamiento que piden las ofertas (comunicación, trabajo en equipo…).</p>
                            <Legend />
                        </div>
                        <RankList rows={data.soft} dim={dim} onOpen={open("requisito")} variation={variationProps} empty="Las ofertas de este filtro no piden habilidades blandas." />
                    </section>
                ) : tab === "idiomas" ? (
                    <section className="grid gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                        <div className="space-y-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <p className="text-sm text-slate-500">Idiomas que piden las ofertas, además del idioma en que está escrito el aviso.</p>
                                <Legend />
                            </div>
                            <RankList rows={data.language_req} dim={dim} onOpen={open("requisito")} variation={variationProps} empty="Las ofertas de este filtro no piden idiomas." />
                        </div>
                        <Block
                            title="Idioma y nivel"
                            items={data.languages}
                            label={(k) => {
                                const [l, lv] = k.split(" · ");
                                return `${l} · ${LEVEL[lv] ?? lv}`;
                            }}
                        />
                    </section>
                ) : tab === "perfil" ? (
                    <section className={`grid gap-4 md:grid-cols-2 xl:grid-cols-4 ${dim ? "opacity-60" : ""}`}>
                        <Block title="Años de experiencia mínimos" items={data.experience} label={(k) => (k === "no indica" ? "No indica" : `${k} años`)} />
                        <Block title="Nivel de formación" items={data.education} label={(k) => EDU[k] ?? k} />
                        <Block title="Área de formación" items={data.education_area} label={(k) => AREA[k] ?? k} note="% de todas las ofertas con texto; el resto no pide formación" />
                        <Block title="Sector o dominio y otros" items={data.domain} label={(k) => k} note="Experiencia en un sector (banca, salud…) u otros requisitos" />
                    </section>
                ) : tab === "sin_match" ? (
                    <NoMatchTab data={data.coverage} careerId={filters.career} dim={dim} onOpen={openItem} />
                ) : tab === "matriz" ? (
                    <MatrixTab data={data.coverage} careerId={filters.career} dim={dim} onOpen={openItem} />
                ) : tab === "niveles" ? (
                    <LevelsTab data={data.levels} onOpen={openItem} />
                ) : (
                    <section className="space-y-2">
                        <p className="text-sm text-slate-500">
                            Lo que la persona hará en el puesto, según las ofertas. {meta.catalog > 0 ? "Funciones agrupadas por familia de roles." : "Frases normalizadas por la IA, en español."}
                        </p>
                        <RankList rows={data.functions} dim={dim} onOpen={open("funcion")} variation={variationProps} single empty="Sin funciones para este filtro." />
                    </section>
                )}

                <RequirementSheet
                    target={panel}
                    params={params}
                    typeLabel={(t) => (t ? (TYPE[t]?.label ?? t) : "Requisito")}
                    sampleN={data.n}
                    onClose={() => setPanel(null)}
                />
                {isAdmin && <CatalogDialog open={catalogOpen} onClose={() => setCatalogOpen(false)} items={meta.catalog} />}
            </div>
        </AppLayout>
    );
}

function Notice({ tone, title, children }: { tone: "amber" | "slate"; title: string; children: React.ReactNode }) {
    const cls =
        tone === "amber"
            ? "border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200"
            : "border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300";
    const Icon = tone === "amber" ? AlertTriangle : Info;
    return (
        <div role="status" className={`flex gap-3 rounded-2xl border p-4 ${cls}`}>
            <Icon className="mt-0.5 h-5 w-5 shrink-0" />
            <div className="space-y-1 text-sm">
                <p className="font-semibold">{title}</p>
                <p>{children}</p>
            </div>
        </div>
    );
}

function Chip({ active, onClick, children }: { active: boolean; onClick: () => void; children: React.ReactNode }) {
    return (
        <button
            onClick={onClick}
            className={`rounded-full border px-3 py-1 text-[13px] font-medium ${
                active ? "border-sky-500 bg-sky-500 text-white" : "bg-white text-slate-700 hover:bg-slate-50 dark:bg-slate-900 dark:text-slate-300"
            }`}
        >
            {children}
        </button>
    );
}

// Barra en dos tonos: obligatorio (oscuro) y deseable (claro), sobre el 100 % de las ofertas con texto
function Bar({ req, des, className = "" }: { req: number; des: number; className?: string }) {
    return (
        <div className={`flex h-2.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800 ${className}`}>
            <div className="bg-sky-600" style={{ width: `${Math.min(100, req)}%` }} />
            <div className="bg-sky-200 dark:bg-sky-800" style={{ width: `${Math.min(100 - Math.min(100, req), des)}%` }} />
        </div>
    );
}

function Variation({ value, prev, enabled, reason }: { value: number | null; prev: string; enabled: boolean; reason: string }) {
    if (!enabled || value === null) {
        return (
            <span className="cursor-help text-right text-xs text-slate-400" title={reason} aria-label={reason}>
                —
            </span>
        );
    }
    const up = value > 0.05;
    const down = value < -0.05;
    const Icon = up ? ArrowUpRight : down ? ArrowDownRight : Minus;
    return (
        <span
            className={`flex items-center justify-end gap-0.5 text-xs font-semibold ${up ? "text-emerald-600" : down ? "text-rose-600" : "text-slate-400"}`}
            title={`Puntos porcentuales frente a ${prev}`}
        >
            <Icon className="h-3.5 w-3.5" />
            {value > 0 ? "+" : ""}
            {value} pp
        </span>
    );
}

function Legend() {
    return (
        <span className="ml-auto flex items-center gap-3 text-xs text-slate-500">
            <span className="flex items-center gap-1">
                <span className="inline-block h-2.5 w-4 rounded bg-sky-600" /> obligatorio
            </span>
            <span className="flex items-center gap-1">
                <span className="inline-block h-2.5 w-4 rounded bg-sky-200" /> deseable
            </span>
        </span>
    );
}

// Ranking: clic en una fila abre el panel de detalle. single = una sola barra (funciones: sin obligatorio/deseable)
function RankList({
    rows,
    dim,
    chips = false,
    single = false,
    onOpen,
    variation,
    empty,
}: {
    rows: Requirement[];
    dim: boolean;
    chips?: boolean;
    single?: boolean;
    onOpen: (r: Requirement) => void;
    variation: { prev: string; enabled: boolean; reason: string };
    empty: string;
}) {
    return (
        <ol className={`divide-y rounded-2xl border bg-white shadow-sm dark:bg-slate-900 ${dim ? "opacity-60" : ""}`}>
            {rows.map((r, i) => (
                <li key={r.type + r.key}>
                    <button
                        onClick={() => onOpen(r)}
                        className={`grid w-full grid-cols-[2rem_minmax(0,1fr)_3.5rem] items-center gap-x-3 gap-y-1 p-3 text-left hover:bg-sky-50/60 dark:hover:bg-slate-800/60 ${
                            single
                                ? "sm:grid-cols-[2rem_minmax(0,3fr)_minmax(0,2fr)_4rem_4.5rem_1rem]"
                                : "sm:grid-cols-[2rem_minmax(0,18rem)_minmax(0,1fr)_7rem_4.5rem_1rem]"
                        }`}
                        title="Ver detalle y ofertas de ejemplo"
                    >
                        <span className="text-sm font-semibold text-slate-400">{dim ? "·" : i + 1}</span>
                        <span className="min-w-0">
                            <span className={`block font-medium text-[#0A2540] dark:text-slate-100 ${single ? "text-[15px] leading-snug" : "truncate"}`} title={r.key}>
                                {r.key}
                            </span>
                            {chips && (
                                <span className={`mt-0.5 inline-block rounded-full px-2 py-0.5 text-[11px] ${TYPE[r.type]?.chip ?? TYPE.otro.chip}`}>
                                    {TYPE[r.type]?.label ?? r.type}
                                </span>
                            )}
                        </span>
                        <span className="text-right sm:hidden">
                            <b className="text-sm text-[#0A2540] dark:text-slate-100">{r.pct} %</b>
                        </span>
                        <Bar req={single ? r.pct : r.pct_req} des={single ? 0 : r.pct_des} className="col-span-3 sm:col-span-1" />
                        <span className="hidden text-sm sm:block sm:text-right" title={`Lo piden ${r.req + r.des} ofertas: ${r.req} como obligatorio, ${r.des} como deseable`}>
                            <b className="text-[#0A2540] dark:text-slate-100">{r.pct} %</b>
                            {!single && (
                                <span className="block text-[11px] text-slate-500">
                                    oblig. {r.pct_req} % · des. {r.pct_des} %
                                </span>
                            )}
                        </span>
                        <span className={variation.enabled && !dim ? "col-span-3 sm:col-span-1" : "hidden sm:block"}>
                            <Variation value={dim ? null : r.variation} {...variation} />
                        </span>
                        <ChevronRight className="hidden h-4 w-4 text-slate-300 sm:block" />
                    </button>
                </li>
            ))}
            {rows.length === 0 && <li className="p-6 text-center text-sm text-slate-500">{empty}</li>}
        </ol>
    );
}

function Block({ title, items, label, note }: { title: string; items: Item[]; label: (k: string) => string; note?: string }) {
    return (
        <div className="rounded-2xl border bg-white p-4 shadow-sm dark:bg-slate-900">
            <h3 className="font-semibold text-[#0A2540] dark:text-slate-100">{title}</h3>
            {note && <p className="text-xs text-slate-500">{note}</p>}
            <ul className="mt-3 space-y-2">
                {items.map((it) => (
                    <li key={it.key} className="space-y-1">
                        <div className="flex justify-between gap-2 text-sm">
                            <span className="truncate text-slate-700 dark:text-slate-300">{label(it.key)}</span>
                            <b className="text-[#0A2540] dark:text-slate-100">{it.pct} %</b>
                        </div>
                        <Bar req={it.pct_req} des={it.pct_des} />
                    </li>
                ))}
                {items.length === 0 && <li className="text-sm text-slate-500">Sin datos</li>}
            </ul>
        </div>
    );
}
