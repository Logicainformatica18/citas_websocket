// Hallazgos por rol: panel lateral con el detalle de la estandarización de un rol (títulos agrupados, portales, países y
// habilidades completas) y diálogo con el catálogo completo. Los datos llegan como prop "roleDetail" (RoleDetail en el
// backend), paginados: la página los pide con recargas parciales de Inertia.
import { useEffect, useMemo, useRef, useState } from "react";
import { Download, Search } from "lucide-react";
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import HelpIcon from "@/components/ui/HelpIcon";

export type SkillType = "language" | "technology" | "methodology" | "certification";
export type Skill = { name: string; n: number; pct: number };
export type SkillTypeInfo = { key: SkillType; label: string; chip: string };
type Count = { name: string; n: number; other?: boolean };

export type RoleDetailData = {
    role: {
        id: number;
        slug: string;
        name: string;
        family: string | null;
        kind: "carrera" | "emergente" | "transversal" | "sin_rol";
        status: string | null;
        description: string | null;
        career: string | null;
        career2: string | null;
    };
    ready: boolean;
    q: string;
    offers?: number;
    level?: { level: string | null; level_pct: number | null; level_known_pct: number; level_postings: number } | null;
    titles?: { title: string; n: number; portals: Count[]; countries: Count[] }[];
    titles_total?: number;
    page?: number;
    pages?: number;
    per_page?: number;
    portals?: Count[];
    countries?: Count[];
    skills?: Partial<Record<SkillType, Skill[]>>;
    skill_min_offers?: number;
};

export type CatalogRole = {
    id: number;
    slug: string;
    name: string;
    family: string | null;
    kind: "carrera" | "emergente" | "transversal";
    status: string;
    career: string | null;
    career2: string | null;
};

/** Vista previa mientras llega el detalle (lo que la página ya sabe del rol). */
export type RolePreview = { name: string; family?: string | null; kind?: string; career?: string | null; career2?: string | null; offers?: number; level?: string | null };

const nf = new Intl.NumberFormat("es-PE");
const pct = (v: number) => v.toLocaleString("es-PE", { maximumFractionDigits: 1 });

export const STATUS_LABEL: Record<string, { label: string; cls: string }> = {
    aprobado: { label: "Aprobado", cls: "bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300" },
    propuesto: { label: "En revisión", cls: "bg-amber-50 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300" },
    rechazado: { label: "Descartado", cls: "bg-rose-50 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300" },
};

/** Carrera(s) del rol o su tipo, en palabras. */
export function careerText(kind: string | undefined, career: string | null | undefined, career2: string | null | undefined): string {
    if (kind === "sin_rol") return "Títulos TI sin rol del catálogo";
    if (kind === "transversal") return "Transversal (cualquier perfil TI)";
    if (kind === "emergente") return career2 ? `Oportunidad emergente · afín a ${career2}` : "Oportunidad emergente";
    return [career, career2].filter(Boolean).join(" · también ") || "Sin carrera";
}

