// Hallazgos por rol (PLAN_RANKINGS.md, Bloque 12; mockup docs/produccion/nuevos_indicadores/mockups/01_hallazgos_por_rol.png).
// Roles que pide el mercado, agrupados por carrera ISIL; los que no encajan en ninguna son "Oportunidad emergente".
// Datos: precálculo "roles" (RoleFacts, indicators:refresh-all). Año, semestre y carrera quedan en la URL.
// Clic en una tarjeta: panel con el detalle del rol (?role=slug; ?role=sin-rol para los títulos sin rol), que se pide
// con recargas parciales (only: roleDetail, filters). Catálogo completo: ?catalogo=1.
import AppLayout from "@/layouts/app-layout";
import { Head, router, usePage } from "@inertiajs/react";
import { type BreadcrumbItem } from "@/types";
import { useEffect, useMemo, useState } from "react";
import { AlertTriangle, ArrowDownRight, ArrowUpRight, ChevronRight, ListTree, Minus } from "lucide-react";
import { CatalogDialog, type CatalogRole, RoleDetailSheet, type RoleDetailData, type RolePreview } from "./RoleDetailPanel";
import RoleAiDetail, { type AiDetail } from "./RoleAiDetail";
import HelpIcon from "@/components/ui/HelpIcon";
import HelpTooltip from "@/components/ui/HelpTooltip";
import { PERIOD_LABEL, PERIOD_OPTIONS, type Period, useCurrentSemester, yearOptions } from "@/lib/semester";

// Tipos de habilidad (market_entities.entity_type), en el orden en que se muestran, con su color de chip
type SkillType = "language" | "technology" | "methodology" | "certification";
const SKILL_TYPES: { key: SkillType; label: string; chip: string }[] = [
    { key: "language", label: "Lenguajes", chip: "bg-violet-50 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300" },
    { key: "technology", label: "Tecnologías", chip: "bg-sky-50 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300" },
    { key: "methodology", label: "Metodologías", chip: "bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300" },
    { key: "certification", label: "Certificaciones", chip: "bg-amber-50 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300" },
];
type Skill = { name: string; n: number; pct: number };

type Role = {
    id: number;
    slug: string;
    name: string;
    family: string;
    kind: "carrera" | "emergente" | "transversal";
    career_id: number | null;
    career: string | null;
    career2_id: number | null;
    career2: string | null;
    description: string | null;
    offers: number;
    share: number;
    level: string | null;
    level_pct: number | null;
    level_known_pct: number;
    level_postings: number;
    skills: Partial<Record<SkillType, Skill[]>>;
    variation: number | null;
};

type Props = {
    filters: {
        year: number;
        period: Period;
        career: string | null;
        skill: SkillType | null;
        role: string | null;
        rq: string;
        rp: number;
        catalogo: boolean;
    };
    meta: { year: number; period: Period; periodo_label: string; updated_at: string | null };
    data: {
        roles: Role[];
        ti_offers: number;
        assigned_offers: number;
        coverage_pct: number;
        preliminary: boolean;
        skill_min_offers: number;
        previous: { year: number; period: Period; ready: boolean } | null;
    };
    status: {
        scope: "validacion" | "todo";
        catalog_approved: boolean;
        catalog: { activos: number; aprobados: number; propuestos: number };
        titles_validation: number;
        titles_ia: number;
    } | null;
    careers: { id: number; name: string }[];
    roleDetail: RoleDetailData | null;
    catalog: CatalogRole[];
    /** Detalle redactado con IA, por id de rol. */
    aiDetails: Record<string, AiDetail>;
    permissions?: string[];
};

const URL_ROLES = "/dashboard/indicators/roles";
const NO_ROLE = "sin-rol";

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: "/dashboard" },
    { title: "Hallazgos por rol", href: "/dashboard/indicators/roles" },
];

const nf = new Intl.NumberFormat("es-PE");

type Section = { key: string; title: string; subtitle: string; roles: Role[] };

