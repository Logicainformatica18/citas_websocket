import { useState } from "react";
import { Badge } from "@/components/ui/badge";
import {
  MapPin,
  Database,
  Building2,
  Percent,
  Info,
} from "lucide-react";
import { router, usePage } from "@inertiajs/react";
import axios from "axios";
import { RefreshCcw } from "lucide-react";
import { JobMarketStatusModal } from "../Header/JobMarketStatusModal";
import Swal from "sweetalert2";
import { useCurrentSemester, yearOptions } from "@/lib/semester";
interface HeaderProps {
  meta: {
    year: number;
    period?: "s1" | "s2";
    periodo_label: string;
    updated_at?: string | null;
    total_jobs: number;
    cities_count: number;
    top_city?: string;
    top5_concentration: number;
  };
}

export default function JobDemandGeoHeader({ meta }: HeaderProps) {
  const { filters, jobMarketStatus } = usePage().props as any;

  const [openMarketModal, setOpenMarketModal] = useState(false);

  const currentSemester = useCurrentSemester();
  const activePeriod: "s1" | "s2" =
    meta.period === "s1" || meta.period === "s2" ? meta.period : currentSemester.period;

  const onChange = (params: { year?: number; period?: "s1" | "s2" }) => {
    router.get(
      "/dashboard/indicators/job-demand-geo",
      {
        ...filters,
        year: params.year ?? meta.year,
        period: params.period ?? activePeriod,
        page: 1,
      },
      {
        preserveState: true,
        replace: true,
      }
    );
  };
const rebuildAlignment = async () => {
  const confirm = await Swal.fire({
    title: "Actualizar alineación laboral",
    text: "Se reconstruirá la relación entre vacantes y carreras con los datos más recientes.",
    icon: "question",
    showCancelButton: true,
    confirmButtonText: "Actualizar",
    cancelButtonText: "Cancelar",
    confirmButtonColor: "#00B6E8",
  });

  if (!confirm.isConfirmed) return;

  Swal.fire({
    title: "Actualizando alineación...",
    text: "Esto puede tardar unos minutos",
    allowOutsideClick: false,
    allowEscapeKey: false,
    didOpen: () => {
      Swal.showLoading();
    },
  });

  try {
    await axios.post(route("job-demand.rebuild-alignment"));

    Swal.fire({
      icon: "success",
      title: "Alineación actualizada",
      text: "Los indicadores se recalcularon correctamente.",
      confirmButtonColor: "#00B6E8",
    });

    router.reload();
  } catch (error) {
    Swal.fire({
      icon: "error",
      title: "Error",
      text: "No se pudo reconstruir la alineación.",
    });
  }
};
return (
  <>
    <header className="relative overflow-hidden border-b bg-teal-50 dark:bg-[#0A2540] px-4 sm:px-6 lg:px-8">
      {/* ===== BACKGROUND ===== */}
      <div className="absolute inset-0 pointer-events-none">
        <div className="absolute -left-20 -top-20 h-96 w-96 rounded-full bg-teal-300/30 blur-3xl" />
        <div className="absolute right-0 bottom-0 h-80 w-80 rounded-full bg-teal-200/20 blur-3xl" />
      </div>

      <div className="relative mx-auto max-w-7xl py-10 md:py-14">
        <div className="flex flex-col gap-8 md:flex-row md:items-start md:justify-between">

          {/* ================= LEFT ================= */}
          <div className="space-y-6 max-w-3xl">

            {/* Title */}
            <div className="flex items-center gap-4">
              <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-teal-400 shadow-lg">
                <MapPin className="h-6 w-6 text-white" />
              </div>

              <div>
                <p className="text-sm font-semibold text-teal-600 dark:text-teal-300">
                  Observatorio Tecnológico ISIL
                </p>

                <h1 className="text-3xl font-extrabold tracking-tight text-[#0A2540] dark:text-slate-100">
                  Demanda laboral por ciudad
                </h1>
              </div>
            </div>

            {/* Description */}
            <p className="text-[15px] leading-relaxed text-slate-700 dark:text-slate-300">
              Análisis geográfico de la demanda laboral, basado en el volumen
              real de vacantes publicadas por ciudad y su nivel de
              concentración territorial.
            </p>

            {/* ===== CONTROLES ===== */}
            <div className="flex flex-wrap items-end gap-8">

              {/* Año */}
              <div className="flex flex-col gap-2">
                <span className="text-xs font-semibold text-teal-600 dark:text-slate-300">
                  Año de análisis
                </span>

                <div className="relative group rounded-xl border bg-white shadow-sm transition-all hover:border-teal-400 hover:shadow-md hover:-translate-y-[1px]">
                  <select
                    value={meta.year}
                    onChange={(e) =>
                      onChange({ year: Number(e.target.value) })
                    }
                    className="w-[120px] appearance-none bg-transparent px-4 py-2 text-sm font-semibold text-[#0A2540] cursor-pointer focus:outline-none"
                  >
                    {yearOptions(currentSemester, 2024).map((y) => (
                      <option key={y} value={y}>
                        {y}
                      </option>
                    ))}
                  </select>

                  <span className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-teal-400 opacity-70 group-hover:opacity-100 transition">
                    ⌄
                  </span>
                </div>
              </div>

              {/* Semestre */}
              <div className="flex flex-col gap-2">
                <span className="text-xs font-semibold text-teal-600 dark:text-slate-300">
                  Semestre
                </span>

                <div className="flex rounded-xl border bg-white shadow-sm overflow-hidden transition-all hover:border-teal-400 hover:shadow-md dark:bg-[#0F2A3A]">
                  {[
                    { value: "s1", label: "Ene – Jun" },
                    { value: "s2", label: "Jul – Dic" },
                  ].map((s) => {
                    const active = activePeriod === s.value;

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
                  {meta.total_jobs.toLocaleString()} menciones
                </Badge>

                <Badge className="gap-1.5 bg-white text-[#0A2540] shadow">
                  <Building2 className="h-3 w-3 text-teal-400" />
                  {meta.cities_count.toLocaleString()} ciudades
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

          </div>

          {/* ================= RIGHT – METODOLOGÍA ================= */}
          <div className="w-full max-w-sm rounded-2xl border border-teal-400/40 bg-white p-5 text-left shadow-xl dark:bg-[#102C3C]">

            <div className="mb-2 flex items-center gap-2">
              <Info className="h-4 w-4 text-teal-400" />

              <p className="text-xs font-bold uppercase tracking-wider ">
                Metodología de cálculo
              </p>
            </div>

            <div className="space-y-1 text-sm text-[#0A2540] dark:text-gray-300">
              <p>• Menciones por ciudad: una oferta suma 1 por cada tecnología, lenguaje o metodología de los cursos de la carrera</p>
              <p>• Agrupación jerárquica ciudad → región → país</p>
              <p>• Ranking por volumen absoluto de menciones</p>
              <p>
                • <strong>Concentración Top 5</strong>: porcentaje de menciones
                acumuladas en las 5 ciudades con mayor demanda
              </p>
            </div>

            <p className="mt-3 border-t border-teal-400/30 pt-3 text-xs text-[#0A2540]/70 dark:text-gray-400">
              Los cálculos se realizan únicamente con datos del Periodo seleccionado.
              {meta.updated_at && <> Última actualización: {meta.updated_at}.</>}
            </p>

            {/* ===== BOTÓN ACTUALIZAR ALINEACIÓN ===== */}
            <div className="mt-4 border-t border-teal-400/20 pt-4">
              <button
                onClick={rebuildAlignment}
                className="
        w-full flex items-center justify-center gap-2
        rounded-xl border border-teal-400/40
        bg-teal-50 dark:bg-[#0A2540]
        px-4 py-2 text-sm font-semibold
        text-[#0A2540] dark:text-white
        shadow-md transition
        hover:bg-teal-400 hover:text-white
        hover:shadow-lg
      "
              >
                <RefreshCcw className="h-4 w-4" />
                Actualizar alineación laboral
              </button>

              <p className="mt-2 text-[11px] text-center text-[#0A2540]/60 dark:text-gray-400">
                Reconstruye la relación entre vacantes y carreras usando los datos más recientes.
              </p>
            </div>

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