export function RoleDetailSheet({
    open,
    loading,
    detail,
    preview,
    periodLabel,
    exportUrl,
    skillTypes,
    onClose,
    onQuery,
}: {
    open: boolean;
    loading: boolean;
    detail: RoleDetailData | null;
    preview: RolePreview | null;
    periodLabel: string;
    exportUrl: string | null;
    skillTypes: SkillTypeInfo[];
    onClose: () => void;
    onQuery: (q: string, page: number) => void;
}) {
    const [search, setSearch] = useState(detail?.q ?? "");
    const slug = detail?.role.slug;
    // Al cambiar de rol, el buscador toma el filtro de la URL
    useEffect(() => setSearch(detail?.q ?? ""), [slug]); // eslint-disable-line react-hooks/exhaustive-deps

    // Búsqueda en el servidor con espera de 350 ms
    const first = useRef(true);
    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        if (!detail || search.trim() === (detail.q ?? "")) return;
        const t = setTimeout(() => onQuery(search.trim(), 1), 350);
        return () => clearTimeout(t);
    }, [search]); // eslint-disable-line react-hooks/exhaustive-deps

    const head = detail?.role ?? null;
    const name = head?.name ?? preview?.name ?? "";
    const kind = head?.kind ?? preview?.kind;
    const offers = detail?.offers ?? preview?.offers;
    const level = detail?.level?.level ?? preview?.level ?? null;
    const isNoRole = kind === "sin_rol";
    const maxTitle = detail?.titles?.[0]?.n ?? 1;

    return (
        <Sheet open={open} onOpenChange={(o) => !o && onClose()}>
            <SheetContent side="right" className="w-full gap-0 overflow-y-auto p-0 sm:max-w-2xl">
                <SheetHeader className="border-b bg-gradient-to-r from-sky-50 to-cyan-50 p-6 pr-12 dark:from-[#0A2540] dark:to-[#0d3354]">
                    <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        {isNoRole ? "Estandarización" : head?.family ?? preview?.family ?? "Rol"} · {periodLabel}
                    </p>
                    <SheetTitle className="text-2xl font-extrabold text-sky-700 dark:text-sky-300">{name}</SheetTitle>
                    <SheetDescription className="text-sm text-slate-600 dark:text-slate-300">
                        {careerText(kind, head?.career ?? preview?.career, head?.career2 ?? preview?.career2)}
                        {head?.status && STATUS_LABEL[head.status] && (
                            <span className={`ml-2 rounded-full px-2 py-0.5 text-[11px] font-semibold ${STATUS_LABEL[head.status].cls}`}>{STATUS_LABEL[head.status].label}</span>
                        )}
                    </SheetDescription>
                    <div className="mt-3 flex flex-wrap items-end gap-x-6 gap-y-3">
                        <Stat label="Ofertas del semestre" value={offers !== undefined ? nf.format(offers) : "…"} />
                        {!isNoRole && (
                            <Stat
                                label="Nivel más pedido"
                                value={level ?? "sin dato"}
                                help={
                                    detail?.level?.level
                                        ? `${detail.level.level} en el ${detail.level.level_pct} % de los ${nf.format(detail.level.level_postings)} avisos distintos cuyo título indica el nivel.`
                                        : "Pocos avisos indican el nivel en el título (mínimo 5)."
                                }
                            />
                        )}
                        <Stat label="Títulos distintos" value={detail?.titles_total !== undefined && !detail.q ? nf.format(detail.titles_total) : detail?.q ? "—" : "…"} />
                        {exportUrl && detail?.ready && (
                            <a
                                href={exportUrl}
                                download
                                title={(detail.q ? `Títulos con “${detail.q}”` : "Todos los títulos") + (isNoRole ? "" : " y habilidades del rol")}
                                className="ml-auto inline-flex items-center gap-2 rounded-xl border border-sky-200 bg-white px-3 py-2 text-sm font-semibold text-sky-700 shadow-sm hover:bg-sky-50 dark:border-sky-800 dark:bg-slate-900 dark:text-sky-300"
                            >
                                <Download className="h-4 w-4" />
                                Descargar Excel
                            </a>
                        )}
                    </div>
                    {head?.description && <p className="mt-2 text-xs leading-relaxed text-slate-500 dark:text-slate-400">{head.description}</p>}
                </SheetHeader>

                <div className={`flex flex-col gap-6 p-6 transition-opacity ${loading ? "opacity-60" : ""}`} aria-busy={loading}>
                    {detail && !detail.ready && (
                        <p className="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200">
                            El detalle de este semestre aún no está calculado. Se genera con <code>php artisan indicators:refresh-all --only=roles</code>.
                        </p>
                    )}
                    {!detail && <p className="text-sm text-slate-500">Cargando…</p>}

                    {detail?.ready && (
                        <>
                            {/* ===== TÍTULOS ===== */}
                            <section>
                                <h3 className="flex items-center gap-1.5 text-base font-bold text-[#0A2540] dark:text-slate-100">
                                    {isNoRole ? "Títulos sin rol asignado" : "Títulos agrupados en este rol"}
                                    <HelpIcon
                                        text={
                                            isNoRole
                                                ? "Títulos de ofertas TI del semestre que no tienen rol del catálogo. Los que se repiten pueden indicar un rol que falta."
                                                : "Títulos originales de las ofertas del semestre a los que se asignó este rol, con su cantidad de ofertas. Así se ve cómo se estandarizó el rol."
                                        }
                                    />
                                </h3>
                                <label className="relative mt-3 block">
                                    <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    <input
                                        type="search"
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="Buscar título…"
                                        aria-label="Buscar título"
                                        className="w-full rounded-xl border bg-white py-2 pl-9 pr-3 text-sm dark:bg-slate-900 dark:text-slate-100"
                                    />
                                </label>
                                <p className="mt-2 text-xs text-slate-500">
                                    {nf.format(detail.titles_total ?? 0)} títulos{detail.q ? ` con “${detail.q}”` : ""} · de mayor a menor cantidad de ofertas
                                </p>
                                {(detail.titles ?? []).length === 0 ? (
                                    <p className="mt-3 text-sm text-slate-500">Ningún título coincide.</p>
                                ) : (
                                    <ul className="mt-2 divide-y rounded-2xl border dark:divide-slate-700 dark:border-slate-700">
                                        {(detail.titles ?? []).map((t) => (
                                            <li key={t.title} className="px-4 py-2.5">
                                                <div className="flex items-start justify-between gap-3">
                                                    <span className="text-sm font-medium text-slate-800 dark:text-slate-100">{t.title}</span>
                                                    <span className="shrink-0 text-sm font-semibold tabular-nums text-[#0A2540] dark:text-slate-100">{nf.format(t.n)}</span>
                                                </div>
                                                <div className="mt-1 h-1 rounded-full bg-slate-100 dark:bg-slate-800">
                                                    <div className="h-1 rounded-full bg-sky-400" style={{ width: `${Math.max(2, (t.n / maxTitle) * 100)}%` }} />
                                                </div>
                                                <p className="mt-1 text-xs text-slate-500">
                                                    {t.countries.slice(0, 3).map((c) => `${c.name} ${nf.format(c.n)}`).join(" · ")}
                                                    {t.countries.length > 3 ? ` · +${t.countries.length - 3}` : ""}
                                                    <span className="text-slate-400"> — {t.portals.map((p) => p.name).join(", ")}</span>
                                                </p>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                {(detail.pages ?? 1) > 1 && (
                                    <div className="mt-3 flex items-center justify-between text-sm">
                                        <button
                                            type="button"
                                            disabled={(detail.page ?? 1) <= 1 || loading}
                                            onClick={() => onQuery(detail.q, (detail.page ?? 1) - 1)}
                                            className="rounded-lg border px-3 py-1.5 font-medium text-sky-700 enabled:hover:bg-sky-50 disabled:opacity-40 dark:text-sky-300"
                                        >
                                            Anterior
                                        </button>
                                        <span className="text-slate-500">
                                            Página {detail.page} de {detail.pages}
                                        </span>
                                        <button
                                            type="button"
                                            disabled={(detail.page ?? 1) >= (detail.pages ?? 1) || loading}
                                            onClick={() => onQuery(detail.q, (detail.page ?? 1) + 1)}
                                            className="rounded-lg border px-3 py-1.5 font-medium text-sky-700 enabled:hover:bg-sky-50 disabled:opacity-40 dark:text-sky-300"
                                        >
                                            Siguiente
                                        </button>
                                    </div>
                                )}
                            </section>

                            {/* ===== PORTAL Y PAÍS ===== */}
                            <div className="grid grid-cols-1 gap-6 sm:grid-cols-2">
                                <Bars title="Por portal" items={detail.portals ?? []} total={detail.offers ?? 0} />
                                <Bars title="Por país" items={detail.countries ?? []} total={detail.offers ?? 0} />
                            </div>

                            {/* ===== HABILIDADES ===== */}
                            {!isNoRole && (
                                <section>
                                    <h3 className="flex items-center gap-1.5 text-base font-bold text-[#0A2540] dark:text-slate-100">
                                        Habilidades del rol
                                        <HelpIcon
                                            text={`% de las ofertas del rol que mencionan cada habilidad (mínimo ${detail.skill_min_offers ?? 5} ofertas). Las metodologías, solo si el texto de la oferta las nombra.`}
                                        />
                                    </h3>
                                    {skillTypes.every((t) => !(detail.skills?.[t.key]?.length ?? 0)) ? (
                                        <p className="mt-2 text-sm text-slate-500">Sin habilidades con suficientes menciones.</p>
                                    ) : (
                                        <div className="mt-3 space-y-3">
                                            {skillTypes
                                                .filter((t) => (detail.skills?.[t.key]?.length ?? 0) > 0)
                                                .map((t) => (
                                                    <div key={t.key}>
                                                        <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                                                            {t.label} ({detail.skills?.[t.key]?.length})
                                                        </p>
                                                        <div className="flex flex-wrap gap-1.5">
                                                            {(detail.skills?.[t.key] ?? []).map((s) => (
                                                                <span
                                                                    key={s.name}
                                                                    title={`${nf.format(s.n)} ofertas`}
                                                                    className={`rounded-full px-2.5 py-1 text-[13px] ${t.chip}`}
                                                                >
                                                                    {s.name} <span className="font-semibold">{pct(s.pct)} %</span>
                                                                </span>
                                                            ))}
                                                        </div>
                                                    </div>
                                                ))}
                                        </div>
                                    )}
                                </section>
                            )}
                        </>
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}

function Stat({ label, value, help }: { label: string; value: string; help?: string }) {
    return (
        <div>
            <p className="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                {label}
                {help && <HelpIcon text={help} />}
            </p>
            <p className="text-xl font-extrabold text-[#0A2540] dark:text-slate-100">{value}</p>
        </div>
    );
}

function Bars({ title, items, total }: { title: string; items: Count[]; total: number }) {
    const max = Math.max(1, ...items.map((i) => i.n));
    return (
        <section>
            <h3 className="text-base font-bold text-[#0A2540] dark:text-slate-100">{title}</h3>
            <ul className="mt-2 space-y-1.5">
                {items.map((i) => (
                    <li key={i.name} className="text-sm">
                        <div className="flex justify-between gap-2">
                            <span className={i.other ? "text-slate-400" : "text-slate-700 dark:text-slate-300"}>{i.name}</span>
                            <span className="tabular-nums text-slate-500">
                                {nf.format(i.n)} {total > 0 && <span className="text-xs">({pct((i.n / total) * 100)} %)</span>}
                            </span>
                        </div>
                        <div className="mt-0.5 h-1.5 rounded-full bg-slate-100 dark:bg-slate-800">
                            <div className={`h-1.5 rounded-full ${i.other ? "bg-slate-300" : "bg-cyan-500"}`} style={{ width: `${(i.n / max) * 100}%` }} />
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}

export function CatalogDialog({
    open,
    roles,
    offersById,
    periodLabel,
    onClose,
    onPick,
}: {
    open: boolean;
    roles: CatalogRole[];
    offersById: Map<number, number>;
    periodLabel: string;
    onClose: () => void;
    onPick: (slug: string) => void;
}) {
    const [q, setQ] = useState("");
    const list = useMemo(() => {
        const s = q.trim().toLowerCase();
        return roles
            .filter((r) => !s || `${r.name} ${r.family ?? ""} ${r.career ?? ""} ${r.career2 ?? ""}`.toLowerCase().includes(s))
            .map((r) => ({ ...r, offers: offersById.get(r.id) ?? 0 }))
            .sort((a, b) => b.offers - a.offers || a.name.localeCompare(b.name, "es"));
    }, [roles, offersById, q]);

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="flex max-h-[85vh] flex-col gap-3 sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle className="text-xl font-bold text-[#0A2540] dark:text-slate-100">Catálogo completo de roles ({roles.length})</DialogTitle>
                    <DialogDescription>
                        Todos los roles activos del catálogo con su carrera, familia, estado de aprobación y ofertas en {periodLabel}. Clic en un rol para ver su detalle.
                    </DialogDescription>
                </DialogHeader>
                <label className="relative block">
                    <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input
                        type="search"
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        placeholder="Buscar rol, familia o carrera…"
                        aria-label="Buscar en el catálogo"
                        className="w-full rounded-xl border bg-white py-2 pl-9 pr-3 text-sm dark:bg-slate-900 dark:text-slate-100"
                    />
                </label>
                <div className="min-h-0 overflow-y-auto rounded-2xl border dark:border-slate-700">
                    <table className="w-full text-left text-sm">
                        <thead className="sticky top-0 bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                            <tr>
                                <th className="px-3 py-2">Rol</th>
                                <th className="px-3 py-2">Familia</th>
                                <th className="px-3 py-2">Carrera</th>
                                <th className="px-3 py-2">Estado</th>
                                <th className="px-3 py-2 text-right">Ofertas</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y dark:divide-slate-700">
                            {list.map((r) => (
                                <tr key={r.id} onClick={() => onPick(r.slug)} className="cursor-pointer hover:bg-sky-50 dark:hover:bg-slate-800">
                                    <td className="px-3 py-2">
                                        <button type="button" className="text-left font-medium text-sky-700 hover:underline dark:text-sky-300">
                                            {r.name}
                                        </button>
                                    </td>
                                    <td className="px-3 py-2 text-slate-600 dark:text-slate-400">{r.family ?? "—"}</td>
                                    <td className="px-3 py-2 text-slate-600 dark:text-slate-400">{careerText(r.kind, r.career, r.career2)}</td>
                                    <td className="px-3 py-2">
                                        <span className={`whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold ${STATUS_LABEL[r.status]?.cls ?? ""}`}>
                                            {STATUS_LABEL[r.status]?.label ?? r.status}
                                        </span>
                                    </td>
                                    <td className={`px-3 py-2 text-right tabular-nums ${r.offers ? "text-[#0A2540] dark:text-slate-100" : "text-slate-400"}`}>{nf.format(r.offers)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </DialogContent>
        </Dialog>
    );
}
