// Hallazgos por rol (PLAN_RANKINGS.md, Bloque 12; mockup docs/produccion/nuevos_indicadores/mockups/01_hallazgos_por_rol.png).
// Roles que pide el mercado, agrupados por carrera ISIL; los que no encajan en ninguna son "Oportunidad emergente".
// Datos: precálculo "roles" (RoleFacts, indicators:refresh-all). Año, semestre y carrera quedan en la URL.
import AppLayout from "@/layouts/app-layout";
import { Head, router, usePage } from "@inertiajs/react";
import { type BreadcrumbItem } from "@/types";
import { useMemo } from "react";
import { AlertTriangle, ArrowDownRight, ArrowUpRight, Minus } from "lucide-react";
import { PERIOD_LABEL, PERIOD_OPTIONS, type Period, useCurrentSemester, yearOptions } from "@/lib/semester";

type Role = {
    id: number;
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
    skills: string[];
    variation: number | null;
};

type Props = {
    filters: { year: number; period: Period; career: string | null };
    meta: { year: number; period: Period; periodo_label: string; updated_at: string | null };
    data: {
        roles: Role[];
        ti_offers: number;
        assigned_offers: number;
        coverage_pct: number;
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
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: "/dashboard" },
    { title: "Hallazgos por rol", href: "/dashboard/indicators/roles" },
];

const nf = new Intl.NumberFormat("es-PE");

type Section = { key: string; title: string; subtitle: string; roles: Role[] };

export default function RoleFindingsPage() {
    const { filters, meta, data, status, careers } = usePage<Props>().props;
    const currentSemester = useCurrentSemester();
    const career = filters.career ?? "";

    const go = (params: Partial<{ year: number; period: Period; career: string }>) => {
        const next = { year: meta.year, period: meta.period, career, ...params };
        router.get(
            "/dashboard/indicators/roles",
            { year: next.year, period: next.period, ...(next.career ? { career: next.career } : {}) },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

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

                {/* ================= KPIs ================= */}
                <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <Kpi title="Roles analizados" value={roles.length} text="Roles con al menos una oferta en el semestre" />
                    <Kpi title="Con carrera ISIL" value={withCareer.length} text="Roles vinculados a una carrera del portafolio" />
                    <Kpi
                        title="Oportunidad emergente"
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
                    <span className="text-sm text-slate-500">{shown} roles</span>
                </div>

                {/* ================= SECCIONES ================= */}
                {sections.map((s) => (
                    <section key={s.key} className="rounded-3xl border bg-white p-5 shadow-sm sm:p-6 dark:bg-slate-900">
                        <h2 className="text-xl font-bold text-[#0A2540] dark:text-slate-100">{s.title}</h2>
                        <p className="mb-4 text-sm text-slate-500">{s.subtitle}</p>
                        {s.roles.length === 0 ? (
                            <p className="text-sm text-slate-500">Sin roles con ofertas en este semestre.</p>
                        ) : (
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                                {s.roles.map((r) => (
                                    <RoleCard key={r.id} role={r} sectionKey={s.key} prevLabel={prevLabel} />
                                ))}
                            </div>
                        )}
                    </section>
                ))}

                <p className="text-xs text-slate-500">
                    Cómo se calcula: cada título de oferta TI recibe un rol del catálogo y un nivel (IA, revisado por el área usuaria). El nivel es el más pedido
                    entre las ofertas cuyo título lo indica. Las habilidades son las tecnologías, lenguajes y metodologías más pedidas en las ofertas del rol. La
                    variación compara la participación del rol (sus ofertas entre las ofertas con rol) con {prevLabel || "el semestre anterior"}; solo para roles
                    con 20 ofertas o más en ambos semestres.
                </p>
            </div>
        </AppLayout>
    );
}

function sum(list: Role[]) {
    return list.reduce((n, r) => n + r.offers, 0);
}

function Kpi({ title, value, text, onClick, active }: { title: string; value: number; text: string; onClick?: () => void; active?: boolean }) {
    const Tag = onClick ? "button" : "div";
    return (
        <Tag
            onClick={onClick}
            className={`rounded-3xl border bg-white p-5 text-left shadow-sm dark:bg-slate-900 ${onClick ? "cursor-pointer transition hover:border-sky-400" : ""} ${
                active ? "border-sky-500 ring-2 ring-sky-200 dark:ring-sky-800" : ""
            }`}
        >
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-400">{title}</p>
            <p className="mt-1 text-3xl font-extrabold text-[#0A2540] dark:text-slate-100">{value}</p>
            <p className="mt-1 text-sm text-slate-500">{text}</p>
        </Tag>
    );
}

function RoleCard({ role, sectionKey, prevLabel }: { role: Role; sectionKey: string; prevLabel: string }) {
    const levelText = role.level ?? "Nivel sin dato";
    const levelTitle = role.level
        ? `Nivel más pedido (${role.level_pct} %) entre las ofertas cuyo título lo indica (${role.level_known_pct} % de las ofertas)`
        : "Los títulos de estas ofertas no indican el nivel";
    // Carrera que no es la de la sección: la secundaria (o la principal, si la sección es la secundaria)
    const other =
        role.kind === "emergente"
            ? role.career2 && `Afín: ${role.career2}`
            : sectionKey.endsWith("-2")
              ? role.career && `Principal: ${role.career}`
              : role.career2 && `También: ${role.career2}`;

    return (
        <article className="rounded-2xl border p-4 transition hover:border-sky-300 dark:border-slate-700" title={role.description ?? undefined}>
            <div className="flex items-start justify-between gap-3">
                <h3 className="text-[17px] font-semibold leading-snug text-[#0A2540] dark:text-slate-100">{role.name}</h3>
                <Variation value={role.variation} prevLabel={prevLabel} />
            </div>
            <p className="mt-1 text-sm text-slate-500">
                {nf.format(role.offers)} ofertas · <span title={levelTitle}>{levelText}</span>
            </p>
            {other && <p className="mt-0.5 text-xs text-slate-400">{other}</p>}
            {role.skills.length > 0 && (
                <div className="mt-3 flex flex-wrap gap-2">
                    {role.skills.map((s) => (
                        <span key={s} className="rounded-full bg-sky-50 px-2.5 py-1 text-[13px] text-sky-700 dark:bg-sky-900/40 dark:text-sky-300">
                            {s}
                        </span>
                    ))}
                </div>
            )}
        </article>
    );
}

function Variation({ value, prevLabel }: { value: number | null; prevLabel: string }) {
    if (value === null) {
        return (
            <span className="flex items-center text-xs text-slate-400" title="Sin variación: pocas ofertas o semestre anterior sin calcular">
                <Minus className="h-3.5 w-3.5" />
            </span>
        );
    }
    const up = value >= 0;
    const Icon = up ? ArrowUpRight : ArrowDownRight;
    return (
        <span
            className={`flex shrink-0 items-center gap-0.5 text-sm font-semibold ${up ? "text-emerald-600" : "text-rose-600"}`}
            title={`Variación de la participación del rol frente a ${prevLabel}`}
        >
            <Icon className="h-4 w-4" />
            {Math.abs(value).toLocaleString("es-PE", { maximumFractionDigits: 0 })}%
        </span>
    );
}
