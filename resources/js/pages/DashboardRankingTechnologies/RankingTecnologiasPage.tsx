import { useState } from "react";
import AppLayout from "@/layouts/app-layout";
import { Head, usePage, router } from "@inertiajs/react";
import { type BreadcrumbItem } from "@/types";
import axios from "axios";

import { DashboardProvider } from "@/pages/dashboards/DashboardContext";

import TrendDetailModal from "./components/Ranking/TrendDetailModal";
import { WeeklyEvolutionModal } from "./components/Header/WeeklyEvolutionModal";
import { Header as RankingHeader } from "./components/Header/RankingHeader";
import TrendJobsModal from "./components/Ranking/TrendJobsModal";
import {
  WeightConfigModal,
  WeightConfig,
} from "./components/Header/WeightConfigModal";

import KpiGrid from "./components/KPIs/KpiGrid";
import RankingFilters from "./components/Filters/RankingFilters";
import RankingList from "./components/Ranking/RankingList";
import TechnologyJobsModal from "./components/Ranking/TechnologyJobsModal";

import Swal from "sweetalert2";

/* =========================================================
   Breadcrumbs
========================================================= */
const breadcrumbs: BreadcrumbItem[] = [
  { title: "Dashboard", href: "/dashboard" },
  {
    title: "Ranking de Tecnologías",
    href: "/dashboard/ranking/technologies",
  },
];

type PageProps = {
  ranking: {
    data: any[];
    current_page: number;
    last_page: number;
    per_page: number;
    prev_page_url?: string | null;
    next_page_url?: string | null;
  };
  kpis: any;
  meta: {
    year: number;
    period: string;
    has_data?: boolean;
  };
  weights: {
    laborWeight: number;
    trendsWeight: number;
  };
};