export default function RoleFindingsPage() {
    const { filters, meta, data, status, careers, roleDetail, catalog, aiDetails, permissions } = usePage<Props>().props;
    const isAdmin = (permissions ?? []).includes("administrar");
    const currentSemester = useCurrentSemester();
    const career = filters.career ?? "";
    const skill: SkillType | "" = filters.skill ?? "";

    type Query = { year: number; period: Period; career: string; skill: string; role: string; rq: string; rp: number; catalogo: boolean };
    // Parámetros de la URL: los filtros actuales con los cambios de "over"
    const query = (over: Partial<Query>) => {
        const n: Query = {
            year: meta.year,
            period: meta.period,
            career,
            skill,
            role: filters.role ?? "",
            rq: filters.rq ?? "",
            rp: filters.rp ?? 1,
            catalogo: filters.catalogo,
            ...over,
        };
        return {
            year: n.year,
            period: n.period,
            ...(n.career ? { career: n.career } : {}),
            ...(n.skill ? { skill: n.skill } : {}),
            ...(n.role ? { role: n.role } : {}),
            ...(n.role && n.rq ? { rq: n.rq } : {}),
            ...(n.role && n.rp > 1 ? { rp: n.rp } : {}),
            ...(n.catalogo ? { catalogo: 1 } : {}),
        };
    };

    // Año, semestre, carrera o tipo de habilidad: recarga la página (si el panel está abierto, sigue con el nuevo semestre)
    const go = (params: Partial<{ year: number; period: Period; career: string; skill: string }>) => {
        router.get(URL_ROLES, query({ ...params, rp: 1 }), { preserveState: true, preserveScroll: true, replace: true });
    };

    // ===== Panel del rol y catálogo: recargas parciales. Abrir agrega una entrada al historial ("atrás" lo cierra). =====
    const [sheetOpen, setSheetOpen] = useState(!!filters.role);
    const [pendingRole, setPendingRole] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);
    const [catalogOpen, setCatalogOpen] = useState(filters.catalogo);
    useEffect(() => setSheetOpen(!!filters.role), [filters.role]);
    useEffect(() => setCatalogOpen(filters.catalogo), [filters.catalogo]);
    const partial = {
        preserveState: true,
        preserveScroll: true,
        only: ["roleDetail", "filters"],
        onStart: () => setLoading(true),
        onFinish: () => {
            setLoading(false);
            setPendingRole(null);
        },
    };

    const openRole = (slug: string) => {
        setPendingRole(slug);
        setSheetOpen(true);
        setCatalogOpen(false);
        router.get(URL_ROLES, query({ role: slug, rq: "", rp: 1, catalogo: false }), partial);
    };
    const closeRole = () => {
        setSheetOpen(false);
        router.get(URL_ROLES, query({ role: "", rq: "", rp: 1 }), { ...partial, replace: true });
    };
    const queryRole = (rq: string, rp: number) => router.get(URL_ROLES, query({ rq, rp }), { ...partial, replace: true });
    const openCatalog = () => {
        setCatalogOpen(true);
        router.get(URL_ROLES, query({ catalogo: true }), { preserveState: true, preserveScroll: true, only: ["filters"] });
    };
    const closeCatalog = () => {
        setCatalogOpen(false);
        router.get(URL_ROLES, query({ catalogo: false }), { preserveState: true, preserveScroll: true, only: ["filters"], replace: true });
    };

    const activeRole = pendingRole ?? filters.role;
    const detail = roleDetail && roleDetail.role.slug === activeRole ? roleDetail : null;
    const unassigned = Math.max(0, data.ti_offers - data.assigned_offers);
    const offersById = useMemo(() => new Map(data.roles.map((r) => [r.id, r.offers])), [data.roles]);
    const preview: RolePreview | null = useMemo(() => {
        if (!activeRole) return null;
        if (activeRole === NO_ROLE) return { name: "Sin rol asignado", kind: "sin_rol", offers: unassigned };
        const r = data.roles.find((x) => x.slug === activeRole);
        if (r) return { name: r.name, family: r.family, kind: r.kind, career: r.career, career2: r.career2, offers: r.offers, level: r.level };
        const c = catalog.find((x) => x.slug === activeRole);
        return c ? { name: c.name, family: c.family, kind: c.kind, career: c.career, career2: c.career2, offers: 0 } : null;
    }, [activeRole, data.roles, catalog, unassigned]);
    const exportUrl = activeRole ? `${URL_ROLES}/export?year=${meta.year}&period=${meta.period}&role=${encodeURIComponent(activeRole)}${detail?.q ? `&rq=${encodeURIComponent(detail.q)}` : ""}` : null;

    const roles = data.roles;
    const withCareer = roles.filter((r) => r.kind === "carrera");
    const emerging = roles.filter((r) => r.kind === "emergente");
    const transversal = roles.filter((r) => r.kind === "transversal");

    const sections = useMemo<Section[]>(() => {
        const byCareer = new Map<number, Role[]>();
        for (const r of withCareer) {
            if (r.career_id === null) continue;
            byCareer.set(r.career_id, [...(byCareer.get(r.career_id) ?? []), r]);
        }
        const careerSections: Section[] = [...byCareer.entries()]
            .map(([id, list]) => ({
                key: String(id),
                title: list[0].career ?? "Carrera",
                subtitle: "Carrera ISIL",
                roles: list,
            }))
            .sort((a, b) => sum(b.roles) - sum(a.roles));
        const emergingSection: Section = {
            key: "emergente",
            title: "Oportunidad emergente",
            subtitle: "Ninguna carrera ISIL cubre estos roles: ahí puede nacer una nueva carrera",
            roles: emerging,
        };
        const transversalSection: Section = {
            key: "transversal",
            title: "Transversales",
            subtitle: "Los ejerce cualquier perfil TI (practicante sin especialidad, instructor…)",
            roles: transversal,
        };

        if (career === "emergente") return [emergingSection];
        if (career === "transversal") return [transversalSection];
        if (career) {
            const id = Number(career);
            const main = careerSections.filter((s) => s.key === career);
            const secondary = roles.filter((r) => r.career2_id === id && r.career_id !== id);
            const name = careers.find((c) => c.id === id)?.name ?? "esta carrera";
            return [
                ...(main.length ? main : [{ key: career, title: name, subtitle: "Carrera ISIL", roles: [] }]),
                ...(secondary.length
                    ? [{ key: `${career}-2`, title: `También piden ${name}`, subtitle: "Roles donde es la carrera secundaria (o afín, si el rol es emergente)", roles: secondary }]
                    : []),
            ];
        }
        return [...careerSections, ...(emerging.length ? [emergingSection] : []), ...(transversal.length ? [transversalSection] : [])];
    }, [roles, career, careers]);

    const shown = sections.reduce((n, s) => n + s.roles.length, 0);
    const preliminary = status?.scope !== "todo";
    const prevLabel = data.previous ? `${PERIOD_LABEL[data.previous.period]} ${data.previous.year}` : "";

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Hallazgos por rol" />

            <div className="flex flex-col gap-6 p-4 sm:p-6">
                {/* ================= HEADER ================= */}
                <header className="relative overflow-hidden rounded-3xl border border-sky-200 bg-gradient-to-r from-sky-50 to-cyan-100 p-6 sm:p-8 dark:border-sky-900 dark:from-[#0A2540] dark:to-[#0d3354]">
                    <div className="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                        <div className="max-w-3xl space-y-3">
                            <p className="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-300">
                                Roles y competencias
                                <span className="rounded-md bg-orange-400 px-2 py-0.5 text-[10px] font-bold text-white">NUEVO</span>
                            </p>
                            <h1 className="text-3xl font-extrabold tracking-tight text-sky-700 sm:text-4xl dark:text-sky-300">Hallazgos por rol</h1>
                            <p className="text-[15px] leading-relaxed text-slate-700 dark:text-slate-300">
                                Roles que pide el mercado, agrupados por carrera ISIL. Los que no encajan en ninguna carrera aparecen como
                                “Oportunidad emergente”: ahí nace una posible nueva carrera.
                            </p>
                            {meta.updated_at && <p className="text-xs text-slate-500 dark:text-slate-400">Última actualización: {meta.updated_at}</p>}
                        </div>

                        {/* ===== AÑO Y SEMESTRE ===== */}
                        <div className="flex flex-wrap items-center gap-4 rounded-2xl border bg-white/80 p-4 shadow-sm backdrop-blur dark:bg-slate-900/60">
                            <label className="flex items-center gap-2">
                                <span className="text-sm font-semibold text-sky-700 dark:text-sky-300">Año</span>
                                <select
                                    value={meta.year}
                                    onChange={(e) => go({ year: Number(e.target.value) })}
                                    className="rounded-xl border bg-white px-3 py-2 text-sm font-semibold text-[#0A2540] dark:bg-slate-800 dark:text-slate-100"
                                >
                                    {yearOptions(currentSemester, 2024, meta.year).map((y) => (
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

                {/* ================= AVISO ================= */}
                {preliminary && status && (
                    <div role="status" className="flex gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200">
                        <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0" />
                        <div className="space-y-1 text-sm">
                            <p className="font-semibold">
                                {status.catalog_approved
                                    ? "Datos preliminares: muestra de validación, falta asignar el rol a todo el histórico"
                                    : "Datos preliminares: muestra de validación, el catálogo de roles está en revisión"}
                            </p>
                            <p>
                                Se usan los {nf.format(status.titles_validation)} títulos que la IA clasificó al validar el catálogo (los 500 con más ofertas y 500 al
                                azar). Cubren el {data.coverage_pct.toLocaleString("es-PE")} % de las ofertas TI de {meta.periodo_label}: las cifras y las variaciones
                                cambiarán cuando se asigne el rol a todo el histórico.
                                {!status.catalog_approved && ` Catálogo: ${status.catalog.aprobados} de ${status.catalog.activos} roles aprobados.`}
                            </p>
                        </div>
                    </div>
                )}
                {!preliminary && status && !status.catalog_approved && (
                    <div role="status" className="flex gap-3 rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-200">
                        <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0" />
                        <div className="space-y-1 text-sm">
                            <p className="font-semibold">Catálogo de roles en revisión</p>
                            <p>
                                El rol ya está asignado a todo el histórico ({nf.format(status.titles_ia)} títulos), pero el catálogo aún no está aprobado
                                ({status.catalog.aprobados} de {status.catalog.activos} roles). Si se cambia o se descarta un rol, solo se reasignan sus títulos.
                            </p>
                        </div>
                    </div>
                )}

                {/* ================= KPIs ================= */}
                <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <Kpi
                        title="Roles analizados"
                        value={roles.length}
                        text="Roles con al menos una oferta en el semestre"
                        help="Roles del catálogo con al menos una oferta TI del semestre con ese rol asignado. Suma los de carrera ISIL, los de oportunidad emergente y los transversales."
                    />
                    <Kpi
                        title="Con carrera ISIL"
                        value={withCareer.length}
                        text="Roles vinculados a una carrera del portafolio"
                        help="Roles cuya carrera principal es una carrera ISIL del portafolio. No incluye los emergentes ni los transversales."
                    />
                    <Kpi
                        title="Oportunidad emergente"
                        help="Roles que ninguna carrera ISIL cubre (videojuegos, blockchain, hardware…): pueden indicar una nueva carrera. Clic para verlos."
                        value={emerging.length}
                        text="Sin carrera ISIL · clic para ver"
                        onClick={() => go({ career: career === "emergente" ? "" : "emergente" })}
                        active={career === "emergente"}
                    />
                </div>

                <p className="text-sm text-slate-600 dark:text-slate-400">
                    {data.ti_offers > 0 ? (
                        <>
                            De las {nf.format(data.ti_offers)} ofertas TI de {meta.periodo_label}, {nf.format(data.assigned_offers)} ({data.coverage_pct.toLocaleString("es-PE")} %)
                            tienen un rol asignado{preliminary ? " en la muestra" : ""}. Sin ofertas dudosas.
                            {transversal.length === 1 && " 1 rol es transversal (cualquier perfil TI)."}
                            {transversal.length > 1 && ` ${transversal.length} roles son transversales (cualquier perfil TI).`}
                        </>
                    ) : (
                        <>Todavía no hay ofertas TI con rol asignado en {meta.periodo_label}.</>
                    )}
                </p>

                {status && (
                    <div className="flex flex-wrap items-center gap-3">
                        {data.ti_offers > 0 && (
                            <button
                                type="button"
                                onClick={() => openRole(NO_ROLE)}
                                className="inline-flex items-center gap-2 rounded-2xl border bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:border-sky-400 dark:bg-slate-900 dark:text-slate-200"
                            >
                                Sin rol asignado ({nf.format(unassigned)} ofertas)
                                <ChevronRight className="h-4 w-4 text-slate-400" />
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={openCatalog}
                            className="inline-flex items-center gap-2 rounded-2xl border bg-white px-4 py-2 text-sm font-medium text-sky-700 shadow-sm transition hover:border-sky-400 dark:bg-slate-900 dark:text-sky-300"
                        >
                            <ListTree className="h-4 w-4" />
                            Ver catálogo completo ({catalog.length} roles)
                        </button>
                        <HelpIcon text="“Sin rol asignado”: títulos de ofertas TI del semestre a los que la IA no asignó ningún rol del catálogo, ordenados por cantidad; sirven para detectar roles que faltan. Clic en cualquier tarjeta para ver los títulos agrupados en ese rol." />
                    </div>
                )}

                {/* ================= FILTRO ================= */}
                <div className="flex flex-wrap items-center gap-3">
                    <label htmlFor="career" className="text-sm font-medium text-slate-700 dark:text-slate-300">
                        Carrera
                    </label>
                    <select
                        id="career"
                        value={career}
                        onChange={(e) => go({ career: e.target.value })}
                        className="w-full max-w-md rounded-xl border bg-white px-4 py-2.5 text-[15px] dark:bg-slate-900 dark:text-slate-100"
                    >
                        <option value="">Todas</option>
                        {careers.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                        <option value="emergente">Oportunidad emergente</option>
                        <option value="transversal">Transversales</option>
                    </select>
                    <label htmlFor="skill" className="text-sm font-medium text-slate-700 dark:text-slate-300">
                        Habilidades
                    </label>
                    <select
                        id="skill"
                        value={skill}
                        onChange={(e) => go({ skill: e.target.value })}
                        className="rounded-xl border bg-white px-4 py-2.5 text-[15px] dark:bg-slate-900 dark:text-slate-100"
                    >
                        <option value="">Todas</option>
                        {SKILL_TYPES.map((t) => (
                            <option key={t.key} value={t.key}>
                                {t.label}
                            </option>
                        ))}
                    </select>
                    <span className="text-sm text-slate-500">{shown} roles</span>
                </div>

                {/* ================= LEYENDA ================= */}
                <div className="flex flex-wrap items-center gap-x-3 gap-y-2 text-xs text-slate-600 dark:text-slate-400">
                    <span className="font-semibold uppercase tracking-wide">Habilidades por tipo:</span>
                    {SKILL_TYPES.filter((t) => !skill || t.key === skill).map((t) => (
                        <span key={t.key} className={`rounded-full px-2.5 py-0.5 text-[12px] font-medium ${t.chip}`}>
                            {t.label}
                        </span>
                    ))}
                    <span>· Pasa el cursor sobre una habilidad para ver en qué % de las ofertas del rol aparece (mínimo {data.skill_min_offers} ofertas).</span>
                </div>

                {/* ================= SECCIONES ================= */}
                {sections.map((s) => (
                    <section key={s.key} className="rounded-3xl border bg-white p-5 shadow-sm sm:p-6 dark:bg-slate-900">
                        <h2 className="text-xl font-bold text-[#0A2540] dark:text-slate-100">{s.title}</h2>
                        <p className="mb-4 text-sm text-slate-500">{s.subtitle}</p>
                        {s.roles.length === 0 ? (
                            <p className="text-sm text-slate-500">Sin roles con ofertas en este semestre.</p>
                        ) : (
                            <div className="grid grid-cols-1 gap-4 items-start md:grid-cols-2 xl:grid-cols-3">
                                {s.roles.map((r) => (
                                    <RoleCard
                                        key={r.id}
                                        role={r}
                                        sectionKey={s.key}
                                        prevLabel={prevLabel}
                                        skill={skill}
                                        variationHidden={data.preliminary}
                                        aiDetail={aiDetails?.[r.id]}
                                        isAdmin={isAdmin}
                                        onOpen={() => openRole(r.slug)}
                                    />
                                ))}
                            </div>
                        )}
                    </section>
                ))}

                <p className="text-xs text-slate-500">
                    <span className="font-semibold">
                        {status?.catalog_approved ? "Catálogo de roles revisado por el área usuaria." : "Catálogo de roles en revisión por I+D."}
                    </span>{" "}
                    Cómo se calcula: la IA asigna a cada título de oferta TI un rol del catálogo y un nivel; si el título es muy general (“Senior Engineer”), usa
                    la descripción de la oferta y, si no la tiene, queda sin rol. El nivel es el más pedido
                    entre los avisos distintos (título y empresa) cuyo título lo indica: un aviso republicado muchas veces cuenta una sola vez. Las habilidades
                    son los lenguajes, tecnologías, metodologías y certificaciones que más ofertas del rol mencionan (mínimo {data.skill_min_offers} ofertas);
                    las metodologías, solo si el texto de la oferta las nombra. La variación compara la participación del rol (sus ofertas entre las ofertas
                    con rol) con {prevLabel || "el semestre anterior"}, para roles con 20 ofertas o más en ambos semestres, y se muestra cuando todas las
                    ofertas tienen rol asignado.
                </p>
            </div>

            <RoleDetailSheet
                open={sheetOpen}
                loading={loading}
                detail={detail}
                preview={preview}
                periodLabel={meta.periodo_label}
                exportUrl={exportUrl}
                skillTypes={SKILL_TYPES}
                onClose={closeRole}
                onQuery={queryRole}
            />
            <CatalogDialog
                open={catalogOpen}
                roles={catalog}
                offersById={offersById}
                periodLabel={meta.periodo_label}
                onClose={closeCatalog}
                onPick={openRole}
            />
        </AppLayout>
    );
}

function sum(list: Role[]) {
    return list.reduce((n, r) => n + r.offers, 0);
}

function Kpi({ title, value, text, help, onClick, active }: { title: string; value: number; text: string; help: string; onClick?: () => void; active?: boolean }) {
    const Tag = onClick ? "button" : "div";
    return (
        <Tag
            onClick={onClick}
            className={`rounded-3xl border bg-white p-5 text-left shadow-sm dark:bg-slate-900 ${onClick ? "cursor-pointer transition hover:border-sky-400" : ""} ${
                active ? "border-sky-500 ring-2 ring-sky-200 dark:ring-sky-800" : ""
            }`}
        >
            <p className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-400">
                {title}
                <HelpIcon text={help} />
            </p>
            <p className="mt-1 text-3xl font-extrabold text-[#0A2540] dark:text-slate-100">{value}</p>
            <p className="mt-1 text-sm text-slate-500">{text}</p>
        </Tag>
    );
}

function RoleCard({
    role,
    sectionKey,
    prevLabel,
    skill,
    variationHidden,
    aiDetail,
    isAdmin,
    onOpen,
}: {
    role: Role;
    sectionKey: string;
    prevLabel: string;
    skill: SkillType | "";
    variationHidden: boolean;
    aiDetail?: AiDetail;
    isAdmin: boolean;
    onOpen: () => void;
}) {
    const levelHelp = role.level
        ? `Nivel de experiencia que más se repite en las ofertas del rol: ${role.level} en el ${role.level_pct} % de los ${nf.format(role.level_postings)} avisos distintos cuyo título indica el nivel (${role.level_known_pct} % de los avisos).`
        : role.level_postings > 0
          ? `Nivel de experiencia que más se repite en las ofertas del rol. Solo ${role.level_postings} avisos distintos indican el nivel en el título: muy pocos para afirmarlo (mínimo 5).`
          : "Nivel de experiencia que más se repite en las ofertas del rol. Los títulos de estas ofertas no indican el nivel.";
    // Carrera que no es la de la sección: la secundaria (o la principal, si la sección es la secundaria)
    const other: { label: string; career: string; help: string } | null =
        role.kind === "emergente"
            ? role.career2
                ? { label: "Afín", career: role.career2, help: "Carrera ISIL más cercana, aunque no cubre el rol" }
                : null
            : sectionKey.endsWith("-2")
              ? role.career
                  ? { label: "Principal", career: role.career, help: "Carrera ISIL principal del rol" }
                  : null
              : role.career2
                ? { label: "También", career: role.career2, help: "Carrera secundaria relacionada" }
                : null;
    const types = SKILL_TYPES.filter((t) => (!skill || t.key === skill) && (role.skills[t.key]?.length ?? 0) > 0);
    const limit = skill ? 5 : 3;

    return (
        <article
            role="button"
            tabIndex={0}
            aria-label={`Ver el detalle de ${role.name}`}
            onClick={onOpen}
            onKeyDown={(e) => {
                if (e.target === e.currentTarget && (e.key === "Enter" || e.key === " ")) {
                    e.preventDefault();
                    onOpen();
                }
            }}
            className="cursor-pointer rounded-2xl border p-4 transition hover:border-sky-300 hover:shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-300 dark:border-slate-700"
        >
            <div className="flex items-start justify-between gap-3">
                <h3 className="text-[17px] font-semibold leading-snug text-[#0A2540] dark:text-slate-100" title={role.description ?? undefined}>
                    {role.name}
                </h3>
                <Variation value={role.variation} prevLabel={prevLabel} hidden={variationHidden} />
            </div>
            <p className="mt-1 flex flex-wrap items-center gap-1.5 text-sm text-slate-500">
                {nf.format(role.offers)} ofertas · Nivel más pedido: <span className="font-medium text-slate-700 dark:text-slate-300">{role.level ?? "sin dato"}</span>
                <HelpIcon text={levelHelp} />
            </p>
            {other && (
                <p className="mt-0.5 flex items-center gap-1.5 text-xs text-slate-400">
                    {other.label}: {other.career}
                    <HelpIcon text={other.help} />
                </p>
            )}
            {types.length > 0 ? (
                <div className="mt-3 space-y-2">
                    {types.map((t) => (
                        <div key={t.key} className="flex flex-wrap items-center gap-1.5">
                            <span className="w-24 shrink-0 text-[11px] font-semibold uppercase tracking-wide text-slate-400">{t.label}</span>
                            {(role.skills[t.key] ?? []).slice(0, limit).map((s) => (
                                <HelpTooltip
                                    key={s.name}
                                    text={`Aparece en ${s.pct.toLocaleString("es-PE", { maximumFractionDigits: 1 })} % de las ofertas de este rol (${nf.format(s.n)} ofertas)`}
                                >
                                    <span tabIndex={0} className={`cursor-default rounded-full px-2.5 py-1 text-[13px] ${t.chip}`}>
                                        {s.name}
                                    </span>
                                </HelpTooltip>
                            ))}
                        </div>
                    ))}
                </div>
            ) : (
                <p className="mt-3 flex items-center gap-1.5 text-xs text-slate-400">
                    {skill
                        ? `Sin ${SKILL_TYPES.find((t) => t.key === skill)?.label.toLowerCase()} con suficientes menciones`
                        : "Sin habilidades con suficientes menciones"}
                    <HelpIcon text="Ninguna habilidad aparece en 5 ofertas o más de este rol. Muchas ofertas de los portales no guardan la descripción, así que solo cuenta lo que se detecta en el título, los requisitos o las habilidades." />
                </p>
            )}
            <RoleAiDetail slug={role.slug} kind={role.kind} detail={aiDetail} isAdmin={isAdmin} />
        </article>
    );
}

function Variation({ value, prevLabel, hidden }: { value: number | null; prevLabel: string; hidden: boolean }) {
    if (hidden) {
        return (
            <HelpTooltip text="La variación se mostrará cuando todas las ofertas tengan rol asignado">
                <span tabIndex={0} className="shrink-0 cursor-help text-sm font-semibold text-slate-400">
                    —
                </span>
            </HelpTooltip>
        );
    }
    if (value === null) {
        return (
            <HelpTooltip text={`Sin variación: menos de 20 ofertas en este semestre o en ${prevLabel || "el anterior"}, o semestre anterior sin calcular`}>
                <span tabIndex={0} className="flex shrink-0 cursor-help items-center text-xs text-slate-400">
                    <Minus className="h-3.5 w-3.5" />
                </span>
            </HelpTooltip>
        );
    }
    const up = value >= 0;
    const Icon = up ? ArrowUpRight : ArrowDownRight;
    return (
        <HelpTooltip text={`Variación de la participación del rol (sus ofertas entre las ofertas con rol) frente a ${prevLabel}`}>
            <span tabIndex={0} className={`flex shrink-0 cursor-help items-center gap-0.5 text-sm font-semibold ${up ? "text-emerald-600" : "text-rose-600"}`}>
                <Icon className="h-4 w-4" />
                {Math.abs(value).toLocaleString("es-PE", { maximumFractionDigits: 0 })}%
            </span>
        </HelpTooltip>
    );
}
