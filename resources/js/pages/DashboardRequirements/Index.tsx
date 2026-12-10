// Requisitos y funciones (docs/produccion/nuevos_indicadores/05_requisitos_funciones_propuesta.md §4).
// Lo que piden las ofertas TI con texto completo: requisitos (obligatorio / deseable), experiencia, formación, idiomas y
// funciones, por semestre, carrera ISIL, rol y ámbito. Datos: precálculo requirement_indicator_period (RequirementFacts,
// indicators:refresh-all). Filtros en la URL.
import AppLayout from "@/layouts/app-layout";
import { Head, router, usePage } from "@inertiajs/react";
import { type BreadcrumbItem } from "@/types";
import { useMemo, useState } from "react";
import { AlertTriangle, ArrowDownRight, ArrowUpRight, Info, Minus } from "lucide-react";
import HelpIcon from "@/components/ui/HelpIcon";
import { PERIOD_LABEL, PERIOD_OPTIONS, type Period, useCurrentSemester, yearOptions } from "@/lib/semester";

type Scope = "todos" | "pe" | "latam" | "resto";
type Item = { key: string; req: number; des: number; pct: number; pct_req: number; pct_des: number };
type Requirement = Item & { type: string; variation: number | null };
type RoleOption = { id: number; slug: string; name: string; family: string; career_id: number | null; career2_id: number | null; n: number };

