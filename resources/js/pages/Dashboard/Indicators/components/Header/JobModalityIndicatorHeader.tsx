import { useState } from "react";
import { Badge } from "@/components/ui/badge";
import { BarChart3, Database } from "lucide-react";
import { router, usePage } from "@inertiajs/react";

import ModalityMethodologyCard from "../Methodology/ModalityMethodologyCard";
import { JobMarketStatusModal } from "../Header/JobMarketStatusModal";
import { useCurrentSemester, yearOptions } from "@/lib/semester";

/* =========================================================
   Types
========================================================= */
interface HeaderProps {
  meta: {
    year: number;
    period: "s1" | "s2";
    periodo_label: string;
    updated_at?: string | null;
    total_vacantes: number;
  };
  filters: {
    region?: string | null;
    country?: string | null;
    city?: string | null;
    source?: string | null;
    year: number;
    period: "s1" | "s2";
  };
}

export function JobModalityIndicatorHeader({ meta, filters }: HeaderProps) {
  const { jobMarketStatus } = usePage().props as any;

  const [openMarketModal, setOpenMarketModal] = useState(false);

  /* =====================================================
     Navegación Periodo
  ===================================================== */
  const currentSemester = useCurrentSemester();
  const onChange = (params: { year?: number; period?: "s1" | "s2" }) => {
    router.get(
      "/dashboard/indicadores/modalidad-laboral",
      {
        ...filters,
        year: params.year ?? meta.year,
        period: params.period ?? meta.period,
      },
      {
        preserveState: true,
        replace: true,
      }
    );
  };

  return (
  <>
    <header
      className="
          relative
          overflow-hidden
          border-b
          bg-teal-50
          dark:bg-[#0A2540]
          px-4 sm:px-6 lg:px-8
        "
    >
      {/* ===== BACKGROUND ===== */}
      <div className="absolute inset-0 pointer-events-none">
        <div className="absolute -left-20 -top-20 h-96 w-96 rounded-full bg-teal-300/30 blur-3xl" />
        <div className="absolute right-0 bottom-0 h-80 w-80 rounded-full bg-teal-200/20 blur-3xl" />
      </div>

      {/* ===== CONTENT ===== */}
      <div className="relative mx-auto max-w-7xl py-10 md:py-14">
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">

          {/* ================= LEFT ================= */}
          <div className="space-y-6 lg:col-span-2 max-w-3xl">

            {/* Title */}
            <div className="flex items-center gap-4">
              <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-teal-400 shadow-lg">
                <BarChart3 className="h-6 w-6 text-white" />
              </div>

              <div>
                <p className="text-sm font-semibold text-teal-600 dark:text-teal-300">
                  Observatorio Tecnológico ISIL
                </p>

                <h1 className="text-3xl font-extrabold tracking-tight text-[#0A2540] dark:text-slate-100">
                  Modalidad laboral de las vacantes
                </h1>
              </div>
            </div>

            {/* Description */}
            <p className="text-[15px] leading-relaxed text-slate-700 dark:text-slate-300">
              Distribución porcentual de vacantes según modalidad de trabajo,
              basada en ofertas laborales reales de portales de empleo.
            </p>

            {/* ===== CONTROLES ===== */}
            <div className="flex flex-wrap items-end gap-8">

              {/* Año */}
              <div className="flex flex-col gap-2">
                <span className="text-xs font-semibold text-teal-600 dark:text-slate-300">
                  Año de análisis
                </span>

                <div className="relative group rounded-xl border bg-white shadow-sm transition-all hover:border-teal-400 hover:shadow-md">
                  <select
                    value={meta.year}
                    onChange={(e) =>
                      onChange({ year: Number(e.target.value) })
                    }
                    className="w-[120px] appearance-none bg-transparent px-4 py-2 text-sm font-semibold text-[#0A2540] cursor-pointer focus:outline-none"
                  >
                    {yearOptions(currentSemester, 2025).map((y) => (
                      <option key={y} value={y}>
                        {y}
                      </option>
                    ))}
                  </select>

                  <span className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-teal-400 opacity-70">
                    ⌄
                  </span>
                </div>
              </div>

              {/* Semestre */}
              <div className="flex flex-col gap-2">
                <span className="text-xs font-semibold text-teal-600 dark:text-slate-300">
                  Semestre
                </span>

                <div className="flex rounded-xl border bg-white shadow-sm overflow-hidden dark:bg-[#0F2A3A]">
                  {[
                    { value: "s1", label: "Ene – Jun" },
                    { value: "s2", label: "Jul – Dic" },
                  ].map((s) => {
                    const active = meta.period === s.value;

                    return (
                      <button
                        key={s.value}
                        onClick={() =>
                          onChange({ period: s.value as "s1" | "s2" })
                        }
                        className={`px-6 py-2 text-sm font-semibold transition-all ${
                          active
                            ? "bg-teal-400 text-white shadow-inner"
                            : "text-teal-600 hover:bg-teal-50 dark:text-slate-300 dark:hover:bg-[#123A52]"
                        }`}
                      >
                        {s.label}
                      </button>
                    );
                  })}
                </div>
              </div>

              {/* Badges + Market Status */}
              <div className="flex flex-wrap items-center gap-3">
                <Badge className="gap-1.5 bg-white text-[#0A2540] shadow">
                  <Database className="h-3 w-3 text-teal-400" />
                  {meta.total_vacantes.toLocaleString()} vacantes analizadas
                </Badge>

                <button
                  onClick={() => setOpenMarketModal(true)}
                  className="
                      flex items-center gap-2 rounded-xl border bg-white px-3 py-2
                      shadow-md transition hover:shadow-xl hover:border-teal-400
                      dark:bg-[#102C3C]
                    "
                >
                  <Database className="h-4 w-4 text-teal-400" />
                  <span className="text-sm font-semibold text-[#0A2540] dark:text-slate-200">
                    Datos Generales
                  </span>
                </button>
              </div>
            </div>

            {/* Active period */}
            <p className="pt-4 text-sm text-[#0A2540]/70 dark:text-gray-400">
              <span className="font-semibold text-[#0A2540] dark:text-white">
                Periodo activo:
              </span>{" "}
              {meta.periodo_label}
            </p>
            {meta.updated_at && (
              <p className="text-xs text-[#0A2540]/60 dark:text-gray-400">
                Última actualización: {meta.updated_at}
              </p>
            )}

          </div>

          {/* ================= RIGHT – METODOLOGÍA ================= */}
          <div className="lg:col-span-1">
            <ModalityMethodologyCard />
          </div>

        </div>
      </div>
    </header>

    {/* ================= MODAL ================= */}
    <JobMarketStatusModal
      open={openMarketModal}
      onOpenChange={setOpenMarketModal}
      data={jobMarketStatus}
      scrapingStatus={jobMarketStatus?.scraping}
    />
  </>
);
}
