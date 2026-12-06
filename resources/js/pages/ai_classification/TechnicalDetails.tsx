import { Wrench } from "lucide-react";
import { fmt, usdExact, type Prompt } from "./shared";
import { card, muted } from "./ui";

/** Apartado plegable con todo lo técnico (comandos, estados internos, corridas, lotes, modelos). */
export default function TechnicalDetails({ summary, prompts, tests }: { summary: any; prompts: Prompt[]; tests: any[] }) {
    const st = summary.settings;
    const th = "py-1 pr-3 text-left font-semibold";
    const td = "py-1 pr-3";
    return (
        <details className={`${card} p-5 text-sm`}>
            <summary className="flex cursor-pointer select-none items-center gap-2 font-semibold">
                <Wrench className="h-4 w-4 text-teal-500" />Detalles técnicos
                <span className={`font-normal ${muted}`}>(para el equipo técnico)</span>
            </summary>
            <div className="mt-4 min-w-0 space-y-6 break-words">
                <div>
                    <h4 className="mb-1 font-semibold">Comandos de consola</h4>
                    <ul className={`list-disc space-y-1 pl-5 ${muted}`}>
                        <li><code>php artisan ai:classify</code>: clasifica lo nuevo (id mayor que el corte); corre dentro de <code>jobs:run-all</code>, después de <code>job-offers:apply-title-exclusions</code>. También ejecuta las pruebas de versión pendientes.</li>
                        <li><code>php artisan ai:classify-history --dry-run | --submit | --collect</code>: histórico por la Batch API (<code>--collect</code> corre en <code>jobs:run-all</code>; <code>--submit</code> solo con autorización).</li>
                        <li><code>php artisan ai:classify --kind=offers --reclassify-version=N</code>: lo clasificado por la IA con la versión N vuelve a pendiente y se reclasifica con la versión vigente («Reclasificar con esta versión»).</li>
                        <li><code>php artisan ai:prompt-test ID</code>: ejecuta ya una prueba de versión pendiente.</li>
                        <li><code>php artisan roles:catalog [--export=archivo.xlsx | --import=archivo.xlsx [--apply] | --estimate]</code>: catálogo de roles (tablas <code>job_roles</code> y <code>job_role_changes</code>), Excel de revisión y costo estimado de asignar roles con IA (prompt borrador <code>database/data/ai_prompts/roles_v1.txt</code>).</li>
                        <li><code>php artisan roles:classify-history --dry-run | --submit | --collect</code>: asigna rol y nivel a los títulos TI del histórico con la Batch API, en la copia local (tabla <code>job_role_title_assignments</code>, origen «ia»). <code>--submit</code> exige el catálogo aprobado (o <code>--catalogo-en-revision</code>, con autorización expresa); <code>--collect</code> guarda los lotes terminados y recalcula «Hallazgos por rol».</li>
                        <li><code>php artisan roles:export-assignments</code> y <code>roles:import-assignments {'{archivo}'}</code>: llevan la asignación a QA o producción por clave de título (rol por slug, con reintento ante deadlocks).</li>
                        <li><code>php artisan computrabajo:fill-details --country=Perú --since=AAAA-MM-DD --limit=N [--dry-run]</code>: completa descripción, requerimientos y funciones de ofertas de Computrabajo ya guardadas (solo las que siguen publicadas; nunca pisa nada).</li>
                        <li>Interruptor: <code>ai_classification_settings.enabled</code>; filtro de tendencias en los rankings: <code>trends_filter_enabled</code> = {st.trends_filter_enabled ? "1" : "0"}.</li>
                        <li>Corte histórico / nuevo: ofertas id ≤ {fmt(st.offers_history_max_id)}, tendencias id ≤ {fmt(st.trends_history_max_id)}. Histórico enviado: {st.history_submitted_at ?? "no"}. Lotes en curso: {fmt(summary.batches_in_flight)}.</li>
                        <li>Modelos: {prompts.map((p) => { const a = p.versions.find((v) => v.id === p.active_version_id); return `${p.kind} v${a?.version} ${a?.model}`; }).join(" · ")}. Conteos calculados: {summary.counts_label ?? "—"}.</li>
                    </ul>
                </div>

                <div className="grid gap-6 md:grid-cols-2">
                    {([["job_offers.ti_status / ti_origin", summary.offers], ["entity_trends.relevance_status / relevance_origin", summary.trends]] as const).map(([title, rows]) => (
                        <div key={title}>
                            <h4 className="mb-1 font-semibold">{title}</h4>
                            <table className="text-xs">
                                <thead><tr><th className={th}>estado</th><th className={th}>origen</th><th className={`${th} text-right`}>n</th></tr></thead>
                                <tbody>{(rows as any[]).map((r, i) => <tr key={i} className="border-t dark:border-[#1E3A4A]"><td className={td}>{r.s}</td><td className={td}>{r.o ?? "NULL"}</td><td className={`${td} text-right`}>{fmt(r.n)}</td></tr>)}</tbody>
                            </table>
                        </div>
                    ))}
                </div>

                <div>
                    <h4 className="mb-1 font-semibold">Últimas corridas (ai_runs)</h4>
                    <div className="overflow-x-auto"><table className="text-xs">
                        <thead><tr>{["#", "Comando", "Tipo", "Inicio", "Fin", "Estado", "Procesados", "Heredados", "Por regla", "Llamadas", "Tokens", "Costo"].map((h) => <th key={h} className={th}>{h}</th>)}</tr></thead>
                        <tbody>
                            {summary.runs.map((r: any) => (
                                <tr key={r.id} className="border-t align-top dark:border-[#1E3A4A]" title={r.errors ?? ""}>
                                    <td className={td}>{r.id}</td><td className={td}>{r.command}{r.dry_run ? " --dry-run" : ""}</td><td className={td}>{r.kind}</td>
                                    <td className={td}>{r.started_at}</td><td className={td}>{r.finished_at ?? "en curso"}</td>
                                    <td className={`${td} ${r.status === "error" ? "text-rose-600" : ""}`}>{r.status}{r.errors ? " ⚠" : ""}</td>
                                    <td className={td}>{fmt(r.processed)}</td><td className={td}>{fmt(r.inherited)}</td><td className={td}>{fmt(r.by_rule)}</td>
                                    <td className={td}>{fmt(r.calls)}</td><td className={td}>{fmt(Number(r.tokens_in) + Number(r.tokens_out))}</td><td className={td}>{usdExact(r.cost_usd)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table></div>
                    {summary.runs[0]?.errors && <pre className="mt-2 whitespace-pre-wrap text-xs text-rose-700 dark:text-rose-300">{summary.runs[0].errors}</pre>}
                </div>

                {summary.batches?.length > 0 && (
                    <div>
                        <h4 className="mb-1 font-semibold">Lotes de la Batch API (ai_batches)</h4>
                        <div className="overflow-x-auto"><table className="text-xs">
                            <thead><tr>{["#", "Tipo", "Pasada", "Estado", "Proveedor", "Solicitudes", "Elementos", "Costo", "Enviado", "Aplicado"].map((h) => <th key={h} className={th}>{h}</th>)}</tr></thead>
                            <tbody>
                                {summary.batches.map((b: any) => (
                                    <tr key={b.id} className="border-t dark:border-[#1E3A4A]" title={b.error ?? ""}>
                                        <td className={td}>{b.id}</td><td className={td}>{b.kind}</td><td className={td}>{b.pass}</td><td className={td}>{b.status}</td><td className={td}>{b.provider_status ?? "-"}</td>
                                        <td className={td}>{fmt(b.requests)}</td><td className={td}>{fmt(b.items)}</td><td className={td}>{usdExact(b.cost_usd)}</td><td className={td}>{b.submitted_at ?? "-"}</td><td className={td}>{b.applied_at ?? "-"}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table></div>
                    </div>
                )}

                {tests.length > 0 && (
                    <div>
                        <h4 className="mb-1 font-semibold">Pruebas de versión (ai_prompt_tests)</h4>
                        <div className="overflow-x-auto"><table className="text-xs">
                            <thead><tr>{["#", "Tipo", "Base → borrador (ids)", "Muestra", "Estado", "Concordancia", "Costo", "Error"].map((h) => <th key={h} className={th}>{h}</th>)}</tr></thead>
                            <tbody>
                                {tests.map((t) => (
                                    <tr key={t.id} className="border-t dark:border-[#1E3A4A]">
                                        <td className={td}>{t.id}</td><td className={td}>{t.kind}</td><td className={td}>{t.base_version_id} → {t.draft_version_id}</td><td className={td}>{t.sample_size}</td>
                                        <td className={td}>{t.status}</td><td className={td}>{t.agreement !== null ? `${t.agreement} %` : "-"}</td><td className={td}>{usdExact(t.cost_usd)}</td><td className={td}>{t.error ?? ""}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table></div>
                    </div>
                )}
            </div>
        </details>
    );
}