export default function RankingTecnologiasPage() {
  const { ranking, kpis, meta, weights } =
    usePage<PageProps>().props;

  /* =========================
     MODAL TENDENCIA
  ========================= */
const [trendModal, setTrendModal] = useState<{
  open: boolean;

  technologyId: number | null;

  technologyName: string | null;

  reports: any[];

  pagination?: any;

  stats?: {
    tavily_total: number;
    gpt_total: number;
  };
}>({
  open: false,

  technologyId: null,

  technologyName: null,

  reports: [],

  pagination: null,

  stats: undefined,
});
const [openWeeklyModal, setOpenWeeklyModal] = useState(false);

const openTrendModal = (payload: {

  technologyId: number;

  technologyName: string;

  reports: any[];

  pagination?: any;

  stats?: {
    tavily_total: number;
    gpt_total: number;
  };
}) => {

  setTrendModal({

    open: true,

    technologyId:
      payload.technologyId,

    technologyName:
      payload.technologyName,

    reports:
      payload.reports,

    pagination:
      payload.pagination,

    stats:
      payload.stats,
  });
};

const closeTrendModal = () => {
  setTrendModal({

    open: false,

    technologyId: null,

    technologyName: null,

    reports: [],

    pagination: null,

    stats: undefined,
  });
};
const loadTechnologyReports = (
  technologyId: number,
  technologyName: string,
  page = 1
) => {

  axios
    .get(
      `/dashboard/ranking/technologies/${technologyId}/reports`,
      {
        params: {
          year: meta.year,
          period: meta.period,
          page,
        },
      }
    )

    .then((res) => {

      openTrendModal({

        technologyId,

        technologyName,

        reports:
          res.data?.data ?? [],

        pagination:
          res.data?.pagination,

        stats:
          res.data?.stats,
      });
    });
};
  /* =========================
     MODAL OFERTAS (LABORAL)
  ========================= */
  const [jobsModal, setJobsModal] = useState<{
    open: boolean;
    type: "technology" | "trend" | null;
    item: any | null;
  }>({
    open: false,
    type: null,
    item: null,
  });

  const openJobsModal = (
    type: "technology" | "trend",
    item: any
  ) => {
    if (!item || !item.total_jobs || item.total_jobs === 0) return;

    setJobsModal({
      open: true,
      type,
      item,
    });
  };

  const closeJobsModal = () => {
    setJobsModal({
      open: false,
      type: null,
      item: null,
    });
  };

  /* =========================
     MODAL PONDERACIONES
  ========================= */
  const [isWeightModalOpen, setIsWeightModalOpen] = useState(false);

  const handleSaveWeights = (newWeights: WeightConfig) => {
    if (newWeights.laborWeight + newWeights.trendsWeight !== 100) {
      Swal.fire(
        "Error",
        "Las ponderaciones deben sumar 100%",
        "error"
      );
      return;
    }

    Swal.fire({
      title: "Aplicando metodología",
      text: "Actualizando ranking de tecnologías…",
      allowOutsideClick: false,
      didOpen: () => Swal.showLoading(),
    });

    router.post(
      "/dashboard/ranking/technologies/weights",
      {
        labor_weight: newWeights.laborWeight / 100,
        trend_weight: newWeights.trendsWeight / 100,
      },
      {
        onSuccess: () => {
          Swal.fire({
            icon: "success",
            title: "Metodología actualizada",
            timer: 1400,
            showConfirmButton: false,
          });

          router.reload({
            only: ["ranking", "weights", "meta", "kpis"],
          });
        },
      }
    );
  };


   return (
  <>
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Ranking de Tecnologías | Observatorio ISIL" />

      <DashboardProvider>
        <div className="bg-background px-4 py-6 sm:px-6">
          <div className="flex gap-6">
            <div className="min-w-0 flex-1 space-y-6">

              {/* ================= HEADER ================= */}
              <RankingHeader
                weights={weights}
                onEditWeights={() => setIsWeightModalOpen(true)}
                meta={meta}
                onOpenWeekly={() => setOpenWeeklyModal(true)} // 👈 CLAVE
              />

              {/* ================= KPIs ================= */}
              <KpiGrid items={kpis} />

              {/* ================= DESCRIPCIÓN ================= */}
              <div className="pt-4 border-t border-slate-200 dark:border-slate-700">
                <h2 className="text-lg font-semibold text-slate-900 dark:text-slate-100">
                  Ranking General de Tecnologías
                </h2>

                <p className="mt-1 text-sm text-slate-500 dark:text-slate-400 max-w-3xl">
                  Clasificación unificada que integra tecnologías ISIL y
                  tecnologías en tendencia global, ordenadas según demanda
                  laboral y presencia en reportes especializados.
                </p>
              </div>

              {/* ================= FILTROS ================= */}
              <RankingFilters />

              {/* Primera vez: el ranking del periodo aún no se ha calculado */}
              {meta.has_data === false && (
                <div className="rounded-2xl border border-dashed border-teal-400/60 bg-teal-50/60 p-6 text-center dark:bg-[#102C3C]">
                  <p className="text-base font-semibold text-[#0A2540] dark:text-slate-100">
                    El ranking de este periodo todavía no está disponible
                  </p>
                  <p className="mt-1 text-sm text-slate-600 dark:text-slate-300">
                    Se calcula automáticamente todos los días a las 7:00 a. m. (hora de Perú).
                    Si eres administrador, puedes generarlo ahora con «Recalcular ranking».
                  </p>
                </div>
              )}

              {/* ================= RANKING ================= */}
             <RankingList
  items={ranking.data}
  pagination={ranking}
  onSelectItem={(action, item) => {
    console.log("CLICK RANKING TEC:", action, item);

    /* ========= TENDENCIA ========= */
    if (action === "trend") {
     loadTechnologyReports(
  item.id,
  item.name,
  1
);

return;

    }

    /* ========= LABORAL ========= */
    if (action === "laboral") {
      if (!item.total_jobs || item.total_jobs === 0) return;

      openJobsModal("technology", item);
      return;
    }
  }}
/>

            </div>
          </div>
        </div>

        {/* ================= MODAL OFERTAS LABORALES ================= */}
        {/* ================= MODAL JOBS TECNOLOGÍA ================= */}
{jobsModal.open &&
  jobsModal.type === "technology" &&
  jobsModal.item && (
    <TechnologyJobsModal
      open
      onClose={closeJobsModal}
      technologyId={jobsModal.item.id}
      title={jobsModal.item.name}
    />
)}

{/* ================= MODAL JOBS TENDENCIA ================= */}
{jobsModal.open &&
  jobsModal.type === "trend" &&
  jobsModal.item && (
    <TrendJobsModal
      open
      onClose={closeJobsModal}
      trendId={jobsModal.item.id}
      title={jobsModal.item.name}
    />
)}


        {/* ================= MODAL PONDERACIONES ================= */}
        <WeightConfigModal
          open={isWeightModalOpen}
          onOpenChange={setIsWeightModalOpen}
          weights={weights}
          onSave={handleSaveWeights}
        />
      </DashboardProvider>
    </AppLayout>

    {/* ================= MODAL DETALLE TENDENCIA ================= */}
{trendModal.open && (
  <TrendDetailModal
    open

    technologyId={
      trendModal.technologyId ?? 0
    }

    technologyName={
      trendModal.technologyName
    }

    reports={
      trendModal.reports
    }

    stats={
      trendModal.stats
    }

    pagination={
      trendModal.pagination
    }

    onPageChange={(page) => {

      console.log(
        "CAMBIO PAGINA:",
        page
      );

      if (
        !trendModal.technologyId ||
        !trendModal.technologyName
      ) {
        return;
      }

      loadTechnologyReports(
        trendModal.technologyId,
        trendModal.technologyName,
        page
      );
    }}

    onClose={closeTrendModal}
  />
)}
<WeeklyEvolutionModal
  open={openWeeklyModal}
  onClose={() => setOpenWeeklyModal(false)}
/>
  </>
);
}
