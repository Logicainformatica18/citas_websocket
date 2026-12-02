import AppLayout from "@/layouts/app-layout";
import { type BreadcrumbItem } from "@/types";
import { Head, router, usePage } from "@inertiajs/react";
import axios from "axios";
import Swal from "sweetalert2";
import { useState } from "react";
import { BrainCircuit, Briefcase, ClipboardCheck, Clock, Database, FileText, FlaskConical, LayoutDashboard, Power } from "lucide-react";
import SummaryPanel from "./SummaryPanel";
import PromptsPanel from "./PromptsPanel";
import TestsPanel from "./TestsPanel";
import ReviewPanel from "./ReviewPanel";
import StagingPanel from "./StagingPanel";
import RolesPanel from "./RolesPanel";
import TechnicalDetails from "./TechnicalDetails";
import { type Prompt } from "./shared";
import { Info } from "./ui";

const breadcrumbs: BreadcrumbItem[] = [{ title: "Clasificación con IA", href: "/ai-classification" }];

const TABS = [
    ["summary", "Resumen", LayoutDashboard],
    ["prompts", "Prompts y versiones", FileText],
    ["tests", "Probar versión", FlaskConical],
    ["review", "Revisión manual", ClipboardCheck],
    ["staging", "Resultados en staging", Database],
    ["roles", "Catálogo de roles", Briefcase],
] as const;
type Tab = (typeof TABS)[number][0];