type Props = {
    filters: { year: number; period: Period; scope: Scope; career: number | null; role: string | null };
    meta: {
        year: number;
        period: Period;
        periodo_label: string;
        updated_at: string | null;
        catalog_approved: boolean;
        thresholds: { min: number; small: number; variation: number };
    };
    data: {
        n: number;
        vacancies: number;
        coverage_pct: number;
        scopes: Record<"pe" | "latam" | "resto", number> | null;
        langs: Item[];
        sample: "insuficiente" | "pequena" | "ok";
        variation: boolean;
        previous: { year: number; period: Period; n: number };
        requirements: Requirement[];
        functions: Item[];
        experience: Item[];
        education: Item[];
        education_area: Item[];
        languages: Item[];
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

type Tab = "requisitos" | "perfil" | "funciones";

export default function RequirementFindingsPage() {
    const { filters, meta, data, roles, careers } = usePage<Props>().props;
    const currentSemester = useCurrentSemester();
    const [tab, setTab] = useState<Tab>("requisitos");
    const [type, setType] = useState<string>("");
    const [roleSearch, setRoleSearch] = useState("");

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
    const requirements = data.requirements.filter((r) => !type || r.type === type);
    const prevLabel = `${PERIOD_LABEL[data.previous.period]} ${data.previous.year}`;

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
                <div className="grid gap-3 md:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto] md:items-end">
                    <label className="flex flex-col gap-1">
                        <span className="text-sm font-medium text-slate-700 dark:text-slate-300">Carrera ISIL</span>
                        <select
                            value={filters.career ?? ""}
                            onChange={(e) => go({ career: e.target.value ? Number(e.target.value) : null, role: null })}
                            className="rounded-xl border bg-white px-4 py-2.5 text-[15px] dark:bg-slate-900 dark:text-slate-100"
                        >
                            <option value="">Todas las carreras ISIL</option>
                            {careers.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <div className="flex flex-col gap-1">
                        <span className="text-sm font-medium text-slate-700 dark:text-slate-300">Rol</span>
                        <div className="flex gap-2">
                            <input
                                value={roleSearch}
                                onChange={(e) => setRoleSearch(e.target.value)}
                                placeholder="Buscar rol…"
                                className="w-36 rounded-xl border bg-white px-3 py-2.5 text-sm dark:bg-slate-900 dark:text-slate-100"
                            />
                            <select
                                value={filters.role ?? ""}
                                onChange={(e) => go({ role: e.target.value || null })}
                                className="min-w-0 flex-1 rounded-xl border bg-white px-4 py-2.5 text-[15px] dark:bg-slate-900 dark:text-slate-100"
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
                    <div className="flex flex-col gap-1">
                        <span className="text-sm font-medium text-slate-700 dark:text-slate-300">Ámbito</span>
                        <div className="flex overflow-hidden rounded-xl border bg-white shadow-sm dark:bg-slate-900">
                            {SCOPES.map((s) => (
                                <button
                                    key={s.key}
                                    onClick={() => go({ scope: s.key })}
                                    className={`whitespace-nowrap px-3 py-2.5 text-sm font-semibold ${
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
                {!meta.catalog_approved && (
                    <Notice tone="slate" title="Nombres provisionales: catálogo en revisión por I+D">
                        Cada requisito o función se muestra con la frase más frecuente. Hasta que I+D agrupe y apruebe el catálogo, frases parecidas pueden
                        aparecer por separado (por ejemplo, «Go» y «Golang»).
                    </Notice>
                )}

                {/* ================= PESTAÑAS ================= */}
                <div className="flex flex-wrap gap-2 border-b pb-2">
                    {(
                        [
                            ["requisitos", "Requisitos"],
                            ["perfil", "Experiencia y formación"],
                            ["funciones", "Funciones"],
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
                    {["Sin match ISIL", "Matriz de oportunidad", "Perfil por nivel"].map((label) => (
                        <span key={label} title="Próximamente: depende del vínculo con las competencias" className="cursor-not-allowed rounded-xl px-4 py-2 text-sm text-slate-400">
                            {label} <span className="text-[10px] uppercase">próximamente</span>
                        </span>
                    ))}
                </div>

                {data.n === 0 ? (
                    <p className="rounded-2xl border border-dashed p-8 text-center text-slate-500">
                        No hay ofertas con texto completo extraídas para este filtro y semestre.
                    </p>
                ) : tab === "requisitos" ? (
                    <section className="space-y-4">
                        <div className="flex flex-wrap items-center gap-2">
                            <Chip active={!type} onClick={() => setType("")}>
                                Todos
                            </Chip>
                            {TYPES.map((t) => (
                                <Chip key={t.key} active={type === t.key} onClick={() => setType(t.key)}>
                                    {t.label}
                                </Chip>
                            ))}
                            <span className="ml-auto flex items-center gap-3 text-xs text-slate-500">
                                <span className="flex items-center gap-1">
                                    <span className="inline-block h-2.5 w-4 rounded bg-sky-600" /> obligatorio
                                </span>
                                <span className="flex items-center gap-1">
                                    <span className="inline-block h-2.5 w-4 rounded bg-sky-200" /> deseable
                                </span>
                            </span>
                        </div>
                        <ol className={`divide-y rounded-2xl border bg-white shadow-sm dark:bg-slate-900 ${dim ? "opacity-60" : ""}`}>
                            {requirements.slice(0, 40).map((r, i) => (
                                <li key={r.type + r.key} className="grid grid-cols-[2rem_minmax(0,1fr)] gap-x-3 gap-y-1 p-3 sm:grid-cols-[2rem_minmax(0,16rem)_minmax(0,1fr)_7rem_4.5rem] sm:items-center">
                                    <span className="text-sm font-semibold text-slate-400">{dim ? "·" : i + 1}</span>
                                    <span className="min-w-0">
                                        <span className="block truncate font-medium text-[#0A2540] dark:text-slate-100" title={r.key}>
                                            {r.key}
                                        </span>
                                        <span className={`mt-0.5 inline-block rounded-full px-2 py-0.5 text-[11px] ${TYPE[r.type]?.chip ?? TYPE.otro.chip}`}>
                                            {TYPE[r.type]?.label ?? r.type}
                                        </span>
                                    </span>
                                    <Bar req={r.pct_req} des={r.pct_des} className="col-span-2 sm:col-span-1" />
                                    <span
                                        className="col-span-2 text-sm sm:col-span-1 sm:text-right"
                                        title={`Lo piden ${r.req + r.des} de ${data.n} ofertas con texto completo: ${r.req} como obligatorio, ${r.des} como deseable`}
                                    >
                                        <b className="text-[#0A2540] dark:text-slate-100">{r.pct} %</b>
                                        <span className="block text-[11px] text-slate-500">
                                            oblig. {r.pct_req} % · des. {r.pct_des} %
                                        </span>
                                    </span>
                                    <Variation value={dim ? null : r.variation} prev={prevLabel} enabled={data.variation} min={meta.thresholds.variation} />
                                </li>
                            ))}
                            {requirements.length === 0 && <li className="p-6 text-center text-sm text-slate-500">Sin requisitos de este tipo.</li>}
                        </ol>
                    </section>
                ) : tab === "perfil" ? (
                    <section className={`grid gap-4 md:grid-cols-2 xl:grid-cols-4 ${dim ? "opacity-60" : ""}`}>
                        <Block title="Años de experiencia mínimos" items={data.experience} label={(k) => (k === "no indica" ? "No indica" : `${k} años`)} />
                        <Block title="Nivel de formación" items={data.education} label={(k) => EDU[k] ?? k} />
                        <Block title="Área de formación" items={data.education_area} label={(k) => AREA[k] ?? k} note="% de todas las ofertas con texto; el resto no pide formación" />
                        <Block
                            title="Idiomas y nivel"
                            items={data.languages}
                            label={(k) => {
                                const [l, lv] = k.split(" · ");
                                return `${l} · ${LEVEL[lv] ?? lv}`;
                            }}
                        />
                    </section>
                ) : (
                    <section className="space-y-2">
                        <p className="text-sm text-slate-500">Lo que la persona hará en el puesto, según las ofertas (frases normalizadas por la IA, en español).</p>
                        <ol className={`divide-y rounded-2xl border bg-white shadow-sm dark:bg-slate-900 ${dim ? "opacity-60" : ""}`}>
                            {data.functions.map((f, i) => (
                                <li key={f.key} className="grid grid-cols-[2rem_minmax(0,1fr)_4rem] items-center gap-3 p-3 sm:grid-cols-[2rem_minmax(0,24rem)_minmax(0,1fr)_4rem]">
                                    <span className="text-sm font-semibold text-slate-400">{dim ? "·" : i + 1}</span>
                                    <span className="truncate text-[#0A2540] dark:text-slate-100" title={f.key}>
                                        {f.key}
                                    </span>
                                    <Bar req={f.pct} des={0} className="hidden sm:block" />
                                    <b className="text-right text-sm text-[#0A2540] dark:text-slate-100" title={`${f.req + f.des} de ${data.n} ofertas`}>
                                        {f.pct} %
                                    </b>
                                </li>
                            ))}
                        </ol>
                    </section>
                )}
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

function Variation({ value, prev, enabled, min }: { value: number | null; prev: string; enabled: boolean; min: number }) {
    if (!enabled || value === null) {
        return (
            <span className="hidden text-right text-xs text-slate-400 sm:block" title={`Variación frente a ${prev}: solo con ${min} o más ofertas con texto en ambos semestres`}>
                —
            </span>
        );
    }
    const up = value > 0.05;
    const down = value < -0.05;
    const Icon = up ? ArrowUpRight : down ? ArrowDownRight : Minus;
    return (
        <span
            className={`hidden items-center justify-end gap-0.5 text-xs font-semibold sm:flex ${up ? "text-emerald-600" : down ? "text-rose-600" : "text-slate-400"}`}
            title={`Puntos porcentuales frente a ${prev}`}
        >
            <Icon className="h-3.5 w-3.5" />
            {value > 0 ? "+" : ""}
            {value} pp
        </span>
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
