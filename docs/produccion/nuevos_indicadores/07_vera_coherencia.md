# VERA frente a los indicadores: coherencia de cifras (2026-12-15)

Solo reporte: no se cambió código, SQL guardado ni datos. Base: `observatorio_5` (local). Semestre: 2026-s2 por `published_at`.

## 1. Qué consulta VERA

| Ruta | Cómo obtiene los datos | Estado |
|---|---|---|
| `POST /api/ai/training/start` (`AITrainingController::startTraining`) | gpt-4o-mini genera el SQL con `job_offers`, `market_entities`, los pivotes `*_job`, cursos y tendencias | en uso |
| `POST /api/ai/training/test` y `/finalize` | ejecutan el SQL, lo resumen y lo guardan en `sqltrainings` / `aitrainings` | en uso |
| `POST /api/ai/chat` con `training_id` | vuelve a ejecutar `sqltrainings.sql_validated` | en uso |
| `POST /api/ai/chat` sin `training_id` | gpt-4o-mini responde **sin consultar la base** (puede dar cifras de memoria) | en uso |
| Widgets (`DashboardWidgetController`) | copia del SQL en `dashboard_widgets.data_source.sql_query`; "Actualizar" lo vuelve a ejecutar | 12 widgets |
| `segment/*` y `sqltrainings/dashboard/execute` | reescriben o repiten esos mismos SQL | en uso |
| `GET /api/job-stats` | `COUNT(*)` de `job_offers` sin filtros | en uso |
| `AiQueryController::query` | su prompt prefiere `*_job` y `*_metrics` | **sin ruta: código muerto** |

De 247 SQL guardados (220 correctos): 93 usan pivotes, 48 las `*_metrics` antiguas y 47 los catálogos antiguos
(`languages`, `technologies`…). **Ninguno usa `indicator_facts` ni `*_rankings`.**

## 2. Filtros de los indicadores

`IndicatorScope` los aplica en los indicadores. En los 247 SQL de VERA aparecen **0 veces** `ti_status`,
`duplicate_of_id`, `entity_association_exclusions`, `is_active` e `indicator_facts`.

| Filtro | Indicadores | VERA |
|---|---|---|
| Sin `no_ti` | sí | no |
| Sin duplicados | sí | no |
| Sin cursos de academias (se marcan `no_ti`) | sí | no |
| Solo entidades activas | sí | no: "APIs" y "DevOps", inactivas, están entre sus 6 primeras tecnologías |
| Sin asociaciones excluidas | sí | no: 289 509 de 296 243 pares de metodologías están excluidos (98 %) y VERA los cuenta |
| Cambios de tipo | sí | a medias: con `technologies`, ISO 27001 sigue como tecnología (entidad inactiva). JSON y XML coinciden |

## 3. Comparación (2026-s2)

| Cifra | VERA | Indicadores | Por qué no cuadra |
|---|---|---|---|
| Ofertas | 112 255 | 92 858 | 18 679 `no_ti` (5 733 son de academias) y 718 duplicadas |
| Top lenguajes | Python 10 573 · SQL 10 393 · R 10 185 · C++ 9 913 · C# 9 870 | Python 3 336 · Java 2 058 · SQL 1 918 · C++ 1 269 · TypeScript 1 255 | asociaciones sin mención real, más `no_ti` |
| Top roles | títulos sueltos: ".NET Developer" 1 209, "Trainee DevOps… (Ref: 7501)" 679… | Desarrollador de Software 12 448 · DevOps 4 490 · Full Stack 4 095 · Backend 2 732 · Datos 2 540 | VERA no conoce `job_roles`; agrupa por título literal |
| Ofertas de Perú | 3 193 | 1 291 | 1 900 `no_ti` y 2 duplicadas |
| Empresas | 21 217 | 19 132 | `no_ti` y duplicadas, mayúsculas, y el indicador omite regiones desconocidas. Tras "sin nombre", la primera en VERA es ITOL Recruit (academia) |

Ninguna cuadra. Ejemplos en el dashboard: "Top 5 tecnologías Perú" muestra APIs 153 y jQuery 151; filtrado sería .NET 32 y
SQL Server 7. "Certificaciones" muestra CKS 516; filtrado encabeza ISO 27001 con 375.

### Diferencias entre los propios indicadores