export default function AiClassificationIndex() {
    const props = usePage().props as any;
    const params = new URLSearchParams(typeof window !== "undefined" ? window.location.search : "");
    const [tab, setTab] = useState<Tab>((params.get("tab") as Tab) ?? "summary");
    const [reviewKind, setReviewKind] = useState<"offers" | "trends">((params.get("kind") as any) === "trends" ? "trends" : "offers");
    const [summary, setSummary] = useState(props.summary);
    const [prompts, setPrompts] = useState<Prompt[]>(props.prompts);
    const [tests, setTests] = useState<any[]>(props.tests);
    const st = summary.settings;

    const go = (t: Tab, kind?: "offers" | "trends") => {
        if (kind) setReviewKind(kind);
        setTab(t);
        const u = new URL(window.location.href);
        u.searchParams.set("tab", t);
        if (kind) u.searchParams.set("kind", kind);
        // Con el router de Inertia: window.history.replaceState(null, …) borraba el estado de Inertia y cada scroll
        // lanzaba "Cannot read properties of null (reading 'page')".
        router.replace({ url: u.pathname + u.search, preserveState: true, preserveScroll: true });
    };

    const toggle = async () => {
        const on = !st.enabled;
        const ok = await Swal.fire({
            icon: on ? "question" : "warning",
            title: on ? "¿Encender la clasificación con IA?" : "¿Apagar la clasificación con IA?",
            text: on
                ? "Lo nuevo volverá a clasificarse con la IA en la siguiente actualización diaria."
                : "La IA deja de usarse y no se gasta más. Las palabras clave y las reglas siguen funcionando, lo ya clasificado no cambia y lo nuevo queda pendiente hasta que se vuelva a encender.",
            showCancelButton: true, confirmButtonText: on ? "Encender" : "Apagar", cancelButtonText: "Cancelar",
            confirmButtonColor: on ? "#2dd4bf" : "#e11d48",
        });
        if (!ok.isConfirmed) return;
        const { data } = await axios.post("/ai-classification/toggle", { enabled: on });
        setSummary(data.summary);
        Swal.fire({ icon: "success", title: on ? "Clasificación con IA encendida" : "Clasificación con IA apagada", timer: 2000, showConfirmButton: false });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Clasificación con IA" />
            <header className="relative overflow-hidden border-b bg-teal-50 px-4 dark:bg-[#0A2540] sm:px-6 lg:px-8">
                <div className="pointer-events-none absolute inset-0">
                    <div className="absolute -left-20 -top-20 h-96 w-96 rounded-full bg-teal-300/30 blur-3xl" />
                    <div className="absolute bottom-0 right-0 h-80 w-80 rounded-full bg-teal-200/20 blur-3xl" />
                </div>
                <div className="relative z-10 mx-auto max-w-7xl py-8">
                    <div className="flex flex-col gap-6 md:flex-row md:items-start md:justify-between">
                        <div className="max-w-3xl space-y-4">
                            <div className="flex items-center gap-4">
                                <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-teal-400 shadow-lg">
                                    <BrainCircuit className="h-6 w-6 text-white" />
                                </div>
                                <div>
                                    <p className="text-sm font-semibold text-teal-600 dark:text-teal-300">Observatorio Tecnológico ISIL</p>
                                    <h1 className="text-3xl font-extrabold tracking-tight text-[#0A2540] dark:text-slate-100">Clasificación con IA</h1>
                                </div>
                            </div>
                            <p className="text-[15px] leading-relaxed text-slate-700 dark:text-slate-300">
                                La IA revisa cada oferta de empleo para saber si es de TI y cada artículo de tendencias para saber si realmente
                                habla de una tecnología, certificación o lenguaje. Las ofertas que no son de TI dejan de contar en los indicadores.
                            </p>
                        </div>

                        <div className="w-full max-w-sm space-y-3 rounded-2xl border border-teal-400/40 bg-white p-5 shadow-xl dark:bg-[#102C3C]">
                            <div className="flex items-center gap-2">
                                <span className={`h-3 w-3 rounded-full ${st.enabled ? "bg-teal-400" : "bg-rose-500"}`} />
                                <span className="font-bold text-[#0A2540] dark:text-slate-100">
                                    {st.enabled ? "La IA está encendida" : "La IA está apagada"}
                                </span>
                                <Info text={st.enabled
                                    ? "Lo nuevo se clasifica solo una vez al día, en la actualización automática de datos."
                                    : "No se usa la IA ni se gasta. Las palabras clave y las reglas siguen funcionando; lo nuevo queda pendiente."} />
                            </div>
                            <div className="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                                <Clock className="h-4 w-4 text-teal-400" />
                                Última clasificación: <b>{summary.last_run_label ?? "todavía ninguna"}</b>
                                <Info text="Fecha y hora de Perú de la última vez que se clasificó (lo nuevo se clasifica una vez al día)." />
                            </div>
                            <div className="flex items-center gap-2">
                                <button onClick={toggle}
                                    className={`inline-flex flex-1 items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold shadow-md transition ${st.enabled ? "border border-rose-300 bg-white text-rose-600 hover:bg-rose-50 dark:bg-transparent" : "bg-teal-400 text-white hover:bg-teal-500"}`}>
                                    <Power className="h-4 w-4" />{st.enabled ? "Apagar la IA" : "Encender la IA"}
                                </button>
                                <Info text="Interruptor de emergencia. Al apagarla no se gasta nada más; lo ya clasificado no cambia y los indicadores siguen funcionando." />
                            </div>
                        </div>
                    </div>

                    <nav className="mt-6 flex flex-wrap gap-2">
                        {TABS.map(([k, label, Icon]) => (
                            <button key={k} onClick={() => go(k)}
                                className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold shadow-sm transition ${tab === k ? "bg-teal-400 text-white" : "border bg-white text-[#0A2540] hover:border-teal-400 dark:bg-[#0F2A3A] dark:border-[#1E3A4A] dark:text-slate-100"}`}>
                                <Icon className="h-4 w-4" />{label}
                            </button>
                        ))}
                    </nav>
                </div>
            </header>

            <main className="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                {tab === "summary" && <SummaryPanel summary={summary} onChange={setSummary} onReview={(k) => go("review", k)} />}
                {tab === "prompts" && <PromptsPanel prompts={prompts} models={props.models} onChange={setPrompts} onTest={() => go("tests")} />}
                {tab === "tests" && <TestsPanel prompts={prompts} models={props.models} tests={tests} onTests={setTests} onPrompts={setPrompts} />}
                {tab === "review" && <ReviewPanel key={reviewKind} initialKind={reviewKind} />}
                {tab === "staging" && <StagingPanel />}
                {tab === "roles" && <RolesPanel />}
                <TechnicalDetails summary={summary} prompts={prompts} tests={tests} />
            </main>
        </AppLayout>
    );
}
