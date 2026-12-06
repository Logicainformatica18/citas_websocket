import { useEffect, useState } from "react";
import axios from "axios";
import { usePage } from "@inertiajs/react";

import {
  Dialog,
  DialogContent,
  DialogTitle,
  DialogDescription,
  DialogHeader,
} from "@/components/ui/dialog";

import {
  Trophy,
  Calendar,
  Download,
} from "lucide-react";
import { computeCurrentSemester } from "@/lib/semester";

/**
 * Modal "Evolución" compartido por los rankings (Lenguajes, Tecnologías, …).
 * Cada ventana (semana ISO, quincena, mes) es una foto del ranking semestral en su
 * fecha de corte; los datos salen de {basePath}/weekly y el Excel de
 * {basePath}/evolution/export (EntityRankingService en el backend).
 */
interface RankingEvolutionModalProps {
  open: boolean;
  onClose: () => void;
  /** p. ej. "/dashboard/ranking/languages" */
  basePath: string;
  /** Texto accesible del diálogo, p. ej. "Evolución de lenguajes de programación" */
  description: string;
  /** Subtítulo visible, p. ej. "Top lenguajes por demanda laboral en el sector IT" */
  subtitle: string;
}

export function RankingEvolutionModal({
  open,
  onClose,
  basePath,
  description,
  subtitle,
}: RankingEvolutionModalProps) {

  const { meta } = usePage().props as any;

  /*
  ==================================================
  FALLBACKS
  ==================================================
  */

  // Respaldo: hoy en hora de Perú, con el mismo cálculo que el backend (lib/semester)
  const today = computeCurrentSemester();

  const year =
    meta?.year ||
    today.year;

  const month =
    meta?.month ||
    Number(today.today.slice(5, 7));

  /*
  ==================================================
  STATE
  ==================================================
  */

  const [data, setData] = useState<any[]>([]);

  const [page, setPage] = useState(1);

  const [pagination, setPagination] =
    useState<any>(null);

  const [filter, setFilter] =
    useState("weekly");

  const [loading, setLoading] =
    useState(false);

  /*
  ==================================================
  FETCH
  ==================================================
  */

  useEffect(() => {

    if (!open) return;

    setLoading(true);

    axios
      .get(
        `${basePath}/weekly`,
        {
          params: {
            page,
            per_page: 5,
            filter,
            year,
            month,
          },
        }
      )

      .then((res) => {

        setData(res.data.data || []);

        setPagination(
          res.data.pagination || null
        );
      })

      .catch((err) => {

        console.error(
          "LANGUAGES EVOLUTION ERROR",
          err
        );

        setData([]);
      })

      .finally(() => {
        setLoading(false);
      });

  }, [
    open,
    page,
    filter,
    year,
    month,
    basePath,
  ]);

  /*
  ==================================================
  RESET PAGE
  ==================================================
  */

  useEffect(() => {
    setPage(1);
  }, [filter]);

  /*
  ==================================================
  EXPORT
  ==================================================
  */

  const downloadExcel = () => {

    const params = new URLSearchParams({

      year: year.toString(),

      month: month.toString(),

      filter,
    });

    window.open(
      `${basePath}/evolution/export?${params}`,
      "_blank"
    );
  };

  /*
  ==================================================
  FORMATTERS (¡CORREGIDO AQUÍ!)
  ==================================================
  */

  // "2026-11-02" → "02-nov" (mismo formato que las etiquetas del servidor)
  const MONTHS_SHORT = ["ene", "feb", "mar", "abr", "may", "jun", "jul", "ago", "sep", "oct", "nov", "dic"];

  const formatDate = (dateString: string) => {
    if (!dateString) return "-";

    const parts = dateString.split("-");
    if (parts.length !== 3) return dateString;

    const monthIndex = parseInt(parts[1], 10) - 1;
    return `${parts[2]}-${MONTHS_SHORT[monthIndex] ?? parts[1]}`;
  };

  const formatNumber = (value: number) =>
    Number(value ?? 0).toLocaleString("es-PE");

  // ↑2 / ↓1 / = / nuevo. null = inicio de semestre o primera ventana (sin comparación)
  const renderChange = (change: number | "nuevo" | null, highlighted: boolean) => {
    if (change === null || change === undefined) return null;

    const base = "ml-1.5 normal-case";

    if (change === "nuevo") {
      return <span className={`${base} ${highlighted ? "text-white" : "text-sky-600 dark:text-sky-300"}`}>nuevo</span>;
    }
    if (change > 0) {
      return <span className={`${base} ${highlighted ? "text-white" : "text-emerald-600 dark:text-emerald-400"}`}>↑{change}</span>;
    }
    if (change < 0) {
      return <span className={`${base} ${highlighted ? "text-white" : "text-rose-600 dark:text-rose-400"}`}>↓{Math.abs(change)}</span>;
    }
    return <span className={`${base} opacity-70`}>=</span>;
  };

  /*
  ==================================================
  LABELS
  ==================================================
  */

  const getLabel = (item: any) => {

    return item.label || item.period;
  };

  /*
  ==================================================
  TITLES
  ==================================================
  */

  const getTitle = () => {

    if (filter === "monthly") {
      return "Evolución mensual";
    }

    if (filter === "biweekly") {
      return "Evolución quincenal";
    }

    return "Evolución semanal";
  };

  /*
  ==================================================
  RENDER
  ==================================================
  */

  return (

    <Dialog
      open={open}
      onOpenChange={onClose}
    >

      <DialogContent
        className="
          !max-w-[1150px]
          w-full
          p-0
          overflow-hidden

          border
          border-slate-200
          dark:border-white/10

          bg-white
          dark:bg-[#060816]

          text-slate-900
          dark:text-white
        "
      >

        <DialogHeader>

          <DialogTitle className="sr-only">
            {getTitle()}
          </DialogTitle>

          <DialogDescription className="sr-only">
            {description}
          </DialogDescription>

        </DialogHeader>

        <div className="flex min-w-0 flex-col max-h-[85vh] max-sm:max-h-[calc(100dvh-3.5rem)]">

          {/* =======================================
              HEADER
          ======================================= */}

          <div
            className="
              px-4 py-4 sm:px-6 sm:py-5
              border-b

              border-slate-200
              dark:border-white/10
            "
          >

            <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between sm:gap-5">

              {/* LEFT */}

              <div className="min-w-0">

                <h2
                  className="
                    text-2xl
                    font-black
                    tracking-tight
                    leading-none
                  "
                >
                  {getTitle()}
                </h2>

                <p
                  className="
                    mt-2
                    text-[13px]

                    text-slate-500
                    dark:text-white/55
                  "
                >
                  {subtitle}
                </p>

              </div>

              {/* RIGHT */}

              <div className="flex flex-wrap items-center gap-3 sm:pr-6">

                {/* FILTER */}

                <div
                  className="
                    flex items-center gap-2

                    px-3 py-2
                    rounded-xl

                    border
                    border-slate-200
                    dark:border-white/10

                    bg-slate-50
                    dark:bg-white/[0.03]
                  "
                >

                  <span
                    className="
                      text-[10px]
                      uppercase
                      tracking-[0.18em]

                      text-slate-400
                      dark:text-white/35
                    "
                  >
                    Vista
                  </span>

                  <select
                    value={filter}
                    onChange={(e) => {
                      setFilter(e.target.value);
                    }}
                    className="
                      min-w-[110px]

                      bg-transparent

                      text-[13px]
                      font-semibold

                      text-slate-700
                      dark:text-white

                      border-0
                      outline-none
                      ring-0

                      focus:outline-none
                      focus:ring-0

                      appearance-none
                      cursor-pointer
                    "
                  >

                    <option value="weekly">
                      Semanal
                    </option>

                    <option value="biweekly">
                      Quincenal
                    </option>

                    <option value="monthly">
                      Mensual
                    </option>

                  </select>

                </div>

                {/* EXPORT */}

                <button
                  onClick={downloadExcel}
                  className="
                    flex items-center gap-2

                    px-4 py-2
                    rounded-xl

                    text-[13px]
                    font-semibold

                    border
                    border-slate-200
                    dark:border-white/10

                    bg-white
                    dark:bg-white

                    text-slate-900

                    hover:scale-[1.02]
                    transition
                  "
                >

                  <Download className="w-4 h-4" />

                  Exportar Excel

                </button>

              </div>

            </div>

          </div>

          {/* =======================================
              CONTENT
          ======================================= */}

          <div className="overflow-y-auto px-4 py-4 space-y-5 sm:px-6 sm:py-5">

            {loading && (

              <div className="py-16 text-center">

                <p
                  className="
                    text-sm
                    text-slate-500
                    dark:text-white/50
                  "
                >
                  Cargando...
                </p>

              </div>
            )}

            {!loading && data.length === 0 && (

              <div className="text-center py-16">

                <p
                  className="
                    text-sm
                    text-slate-500
                    dark:text-white/50
                  "
                >
                  No hay datos para este período
                </p>

              </div>
            )}

            {!loading && data.map((item) => (

              <div
                key={
                  item.period +
                  item.start_date
                }
                className="
                  rounded-[26px]
                  border

                  border-slate-200
                  dark:border-white/10

                  bg-slate-50
                  dark:bg-white/[0.02]

                  p-4 sm:p-5
                "
              >

                {/* ======================================
                    HEADER PERIODO
                ====================================== */}

                <div className="flex min-w-0 justify-between items-start mb-6">

                  {/* LEFT */}

                  <div className="flex min-w-0 items-start gap-3 sm:items-center sm:gap-4">

                    <div
                      className="
                        w-10 h-10 sm:w-12 sm:h-12 shrink-0
                        rounded-2xl

                        bg-emerald-50
                        dark:bg-emerald-500/10

                        border
                        border-emerald-100
                        dark:border-emerald-500/20

                        flex items-center justify-center
                      "
                    >

                      <Calendar
                        className="
                          w-5 h-5

                          text-emerald-600
                          dark:text-emerald-400
                        "
                      />

                    </div>

                    <div className="min-w-0">

                      <p
                        className="
                          text-xl sm:text-[26px]
                          font-black
                          leading-tight sm:leading-none
                        "
                      >
                        {getLabel(item)}
                      </p>

                      <p
                        className="
                          mt-2
                          text-[13px]

                          text-slate-500
                          dark:text-white/50
                        "
                      >

                        {/* La etiqueta semanal ya incluye el rango ("Semana 45 · 02-nov → 08-nov") */}
                        {filter !== "weekly" && (
                          <>
                            {formatDate(item.start_date)}
                            {" → "}
                            {formatDate(item.end_date)}
                            {" · "}
                          </>
                        )}

                        {/* Foto del ranking semestral al corte: acumulado desde el inicio del semestre */}
                        {item.semester_label} · acumulado del{" "}
                        {formatDate(item.semester_start)} al {formatDate(item.cutoff_date)}
                        {item.is_partial && " (en curso)"}

                      </p>

                      <p
                        className="
                          mt-1
                          text-[13px]

                          text-slate-500
                          dark:text-white/50
                        "
                      >
                        <span className="font-semibold text-slate-700 dark:text-white/80">
                          {formatNumber(item.unique_offers)} vacantes únicas acumuladas
                        </span>
                        {" · "}+{formatNumber(item.new_unique_offers)} nuevas en este periodo
                      </p>

                      {item.is_semester_start && (
                        <span
                          className="
                            mt-2 inline-block
                            rounded-full
                            bg-amber-100 dark:bg-amber-500/15
                            px-2.5 py-1
                            text-[11px] font-semibold
                            text-amber-700 dark:text-amber-300
                          "
                        >
                          Nuevo semestre: el acumulado empieza de cero
                        </span>
                      )}

                    </div>

                  </div>

                </div>

                {/* ======================================
                    TOP SUBHEADER
                ====================================== */}

                <div className="flex items-center justify-between mb-4">

                  <p
                    className="
                      text-[11px]
                      uppercase
                      tracking-[0.20em]

                      text-slate-400
                      dark:text-white/40
                    "
                  >
                    Ranking Top 5
                  </p>

                  <p
                    className="
                      text-[12px]

                      text-slate-500
                      dark:text-white/45
                    "
                  >
                    {item.top?.length ?? 0} resultados
                  </p>

                </div>

                {/* ======================================
                    GRID DE TARJETAS
                ====================================== */}

                <div
                  className="
                    grid
                    grid-cols-1
                    md:grid-cols-5
                    gap-4
                  "
                >

                  {item.top?.map(
                    (lang: any, i: number) => (

                    <div
                      key={lang.id || i}
                      className={`

                        rounded-[22px]
                        p-4
                        border
                        transition-all

                        min-h-[240px]

                        ${
                          i === 0

                            ? `
                              bg-emerald-500
                              text-white

                              border-emerald-500
                              shadow-xl
                            `

                            : `
                              bg-white
                              dark:bg-white/[0.03]

                              border-slate-200
                              dark:border-white/10
                            `
                        }
                      `}
                    >

                      {/* TOP */}

                      <div className="
                        flex items-start
                        justify-between
                        mb-4
                      ">

                        <div
                          className={`
                            px-2.5 py-1.5
                            rounded-lg

                            text-[10px]
                            font-black
                            uppercase

                            ${
                              i === 0
                                ? `
                                  bg-black/10
                                `
                                : `
                                  bg-slate-100
                                  dark:bg-white/5

                                  text-slate-500
                                  dark:text-white/55
                                `
                            }
                          `}
                        >

                          {i === 0 && (

                            <Trophy className="
                              w-3 h-3 mb-1
                            " />
                          )}

                          Rank #{lang.ranking_position ?? i + 1}

                          {/* Cambio respecto a la ventana anterior */}
                          {renderChange(lang.position_change, i === 0)}

                        </div>

                        <span
                          className="
                            text-3xl
                            font-black
                            leading-none
                          "
                        >

                          {lang.final_score}

                        </span>

                      </div>

                      {/* NAME */}

                      <p
                        className="
                          text-lg
                          font-black
                          leading-tight
                          mb-6
                          break-words
                        "
                      >

                        {lang.name}

                      </p>

                      {/* STATS */}

                      <div
                        className={`
                          space-y-2
                          text-[13px]

                          ${
                            i === 0
                              ? `
                                text-white/90
                              `
                              : `
                                text-slate-500
                                dark:text-white/55
                              `
                          }
                        `}
                      >

                        <div className="flex justify-between">

                          <span>
                            Vacantes
                          </span>

                          <span
                            className={`
                              font-bold

                              ${
                                i === 0
                                  ? `text-white`
                                  : `
                                    text-slate-800
                                    dark:text-white
                                  `
                              }
                            `}
                          >
                            {formatNumber(lang.jobs)}
                          </span>

                        </div>

                        {/* Dato secundario: vacantes publicadas dentro de esta ventana */}
                        <div className="flex justify-end -mt-1.5 text-[11px] opacity-75">
                          +{formatNumber(lang.new_jobs)} nuevas
                        </div>

                        <div className="flex justify-between">

                          <span>
                            Laboral
                          </span>

                          <span
                            className={`
                              font-bold

                              ${
                                i === 0
                                  ? `text-white`
                                  : `
                                    text-slate-800
                                    dark:text-white
                                  `
                              }
                            `}
                          >
                            {lang.labor_score}
                          </span>

                        </div>

                        <div className="flex justify-between">

                          <span>
                            Tendencia
                          </span>

                          <span
                            className={`
                              font-bold

                              ${
                                i === 0
                                  ? `text-white`
                                  : `
                                    text-slate-800
                                    dark:text-white
                                  `
                              }
                            `}
                          >
                            {lang.trend_score}
                          </span>

                        </div>

                        <div
                          className={`
                            pt-4 mt-4
                            border-t
                            flex justify-between

                            ${
                              i === 0
                                ? `
                                  border-white/20
                                `
                                : `
                                  border-slate-200
                                  dark:border-white/10
                                `
                            }
                          `}
                        >

                          <span className="font-semibold">
                            Final
                          </span>

                          <span className="font-black">
                            {lang.final_score}
                          </span>

                        </div>

                      </div>

                    </div>
                  ))}
                </div>
              </div>
            ))}
          </div>

          {/* =======================================
              PAGINATION
          ======================================= */}

          {pagination && (

            <div
              className="
                p-4 sm:p-5 gap-2
                border-t

                border-slate-200
                dark:border-white/10

                flex justify-between items-center
              "
            >

              <button
                disabled={
                  page <= 1
                }
                onClick={() => {

                  setPage((p) => p - 1);
                }}
                className="
                  px-3 sm:px-5 py-2

                  rounded-xl

                  text-[13px]
                  font-semibold

                  border
                  border-slate-200
                  dark:border-white/10

                  bg-slate-100
                  dark:bg-white/[0.03]

                  text-slate-700
                  dark:text-white/70

                  disabled:opacity-40
                "
              >

                &larr; Anterior

              </button>

              <span
                className="
                  text-[13px]
                  font-medium

                  text-slate-500
                  dark:text-white/55
                "
              >

                Página {
                  pagination.current_page
                }

                {" de "}

                {
                  pagination.last_page
                }

              </span>

              <button
                disabled={
                  page >=
                  pagination.last_page
                }
                onClick={() => {

                  setPage((p) => p + 1);
                }}
                className="
                  px-3 sm:px-5 py-2

                  rounded-xl

                  text-[13px]
                  font-semibold

                  bg-emerald-500
                  text-white

                  disabled:opacity-40
                "
              >

                Siguiente &rarr;

              </button>

            </div>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}