1. **Dos definiciones de oferta TI.** A (`IndicatorScope`: rankings, empresas, geo, modalidad, nivel): todo lo que no es
   `no_ti`, incluidas pendientes = 92 858. B (`TiTitles`: roles, requisitos): solo TI confirmadas = 65 829. En local la
   diferencia es grande porque el histórico clasificado no está aplicado (91 109 pendientes).
2. **Fecha del cálculo.** Los rankings locales son del 02/12 (Python 2 976); desde entonces entraron 3 769 ofertas del
   semestre (3 336 hoy).
3. "Datos Generales" usa `created_at`; los demás, `published_at`.

## 4. Seguridad (encontrado en la revisión)

`/api/ai/training/start`, `/test`, `/finalize` y `/api/ai/chat` están **fuera del grupo `auth:sanctum`**. Comprobado en local:
`/training/test` ejecutó un SQL enviado sin sesión. No exige que sea SELECT. Además de leer la base, se puede gastar
crédito de OpenAI.

## 5. Propuesta

1. **Vistas `vera_*` con las mismas columnas que las tablas**: `vera_job_offers` (criterio de oferta válida, más `semester`),
   `vera_language_job`, `vera_technology_job`, `vera_certification_job`, `vera_methodology_job` (entidades activas y sin
   pares excluidos), `vera_market_entities` y `vera_offer_roles` (oferta → rol). Las genera `IndicatorScope`, con un test que
   compara ambas.
   - Medido sin crearlas: lenguajes 2,5 s; tecnologías 9,7 s el semestre y 12 s el histórico (VERA tarda hoy 38,7 s); Perú 0,2 s.
2. **Una sola definición de oferta TI** para todo (ver la decisión pendiente).
3. **VERA solo puede leer las vistas** y los catálogos académicos y de tendencias. El prompt se reescribe, y un validador
   rechaza lo que no sea un único SELECT sobre la lista permitida.
4. **SQL guardados y widgets**: comando `vera:use-valid-views` con `--dry-run`, respaldo y `--rollback`. Sustituye los nombres de
   tabla, prueba cada SQL y deja para revisión los que no funcionen (los de `*_metrics`). Nada se borra.
5. **Chat sin datos**: VERA no da cifras si no ejecutó una consulta.
6. **Cuadre diario**: al final de `indicators:refresh-all`, comparar 5 cifras y avisar en el log si difieren.
7. **Cerrar las rutas** de la sección 4 con `auth:sanctum` y límite de peticiones.

## 6. UX/UI y Product Manager

El prompt activo (versión 2) dice que **UX/UI de productos digitales es `ti`**; `no_ti` es solo el diseño gráfico o de contenido.
Product Manager genérico sí es `dudosa`, y no entra.

| Rol del catálogo | Tipo | Carrera | Ofertas 2026-s2 |
|---|---|---|---|
| Diseñador UX/UI y de Producto Digital | carrera | Tecnologías de Información (2.ª: Desarrollo de Software) | 311 |
| Product Manager Técnico / Digital | carrera | Tecnologías de Información (2.ª: Sistemas de Información) | 325 |
| Product Owner | carrera | Tecnologías de Información (2.ª: Sistemas de Información) | 163 |
| Investigador UX | carrera | Tecnologías de Información | 17 |

Aparecen en "Hallazgos por rol", pero **como roles con carrera, no como oportunidad emergente**. En la justificación del catálogo
consta que el piloto dejó UX/UI sin carrera y luego se asignó por las competencias TI5 y TI3. Para verlos como emergentes,
I+D tendría que cambiar su tipo en el catálogo (todavía "propuesto").

## 7. Aplicado el 2026-12-17

Criterio elegido: B (solo TI confirmadas). Comparación de 2026-s2 después del cambio:

| Cifra | VERA | Página | ¿Cuadra? |
|---|---|---|---|
| Ofertas TI | 65 829 | 65 829 (resumen) | sí |
| Top lenguajes | Python 3 197 · Java 2 045 · SQL 1 754 · C++ 1 252 · TypeScript 1 233 | Python 3 336 · Java 2 058 · SQL 1 918 · C++ 1 269 · TypeScript 1 255 | no: el ranking usa el criterio A; con el B da lo mismo que VERA |
| Top roles | Software 12 448 · DevOps 4 490 · Full Stack 4 095 · Backend 2 732 · Datos 2 540 | iguales (Hallazgos por rol) | sí |
| Ofertas de Perú | 1 202 | 1 202 (resumen) | sí |
| Empresas | 15 032 | 15 032 (resumen) | sí |
