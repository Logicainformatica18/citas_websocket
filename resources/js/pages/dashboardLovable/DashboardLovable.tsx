import { useState, useRef, useEffect } from "react";
import AppLayout from "@/layouts/app-layout";
import { Head, router } from "@inertiajs/react";
import { type BreadcrumbItem } from "@/types";

import { DashboardProvider, useDashboard } from "@/pages/dashboards/DashboardContext";

import DashboardHeader from "./components/DashboardHeader";
import DashboardLovableWidgets from "./components/DashboardLovableWidgets";
import SummaryCards, { type Summary } from "./components/SummaryCards";
import AiChatView from "@/pages/dashboards/components/AiChat/AiChatView";
import HelpIcon from "@/components/ui/HelpIcon";

/* =========================================================
   Tipos
========================================================= */
interface Dashboard {
    id: number;
    title: string;
    slug: string;
}

interface DashboardLovableProps {
    dashboards: Dashboard[];
    activeDashboard: Dashboard;
    widgets: any[];
    /** Totalizador precalculado; null en los demás dashboards o si aún no se calculó. */
    summary?: Summary | null;
}

/* =========================================================
   Breadcrumbs
========================================================= */
const breadcrumbs: BreadcrumbItem[] = [
    { title: "Dashboard", href: "/dashboard" },
];

/* =========================================================
   Wrapper para sincronizar dashboard activo
========================================================= */
function DashboardSync({ dashboard }: { dashboard: Dashboard }) {
    const { setActiveDashboard } = useDashboard();

    useEffect(() => {
        setActiveDashboard(dashboard);
    }, [dashboard.id]);

    return null;
}

/* =========================================================
   Page
========================================================= */
export default function DashboardLovable({
    dashboards,
    activeDashboard,
    widgets,
    summary,
}: DashboardLovableProps) {
    const [isChatOpen] = useState(true);
    const widgetsRef = useRef<{ addSection: () => void }>(null);

    /* ======================================================
       Navegar entre dashboards (tabs)
    ====================================================== */
    const handleChangeDashboard = (dashboard: Dashboard) => {
        if (dashboard.id === activeDashboard.id) return;

        router.visit(`/dashboard/${dashboard.slug}`, {
            preserveScroll: true,
        });
    };

    /* ======================================================
       Crear nuevo dashboard
    ====================================================== */
    const handleCreateDashboard = async () => {
        const title = prompt("Nombre del nuevo dashboard");
        if (!title) return;

        router.post(
            "/dashboard",
            { title },
            {
                preserveScroll: true,
            }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={activeDashboard.title} />

            {/* ======================================================
          CONTEXTO GLOBAL (NO SE TOCA)
      ====================================================== */}
            <DashboardProvider>
                {/* 🔥 sincroniza dashboard activo en el context */}
                <DashboardSync dashboard={activeDashboard} />

                {/* CONTENEDOR GENERAL */}
                {/* Desde lg: dos columnas a la altura de la pantalla. En celular y tablet: una columna (primero VERA a ancho completo,
                    con alto de pantalla dinámico para que el campo de texto no quede tapado por el teclado; debajo el
                    tablero) */}
                <div className="bg-[#F7FBFD] dark:bg-gray-950 px-4 py-4 sm:px-6 sm:py-6 lg:h-[calc(100dvh-64px)] lg:overflow-hidden">
                    {/* LAYOUT 2 COLUMNAS */}
                    <div className="flex flex-col gap-6 lg:flex-row lg:h-full">
                        {/* =========================
                COLUMNA IZQUIERDA
            ========================= */}
                        {/* Desde lg se desplaza la columna completa: con el resumen, la cabecera fija dejaba poco alto a los gráficos */}
                        <section className="flex-1 min-w-0 lg:h-full lg:overflow-y-auto lg:pr-2">
                            {/* HEADER */}
                            <div className="mb-6">
                                <DashboardHeader
                                    dashboards={dashboards}
                                    activeDashboard={activeDashboard}        // 🔥 OBJETO
                                    onChangeDashboard={handleChangeDashboard} // 🔥 OBJETO
                                    onCreateDashboard={handleCreateDashboard}
                                    onAddSection={() => widgetsRef.current?.addSection()}
                                />

                            </div>

                            {summary && <SummaryCards summary={summary} />}

                            {/* WIDGETS */}
                            <div>
                                <DashboardLovableWidgets
                                    key={activeDashboard.id}   // 🔥 ESTO ES LA CLAVE
                                    ref={widgetsRef}
                                />
                            </div>
                        </section>

                        {/* =========================
                COLUMNA DERECHA — VERA AI
            ========================= */}
                        {isChatOpen && (
                           <aside className="relative order-first w-full shrink-0 h-[calc(100dvh-5rem)] min-h-[420px] lg:order-none lg:w-[420px] lg:h-full lg:min-h-0">

  {/* Help flotante superior */}
  <div className="absolute top-3 right-3 z-10">
    <HelpIcon
      text="Este es el asistente VERA IA. Puedes escribir consultas como 'Top certificaciones en Perú 2025' y generará gráficos automáticamente."
      pulseKey="vera-ai-panel"
    />
  </div>

  <div className="h-full bg-white dark:bg-gray-900 border border-[#D9EEF5] dark:border-gray-700 rounded-xl flex flex-col">
    <AiChatView embedded />
  </div>
</aside>

                        )}
                    </div>
                </div>
            </DashboardProvider>
        </AppLayout>
    );
}
