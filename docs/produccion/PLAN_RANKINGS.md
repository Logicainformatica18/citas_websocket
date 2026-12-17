# Plan de los rankings del Observatorio (Lenguajes, Tecnologías, Certificaciones)

Documento para retomar el trabajo en una sesión nueva. Estado al **2026-12-02** (nuevos indicadores, fase 1: Bloque 12; página "Hallazgos por rol" preliminar).
Rama de trabajo: `observer`. Plan completo; todo commiteado y subido (ver "Estado del repositorio").

---

## 1. Contexto en una página

Las páginas de ranking (`/dashboard/ranking/languages`, `/dashboard/ranking/technologies`, y después
`/dashboard/ranking-certificaciones`) calculaban todo en vivo y superaban el `max_execution_time` de 30 s.
Ahora leen de **tablas de resumen** que llena un comando por indicador. Durante el trabajo aparecieron
problemas de datos de fondo (entidades que no corresponden, detección de ofertas con muchísimos falsos
positivos) que se están corrigiendo por fases.

Piezas principales:

| Pieza | Dónde |
|---|---|
| Servicio genérico (cálculo + lectura + evolución + lock + estado del botón) | `app/Services/Ranking/EntityRankingService.php` |
| Configuración por indicador (entity_type, tabla pivote, tablas resumen, ponderaciones, tabla de carreras, lock, log) | `config/entity_rankings.php` |
| Subclases por indicador | `app/Services/LanguageRankingService.php`, `app/Services/TechnologyRankingService.php` |
| Comandos | `ranking:refresh-languages`, `ranking:refresh-technologies` (base: `app/Console/Commands/Ranking/RefreshEntityRankingCommand.php`) |
| Job del botón | `app/Jobs/RefreshEntityRankingJob.php` (`RefreshLanguageRankingJob` queda por compatibilidad) |
| Botón en controladores | trait `app/Http/Controllers/Dashboard/Concerns/RefreshesEntityRanking.php` |
| Export de evolución (streaming, memoria constante) | `app/Exports/EntityEvolutionExport.php` + `app/Support/Xlsx/StreamingXlsxWriter.php` |
| Frontend compartido | `resources/js/components/ranking/RankingEvolutionModal.tsx`, `RankingRefreshControl.tsx` |
| Scripts para el DBA | `docs/produccion/ranking_lenguajes/`, `docs/produccion/ranking_tecnologias/` (cada carpeta con su README) |
| Prueba de regresión | `docs/produccion/herramientas/foto_dorada_lenguajes.php` |

Entorno local: PHP **8.3 de Herd** → `C:\Users\acardenas\.config\herd\bin\php83\php.exe` (el `php` del PATH es 8.1
y no sirve). MySQL 8.0.46 en `localhost:3307`, base `observatorio_2`. Cliente: `C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe`.

---

## 2. Decisiones tomadas (no re-discutir sin motivo)

1. **Tablas de resumen por indicador** (`{tipo}_rankings`, `{tipo}_ranking_meta`, `{tipo}_ranking_weekly`,
   `{tipo}_ranking_weekly_meta`), no una tabla común con `entity_type`. Lenguajes no cambia de tablas.
2. **Un solo servicio genérico** (`EntityRankingService`) parametrizado por `config/entity_rankings.php`.
   Cada indicador nuevo = una entrada de configuración + una subclase de 10 líneas + un comando de 10 líneas.
3. **`labor_score` y `trend_score` se guardan; `final_score` y `position` se calculan AL LEER** con las
   ponderaciones vigentes (`Prueba::getActive($context)`, por defecto 0,7 / 0,3). Cambiar pesos se ve al instante.
   Los `final_score`/`position` guardados son solo referencia.
4. Fórmula: `labor = LOG(ofertas+1)/LOG(max+1)*100`, `trend = LOG(reportes+1)/LOG(max+1)*100`. Los máximos se
   toman solo de entidades **activas del mismo tipo**.
5. **Semestres con rango semiabierto** `[1-ene, 1-jul)` y `[1-jul, 1-ene)`: el código original perdía el 30-jun y el 31-dic.
6. **Evolución = FOTO del ranking semestral en cada fecha de corte**, reconstruida en cada recálculo (no se congela):
   - ventanas: semana ISO lunes-domingo, quincena 1-15 / 16-fin de mes, mes calendario;
   - corte = último día de la ventana, o hoy si está en curso;
   - vacantes ACUMULADAS desde el inicio del semestre del corte (en semestre nuevo empieza de cero; el modal lo indica);
   - reportes del semestre disponibles hasta el corte (`entity_trends.created_at <= corte`);
   - cambio de posición respecto de la ventana anterior (↑ ↓ = nuevo), salvo en inicio de semestre;
   - vacantes únicas acumuladas en la cabecera y "nuevas del periodo" como dato secundario;
   - etiquetas en español: "Semana 45 · 02-nov → 08-nov", "1ra quincena octubre", "Octubre".
   - Criterio de aceptación: **la foto de la semana actual = el ranking principal** (verificado en ambos indicadores).
7. **Zona horaria**: se agrupa por `DATE(published_at)` en la zona de la sesión por defecto (la misma con que Laravel
   escribe la hora de pared de America/Lima). No se fuerza `time_zone='-05:00'`: si el MySQL de producción estuviera
   en UTC correría todo 5 horas.
8. **Un recorrido por semestre** alimenta el ranking del semestre y sus fotos (cada oferta tiene una sola fecha →
   las sumas diarias son exactas). Filtro de activos con `IN (ids activos)` (2-3× más rápido que JOIN) y
   `WITH ROLLUP` para las vacantes únicas en el mismo recorrido. Cada semestre (ranking y fotos) se reemplaza en su
   propia transacción: nunca se ve vacío ni a medias.
9. **`market_entities.is_active` es la única fuente de verdad** de "entidad activa" (+ `inactive_reason`, `inactive_at`).
   Lo respetan ranking, evolución, export y scrapers (`MarketEntity::active()`, `Language::active()`, `Technology::active()`).
   La lectura también filtra, así que desactivar algo se ve al instante sin recalcular.
10. **"Eliminar" en la administración DESACTIVA** (no borra): borrar arrastraba en cascada las ofertas de la tabla
    pivote y los scrapers recreaban la entidad. El interruptor activa/desactiva también la entidad vinculada.
11. **`$fillable` con `market_entity_id`** en `Language` y `Technology` (sin él, `firstOrCreate` perdía el vínculo).
12. **Tabla de carreras única: `market_entity_career`** (la escribe la administración de entidades). `career_market_entity`
    quedó sin uso; NO se borra todavía.
13. **Producción no usa migraciones**: el DBA aplica scripts SQL idempotentes (con rollback y verificación). Las
    migraciones de Laravel existen y son idempotentes (si alguien corre `migrate` después, no hacen nada).
14. **Botón "Recalcular ranking"**: solo administradores (`permission:administrar`), `throttle:3,1`, encola
    `RefreshEntityRankingJob` y el frontend consulta el estado cada 3 s. Recalcula **el semestre que se está viendo**
    (ranking + sus fotos); el completo lo hacen los comandos. `Cache::lock` por indicador: nunca dos recálculos a la
    vez; si el proceso muere, el lock expira a los 15 min.
15. Recálculo automático: al final de `jobs:run-all` (lenguajes y luego tecnologías) y a las 07:00 America/Lima
    (`routes/console.php`, `withoutOverlapping`).
16. **Export** en streaming (XLSX propio sobre ZipStream): memoria constante; los ceros se muestran como 0.
17. Comandos antiguos de evolución (`languages:take-snapshot`, `languages:backfill-all`, `technologies:take-snapshot`,
    `technologies:backfill-all`) **retirados**: sin `--legacy` no hacen nada. Archivos y tablas `*_evolution_cache` se conservan.
18. Los cambios se hacen **por fases, deteniéndose al final de cada una** para confirmación.

---

### Decisiones tomadas sin consulta (ejecución de corrido, desde 2026-11-16)
Confirmadas por el usuario antes de empezar: JavaScript no se infiere de Node.js/Next.js/Vue.js; en Adzuna se acepta
la pérdida de ~15 % por extracto truncado; no se guarda en el pivote qué campo coincidió.

Bloque 1 (Fase B de Lenguajes):
- **Servicio común `OfferEntityLinker`** (match/confirms/attach) para todos los scrapers; el pivote se escribe con
  `market_entity_id` al insertar. Una fila de catálogo sin entidad activa no se asocia (criterio estricto).
- **Arbeitnow**: descarga el feed una vez (`--pages=5`, ~100 ofertas por página) y clasifica cada oferta; las ofertas
  sin ningún lenguaje no se guardan. Se quitó `getLanguageFromMarketEntity` (creaba filas de `languages` por nombre).
- **Greenhouse**: `content=true` (descripción en la misma llamada, sin costo extra) y guarda `description`.
- **RemoteOk y Reed no asociaban ningún lenguaje** (creaban la oferta sin pivote): corregido al integrar.
- **JobsDataFeeds**: su puntaje con alias amplios (node/react → JavaScript, py → Python) se reemplazó por `match()`.
- **GetOnBoard**: la descripción completa se arma con `description_headline`, `description`, `functions`, `desirable`
  y `projects` (antes solo `description`, vacío en el 72 %).
- **Computrabajo**: confirma con el título; si no basta y la oferta es nueva, descarga su detalle una vez por URL y
  corrida (pausa 0,3-0,8 s) y lo guarda en `description`. Las ofertas ya existentes no se vuelven a descargar.
- Jooble, reed y USAJOBS guardan su fragmento/extracto en `requirements` (antes se descartaba).
- Migraciones `2026_11_12_000002/000006`: salen sin hacer nada fuera de MySQL (usan `information_schema`).

Bloque 2 (Fase C de Lenguajes):
- **Limpieza estricta**: se borra toda fila de entidad activa que el matcher no confirma en el texto guardado,
  también si la oferta no tiene texto o solo un extracto (coherente con "exigir la confirmación"). Afecta sobre todo
  al histórico de Computrabajo (81 %, solo título), GetOnBoard (95 %) y Greenhouse (97 %).
- Se conservan las filas de entidades inactivas (se recuperan al reactivar) y las sin entidad resoluble (2 210, p. ej.
  GNU/Linux y CLI).
- La decisión de qué borrar la toma la aplicación (`entities:clean-associations`, solo escribe una tabla de trabajo);
  el borrado lo hace el DBA con SQL, por lotes de 5 000 y siempre respaldando antes en la misma transacción.
- La foto dorada se recapturó después de la limpieza (`storage/app/foto_dorada/lenguajes_2026-11-16_post_limpieza/`)
  como línea base de los bloques 3 y 4.
- R quedó en 163 vacantes en 2026-s2 (el plan estimaba ~600): el criterio estricto también descarta los extractos de
  Adzuna sin mención (pérdida aceptada de ~15 %).

Bloque 3 (Fases 3 y 4 de Tecnologías):
- **Reglas** (`database/data/entity_aliases/technologies.php`, 968): estrictas para palabras comunes (REST/SOAP/AJAX
  con contexto de APIs, Express, Unity, Excel, Apache sin "Apache Kafka/Spark…", Teams, Monday, Tableau sin "Tableau de",
  Postman, Bootstrap, SAN/NAS, servicios de AWS con siglas…), los 41 duplicados como alias de su principal; el resto
  usa su nombre. Entidades con nombre genérico y significado incierto quedan solo con alias inequívocos: Pure
  ("Pure Storage", "Pure Data"), Foundation (Zurb), Eraser ("Eraser.io"), Translate/Transcribe/Polly/Comprehend/Forecast/
  Lex/MQ (solo con "Amazon"/"AWS").
- **Transformers reactivado** con reglas estrictas (Hugging Face o contexto de ML; descarta "power transformers").
- **Mismo criterio estricto que Lenguajes**: se borran 1 622 637 de 1 646 266 filas evaluadas (98,6 %). Arbeitnow aporta
  1,45 M con precisión ~0 % (asociaba ~87 tecnologías por oferta). Adzuna/reed/Jooble/GetOnBoard pierden 82-96 % porque
  sus scrapers de tecnologías **no guardaban texto** (solo título): no se puede confirmar. El ranking se reconstruye con
  los scrapers, que ahora guardan el texto.
- Duplicados: si la oferta ya tenía la principal, la fila del duplicado se borra; si no, se reasigna (1 202).
- **Jooble (tecnologías) y RemoteOK (tecnologías) no asociaban la tecnología al crear la oferta**: corregido.
- Computrabajo (tecnologías): mismo criterio que lenguajes, con `ComputrabajoHelper::fetchDescription()` (detalle una vez
  por URL y proceso).
- `OfferEntityLinker::plain()` reemplaza `strip_tags()` al guardar y al confirmar: `strip_tags` pegaba palabras de
  elementos contiguos ("REST APIsErfahrung") y rompía los límites de palabra. El texto histórico ya guardado sigue pegado
  (pérdida menor en la limpieza: algunas menciones al final de un elemento HTML no se reconocen).
- Herramienta de foto dorada generalizada: `docs/produccion/herramientas/foto_dorada.php <tipo> capture|compare <dir>`
  (`foto_dorada_lenguajes.php` queda como envoltorio). Fotos post-limpieza en `storage/app/foto_dorada/`.

Bloque 4 (Certificaciones completo):
- Refactor a `EntityRankingService` (`config/entity_rankings.php` 'certifications', `CertificationRankingService`,
  `ranking:refresh-certifications`, tablas resumen, evolución como foto, botón, export en streaming). La tendencia pasa a
  la fórmula común `LOG(reportes+1)/LOG(max+1)*100` (antes menciones/total de reportes). Se conservan 4 tarjetas por
  página y el filtro por área (`EntityRankingService::paginate` admite `$categories`).
- **"Eliminar" en `MarketEntityController::destroy` ahora desactiva** para todos los tipos de entidad (antes borraba la
  entidad y, en cascada, sus ofertas; Lenguajes y Tecnologías ya desactivaban desde sus propios controladores).
- 12 duplicados desactivados (CISSP/CISM con nombre largo, los "Microsoft Certified: …" y "AWS Certified …" repetidos,
  versiones 2021 de Oracle). No se tocaron certificaciones dudosas que podrían no existir ("Azure AI Ethics Specialist",
  "Responsible AI Certification by Microsoft"): quedan activas con su nombre como única regla.
- CompTIA A+ dada de alta; Cisco CyberOps Associate ya existía. Sus 13 701 asociaciones de `technology_job` se copiaron
  a `certification_job` y la limpieza conservó las que el matcher confirma (16 de CompTIA A+, 0 de CyberOps).
- Los scrapers de certificaciones conservan su búsqueda por keywords, pero **toda escritura al pivote pasa por
  `OfferEntityLinker::attachIfConfirmed()`** (confirma con el texto de la oferta). Solo recorren certificaciones activas.
- Las filas de `certifications` sin keywords reciben `["<nombre>"]` (la columna tiene restricción JSON).
- `certification_aliases` (22 alias genéricos: "AWS", "AZURE", "SCRUM") queda sin uso; no se borra.
- No se infiere el nivel: "AWS Solutions Architect" sin Associate/Professional no cuenta para ninguna.
- `certification_job` admite `certification_id` NULL (filas escritas por entidad): la plantilla de limpieza lo respeta.

Bloque 5 (vacantes de Certificaciones y despliegue consolidado, 2026-11-16):
- **`App\Services\Matching\SearchTerms`**: decodifica `certifications.keywords` (JSON, arreglo o el formato antiguo con
  comas); si está vacío o es inválido usa el nombre y los alias fuertes de `market_entity_aliases`. El primer término es
  el principal (el que se envía a las APIs que admiten uno solo por llamada).
- Los 10 scrapers de certificaciones buscan con esos términos y confirman con el matcher antes de crear la oferta
  (no quedan ofertas sin asociar); `attachIfConfirmed()` recibe también el texto de la API (reed, Jooble, Remotive…
  no lo guardaban y la confirmación fallaba). Arbeitnow descarga el feed una vez (5 llamadas en lugar de 79-141);
  Greenhouse pide `content=true`; Adzuna y Computrabajo dejan de exigir el nombre completo exacto en el texto.
- Ningún scraper de lenguajes ni de tecnologías tenía el bug (allí `keywords` es solo el nombre de un parámetro).
- `ranking_certificaciones/12` (y su reversión `13`): keywords de búsqueda para las 79 activas (sigla o código y
  nombre oficial). `05` deja desactivada la copia de asociaciones desde tecnologías (`@copiar_desde_tecnologias = 0`).
- **Despliegue consolidado**: `DESPLIEGUE_RANKINGS_PRODUCCION.sql` (+ `DESPLIEGUE_RANKINGS_ROLLBACK.sql`), generado
  por `herramientas/generar_despliegue_consolidado.py`. Para que no tenga DELETE/TRUNCATE/DROP: la evolución antigua de
  Lenguajes se renombra; las reglas se insertan con `NOT EXISTS` (sin borrado previo); la FK de
  `market_entity_aliases` ya no es `ON DELETE CASCADE` (las entidades no se borran); certificaciones usa tablas
  derivadas en lugar de temporales; Transformers no se desactiva para reactivarse después.
- Probado en local simulando producción: base devuelta al estado previo con los rollbacks (incluida la limpieza),
  despliegue ejecutado dos veces (1ª: 122 s; 2ª: 15 s, sin cambios ni errores, solo Warning 1681), reversión
  consolidada (6 s) y nuevo despliegue doble; esquema igual al previo salvo las tablas de la limpieza y la FK; los tres
  `ranking:refresh-*` y las páginas (HTTP 200).
- **Ponderaciones de Certificaciones (recomendación, NO aplicada)**: ver la sección 3.

Bloque 6 (exclusión de asociaciones sin borrar, 2026-11-16):
- **`entity_association_exclusions`** (`ranking_comun/01-02`, migración `2026_11_16_000004`, última parte del
  consolidado): pares (pivote, oferta, entidad) que el matcher no confirma, con motivo, fuente y `vigente`.
- **`php artisan entities:exclude-associations [--type=all] [--dry-run]`**: la llena en bloques con el mismo criterio
  estricto que la limpieza; nunca borra filas (las que dejan de aplicar pasan a `vigente = 0`).
- **`EntityRankingService::exclusionSql()`**: `NOT EXISTS` sobre la tabla en la única consulta que lee el pivote, así
  que afecta al ranking, la evolución y las vacantes únicas de los tres indicadores. Las tablas pivote no se tocan.
- **Sin variables de entorno** (decisión del usuario): la configuración vive en la fila única de
  `entity_association_exclusion_settings` (`App\Services\Ranking\ExclusionSettings`). `enabled = 1` por defecto;
  apagado de emergencia con `php artisan entities:exclusions --disable` (y `--enable`), que recuerda ejecutar
  `ranking:refresh-*`. El filtro se omite solo si la tabla no existe. `ranking:refresh-*` imprime si se aplicó.
- **Fecha de confianza automática** (`trust_since`): la primera ejecución de `entities:exclude-associations` (no
  `--dry-run`) guarda su fecha y hora; en las siguientes, las filas del pivote creadas desde entonces no se re-evalúan.
  Sin esto, el comando excluía asociaciones que los scrapers nuevos confirmaron con el texto completo de la API (reed,
  Remotive… guardan poco o nada): en la prueba CCNA bajaba de 10 a 2 vacantes.
- Resultado en local (base en estado de producción): Lenguajes excluye 233 503 (las mismas que la limpieza),
  Tecnologías 1 477 634, Certificaciones 13 796. Top 10 de Lenguajes idéntico al de la limpieza; en Tecnologías difieren
  Microsoft Azure y GCP porque no se reasignan los duplicados.
- Incidente local: durante la prueba quité de la base local 13 685 filas de `certification_job` que eran la copia
  desde tecnologías de CompTIA A+ y Cyberops (script 05, que en producción va desactivado). La reversión de la
  limpieza las había restaurado sin su marca porque la plantilla de respaldo no guarda `certification_name_raw`. El
  volcado previo salió vacío (`mysqldump --where` con subconsulta a otra tabla no bloqueada), así que no hay respaldo
  de esas filas; eran copias regenerables desde `technology_job`, que está intacta.

Bloque 7 (exclusión de ofertas por TÍTULO — roles no TI, 2026-11-23; ver `docs/produccion/ofertas_exclusion/README.md`):
- Criterio y semilla: `docs/produccion/herramientas/exportar_periodos_ti.py` (`PATRONES_EXCLUIR`, título en minúsculas y
  sin tildes). La semilla (`database/data/job_title_exclusions/seed.php`, 116 patrones) adapta cada expresión: literal →
  `text`; `\bliteral\b` → `text` + palabra completa; el resto → `regex` tal cual. `PATRONES_TI` y `PATRON_SIGLAS_TI` no
  deciden nada (el script usa `SOLO_EXCLUIR = True`): sirven para medir el riesgo de falso positivo ("con palabra TI") y
  como contexto de la IA (`config/job_title_exclusions.php`). **Paridad comprobada: 0 diferencias con el script de
  Python en los 202 096 títulos distintos** (28 933 excluidos en ambos).
- `regex` se compila con `(*UCP)` (bordes de palabra Unicode, como el `re` de Python), sin distinguir mayúsculas y sin
  tildes en el patrón. No se admiten referencias a grupos (`\1`): todos los patrones se combinan en una sola expresión.
  Atribución ("qué patrón la excluyó"): el de menor id que coincide. Una excepción activa gana sobre cualquier exclusión.
- **Marca en `job_offers.title_exclusion_id`** (NULL = válida; si no, el patrón), no tabla aparte: una columna dice si
  está excluida y por cuál, y el índice `(published_at, title_exclusion_id)` cubre la consulta del ranking. El filtro
  (`EntityRankingService::titleExclusionSql()`) va en la única consulta que lee el pivote → afecta a los tres rankings,
  la evolución y las vacantes analizadas. Recálculo con el filtro: mismos tiempos (Lenguajes 21 s, Tecnologías 109 s).
- **Scrapers sin tocar uno por uno**: `JobOffer::creating` cancela el INSERT de un título excluido (los ~70 puntos de
  creación usan `create`/`updateOrCreate`). Para que el `sync` posterior al pivote no inserte `job_offer_id = NULL`,
  `JobOffer` usa `SavedParentBelongsToMany` (no escribe si el padre no se guardó). Los 3 `Adzuna*TrendsCommand` usaban
  `$jobOffer->id` directo: se les agregó `if (! $jobOffer->exists) continue;`. El conteo por scraper se registra al
  terminar cada comando (`CommandFinished`: log `[TITLE_EXCLUSION]` y línea en la salida que muestra `jobs:run-all`).
  Al cambiar el título de una oferta existente, `updating` recalcula su marca. Alta manual (`POST /job-offers`) con título
  excluido → 422 con el patrón.
- Lista nueva = solo ofertas NUEVAS al instante; las existentes se re-marcan con `job-offers:apply-title-exclusions`
  (en `RunAllJobs.php` antes de los `ranking:refresh-*`) o con "Excluir de los indicadores". La pantalla avisa si la lista
  cambió después de la última aplicación (`Cache` `job_title_exclusions:list_changed_at`). Borrar un patrón no desmarca
  sus ofertas hasta re-aplicar.
- **Colas**: ninguna nueva; todo en la cola por defecto. Cada Job trabaja ≤ 60 s y se re-encola (`JobOfferProcessJob`,
  `slice_seconds`) porque la cola `database` tiene `retry_after = 90` (con dos workers, un Job de más de 90 s se
  ejecutaría dos veces). Los `ranking:refresh-*` desde la interfaz van **un Job por indicador y semestre**
  (`RefreshRankingsChainJob`, 18 pasos): el completo de Tecnologías tarda ~110-150 s en local. El más largo medido:
  Tecnologías 2026-s1, 54 s. En el análisis, una fase pesada solo empieza si quedan 30 s del tramo (impacto de
  Tecnologías: 45 s tras unir sus dos consultas con `WITH ROLLUP`).
- `job_offer_processes` registra cada proceso (quién, cuándo, cuántas, progreso, resultado). Procesos que tocan la tabla
  completa (aplicar, analizar, eliminar, restaurar) de a uno; un proceso sin avance en 15 min se considera caído.
- "Analizar basura" guarda sus candidatos en `job_title_exclusion_candidates` (solo los del último análisis) y calcula el
  impacto por indicador con la fórmula del ranking: **verificado igual al recálculo real** (vacantes y top 10 de los tres
  indicadores en 2026-s2). "Eliminar definitivamente" exige escribir ELIMINAR, usa SOLO el último análisis terminado,
  respalda cada fila (JSON) en `job_offer_deletion_backups` antes de borrar (tablas con `job_offer_id` descubiertas en
  `information_schema`), y se revierte con "Restaurar" o `job-offers:restore-deleted` (INSERT IGNORE; huella idéntica
  verificada). El rollback SQL conserva `job_offer_deletion_backups` si tiene filas.
- "Sugerir con IA": la misma integración que "Detectar nuevos lenguajes con IA" (OpenAI `gpt-4.1-mini`, JSON). Envía la
  lista, los 250 títulos válidos más frecuentes + 150 al azar del resto y hasta 120 excluidos con palabra TI (para
  proponer excepciones). Cada sugerencia muestra ofertas afectadas, coincidencias, "con palabra TI" y ejemplos; se
  aprueban una a una o todas (origen `ai`, activas) o se descartan. Los títulos se recorren con una consulta NO
  bufferizada (`eachTitle`): con un arreglo de 200 000 títulos el worker superaba los 128 MB (incidente en la prueba).
- Export: antes corría **en la petición** (Maatwebsite `FromCollection`, `limit(4000)`, `memory_limit -1`) y además, sin
  caché de rutas, `GET /job-offers/export-excel` caía en `show('export-excel')` (404) porque `/job-offers/{id}` se
  registraba antes. Ahora: `POST` encola `ExportJobOffersJob` (keyset por id, hoja XML por partes con
  `StreamingXlsxWriter::sheetStart/rowXml/package`), mismos filtros que el listado (`JobOfferFilters`), tope 1 048 575
  filas, celdas recortadas a 32 767, columna extra "Excluida por título (patrón)", archivo 3 días en
  `storage/app/job_offer_exports/`. 2026-s2 completo: 93 872 filas, 25,8 MB, 21 s. Las rutas `{id}` llevan `whereNumber`.
- Filtros del listado: año + semestre con los rangos del script (`[año-01-01, año-07-01)`, `[año-07-01, año+1-01-01)`;
  solo año = año completo), "Excluidas por título" (todas / válidas / excluidas), y las fechas pasan de `whereDate()` a
  rangos semiabiertos (usan el índice). **6 índices nuevos para los combos** (`company`, `city`, `modality`, `job_type`,
  `remote_type`, `workload`): cada `SELECT DISTINCT` recorría la tabla (1,7-2,9 s); la página pasa de ~11 s a ~2 s.
- Resultado en local (2026-s2): 10 338 de 93 872 ofertas excluidas (11,0 %); total 59 512 de 403 674 (14,7 %). Vacantes
  analizadas 2026-s2: Lenguajes 9 367 → 9 177, Tecnologías 7 921 → 7 600, Certificaciones 81 → 70. Fotos doradas
  (`storage/app/foto_dorada/exclusion_titulos_antes_2026-11-23/`): toda diferencia de Lenguajes y Tecnologías (ranking,
  meta y 36 479 filas de evolución) se explica exactamente por las ofertas excluidas; sin marcas, 0 diferencias.
- Falsos positivos vistos en la revisión (sin tocar la semilla, para que lo decida el usuario): `tutor\b` atrapa
  "Kotlin Developer for AI Tutor"; `\bsales?\b` atrapa "Technical Architect (Pre-Sales)" y "Sales Engineer" (el script lo
  excluye a propósito). Falsos negativos: "Dispensing Optician", "Lettings Negotiator", "Media-Buyer", "Line Setter".
  La IA propuso, entre otras, `trainee` (5 087 de 8 171 coincidencias con palabra TI: no aprobar) y excepciones como
  `clinical data` y `salesforce`. En local las dos aprobadas en la prueba (`caretaker`, `clinical data`) se borraron con
  el ciclo de rollback del SQL.

Bloque 8 (criterio común en TODOS los indicadores de análisis, 2026-11-24):
- **Criterio único: `App\Services\Indicators\IndicatorScope`.** Un indicador de análisis (demanda, distribución,
  tendencias, totales que ve el usuario) ignora: a) las ofertas excluidas por título (`title_exclusion_id`); b) las
  asociaciones oferta–entidad excluidas por el detector (`entity_association_exclusions` vigentes); c) las asociaciones a
  entidades inactivas (`market_entities.is_active`). b) y c) solo donde se cuentan lenguajes, tecnologías, metodologías
  o certificaciones. Piezas: `offers()`/`offersSql()`, `associations()`/`associationsSql()`, `countSql()` (conteo en un
  GROUP BY de tabla completa), `activeIdSet()`/`excludedPairSet()` (filtro en memoria para procesos por tramos) y
  `JobOffer::scopeForIndicators()`. `EntityRankingService` delega en él (`activeIdsSql`, `exclusionSql`,
  `titleExclusionSql`): **fotos doradas de Lenguajes y Tecnologías, 0 diferencias** (antes y después de todo el bloque).
- **Vistas operativas sin filtro** (muestran lo recolectado): módulo job-offers (ya tiene "Excluidas por título"), estado
  de fuentes (`/sources`), tarjetas de `/api/job-stats` (totales de hoy y por fuente: dudoso; se trató como recolección),
  scraping y logs. Verificado: las tres siguen mostrando las 403 881 ofertas.
- **Datos Generales** (modal de los rankings, Empresas, Modalidad, Geo, Seniority) es un total mostrado al usuario →
  filtra los conteos (total, nuevas del mes, del semestre, por fuente); las fechas de recolección no se filtran.
- **Una oferta llega a una carrera por las tecnologías/lenguajes/metodologías de sus cursos** (Seniority por carrera,
  evolución por carrera, Geo, PE, CCTC): por eso esos indicadores aplican también b) y c). El detector excluye 1,48 M de
  2,16 M asociaciones de tecnologías: estos números bajan mucho (p. ej. Seniority por carrera 52 761 → 1 787 en 2026-s2).
  Es el mismo criterio que ya usaba el Ranking de Tecnologías.
- **Cachés**: la versión `indicators:data_version` (`IndicatorScope::bumpCacheVersion`) forma parte de las claves de
  Datos Generales, Geo y la demanda curricular; la incrementan `job-offers:apply-title-exclusions` (consola y botón),
  `entities:exclude-associations`, `entities:exclusions --enable/--disable` y eliminar/restaurar ofertas.
- **Rendimiento** (local; MySQL con `innodb_buffer_pool_size` = 128 MB y `entity_association_exclusions` = 415 MB, así que
  cada NOT EXISTS al azar va a disco): donde el filtro de asociaciones multiplicaba el tiempo se cambió la forma de la
  consulta, verificando siempre que **sin filtros** da exactamente lo mismo que antes:
  - Seniority por carrera y evolución por carrera: EXISTS por (carrera, oferta) en vez de unir y contar DISTINCT.
    `careers:backfill-all` agrega una vez por semestre y suma cada tramo en PHP: 515 s → 89 s (1 036 filas idénticas).
  - Geo, demanda por carrera: pares (oferta, tecnología) válidos materializados con DISTINCT antes del cruce (226 s → 18 s).
  - `jobs:build-alignment`: por tramos de `job_offer_id`, filtra pares antes del cruce con cursos (350 s → 250 s).
  - **Alineamiento PE y CCTC: `CurricularDemand`**, una pasada por año por tramos con las exclusiones en memoria, que da
    vacantes por carrera (año y semestre), entidades con demanda y ofertas por curso. Las páginas leen el precálculo
    (`indicators:curricular-demand`, 26 s y 102 MB); antes, en frío, CCTC 91 s y cursos de PE 113 s (> 30 s de
    `max_execution_time` de la web). Respuestas idénticas al cálculo directo (con y sin filtros).
  - `pe:recalculate`: el conteo por competencia se hace una vez por proceso en PHP (> 10 min → 25 s las 9 carreras).
  - Índices nuevos: `idx_jo_source_created_excl`, `idx_jo_created_excl`; e `idx_jo_title_excl` queda **INVISIBLE** (no
    se borra): para `IS NULL` (85 % de las filas) el optimizador la elegía en vez del rango por fecha y Empresas tardaba
    el doble. Migración `2026_11_24_000001` = `ofertas_exclusion/03_indices_indicadores.sql` (reversión `04`).
- **RunAllJobs** (después de `job-offers:apply-title-exclusions`): `indicators:curricular-demand` (26 s),
  `seniority:backfill-all` (4 s), `companies:backfill-all` (90 s) y `careers:backfill-all` (89 s) del año: todos
  < 5 min y < 512 MB. **No entran**: `jobs:build-alignment` (250 s; lo que filtra solo cambia con
  `entities:exclude-associations`, que tampoco está en RunAllJobs; tiene su botón "reconstruir") y `pe:recalculate`
  (pide la carrera; lo ejecuta el botón "Actualizar" de PE). El botón "Excluir de los indicadores" encola en `default`
  `indicators:curricular-demand` y `seniority:backfill-all` (≤ 30 s); Empresas y Carreras (~90 s, por encima del
  `retry_after` de 90 s) quedan para `jobs:run-all`.
- Resultados 2026-s2 en local (salvo que se indique) y tiempos (`docs/produccion/herramientas/medir_indicadores.php`,
  un proceso por medición; "→" = sin filtros → solo asociaciones → criterio completo):

| Indicador | Filtro | Cuánto deja de contar | Tiempo y memoria |
|---|---|---|---|
| Datos Generales | título | total 59 512; semestre 10 735 (por alta) / 10 338 (por publicación); nuevas del mes 1 097 | caché 1 h; cálculo 1,3 s → 0,7 s, 40 MB |
| Empresas (ranking, ofertas de la empresa) | título | vacantes 89 305 → 79 375 (−9 930); empresas 17 545 → 16 379 | en vivo 6,0 s → 6,2 s, 52 MB |
| Empresas (evolución) | título | corte oct-2026: internacional −9 299, nacional −10 | companies:backfill-all 2026: 100,7 s → 89,9 s, 44 MB |
| Modalidad laboral | título | total 19 637 → 17 671 (−1 966): remoto −1 317, híbrido −586, presencial −63 | en vivo 3,5 s → 3,4 s, 44 MB |
| Seniority (distribución, Datos Generales propio) | título | vacantes 20 108 → 18 603 (−1 505); modalidad 98 685 → 87 950 (−10 735) | en vivo 20,6 s → 21,5 s, 44 MB |
| Seniority por carrera | título + detector + inactivas | 52 761 → 1 879 por asociaciones (−50 882) → 1 787 por título (−92) | consulta única con EXISTS (antes 9 consultas); incluido arriba |
| Seniority (evolución) | título | corte oct-2026: −1 505 | seniority:backfill-all 2026: 4,5 s → 4,1 s, 44 MB |
| Ranking de carreras | título | 2025-s2: 20 367 → 20 255 (−112); 2026-s2 sin datos de posiciones | en vivo 0,67 s → 0,36 s, 44 MB |
| Carreras (evolución) | título (mercado) + detector + inactivas (por carrera) | corte oct-2026: mercado 86 518 → 81 460 (−5 058); suma por carrera 412 517 → 212 206 por asociaciones → 211 901 por título | careers:backfill-all 2026: 515,5 s → 89,1 s, 46 MB (agregación por semestre; sin filtros 31,4 s e idéntico) |
| Demanda geográfica: demanda por carrera | título + detector + inactivas | 223 896 → 7 963 por asociaciones → 7 573 por título (−390) | en vivo (página) 19,7 s → 18,5 s, 48 MB (pares válidos materializados; el cruce directo tardaba 226 s) |
| Demanda geográfica: ciudades | título (al leer) + detector + inactivas (en job_offer_alignment) | filas oferta×carrera 150 313 → 130 439 por título; ciudades 1 745 → 1 581 | incluido arriba |
| Demanda geográfica: mapa de calor | título | ofertas 91 440 → 81 424 (−10 016); puntos 2 897 → 2 695 | 1,9 s, igual |
| job_offer_alignment | detector + inactivas | tecnología 475 207 → 32 838 filas; lenguaje 342 485 → 157 843; metodología 187 323 → 187 169 | jobs:build-alignment --truncate: 153,8 s sin filtro → 350,6 s con filtro → 250,0 s por tramos, 44 MB |
| Alineamiento PE: vacantes analizadas (carrera 1, 2026) | título + detector + inactivas | 53 642 → 24 560 por asociaciones → 21 858 por título (−2 702) | en vivo 3,6 s → 0,0 s (lee el precálculo); antes de este cambio HTTP 500 con >65 535 ofertas |
| Alineamiento PE: cursos de una competencia | título + detector + inactivas | respuestas idénticas al cálculo directo | en vivo 5,5 s → 0,0 s (lee el precálculo) |
| Alineamiento PE (pe_alignment_competency_results) | título + detector + inactivas | suma job_count 3 296 096 → 1 178 135; 24 de 77 competencias cambian de nivel | pe:recalculate 9 carreras: >10 min → 24,6 s, 140 MB (sin filtros, idéntico al cálculo anterior) |
| CCTC: vacantes analizadas (carrera 1, 2026-s2) | título + detector + inactivas | 28 823 → 12 729 por asociaciones → 10 977 por título (−1 752) | página 7,3 s → 0,1 s (lee el precálculo); en frío 23-25 s, 102 MB |
| CCTC: demanda activa por curso / por competencia | título + detector + inactivas | respuestas idénticas al cálculo directo (s1, s2, competencias) | incluido arriba |
| CCTC: ofertas recientes y brechas del curso | título + detector + inactivas (brechas: solo entidades del curso) | — | 4,7 s y 12,9 s en vivo |
| Precálculo curricular (indicators:curricular-demand) | título + detector + inactivas | una pasada por año para PE y CCTC | 26,1 s, 102 MB (sin filtros 28,6 s) |
| Modales de ofertas de los rankings (histórico de la entidad) | título + detector + inactivas | lenguaje #179: 16 538 → 5 506 → 5 446; tecnología #3888: 4 223 → 2 344 → 2 342; certificación #3907: 34 → 33 | 1,5 s → 1,8 s, 44 MB |
| Tendencias tecnológicas (detalle y ofertas) | título | tendencia #109: 2 981 → 2 923 | incluido arriba |
| Demanda por ciudad (mapa IA y su export, 2026) | título | total 171 859 → 153 608 (−18 251); puntos 5 239 → 4 877 | 7,4 s → 6,5 s, 58 MB |

Bloque 9 (los demás indicadores: solo exclusión por título, menciones y precálculo, 2026-11-25; ver
`docs/produccion/indicadores_optimizacion/README.md`):
- **Criterio final**: en todos los indicadores que no son los tres rankings, SOLO la exclusión por título
  (`IndicatorScope::offers`). Las asociaciones oferta–entidad se usan completas: sin `entity_association_exclusions`
  ni `market_entities.is_active` (eso queda solo en los rankings, su evolución y sus modales, sin cambios: fotos
  doradas de Lenguajes y Tecnologías con 0 diferencias). Vistas operativas sin filtro (siguen 403 881 ofertas).
- **Menciones** (criterio confirmado por la usuaria) donde se llega a una carrera por sus tecnologías: una oferta suma
  1 por cada tecnología de los cursos de la carrera (una tecnología en varios cursos de la misma carrera cuenta una
  vez). Cómo contaba cada uno antes → ahora:
  - Seniority por carrera: ofertas únicas → menciones. % de nivel = menciones del nivel ÷ menciones de la carrera
    (cada mención lleva el seniority de su oferta: una oferta con 5 tecnologías de la carrera pesa 5).
  - Evolución por carrera: ofertas únicas → menciones; % = parte de las menciones del tramo (las carreras suman 100);
    el total sigue siendo de ofertas del mercado.
  - Geo, demanda por carrera: ofertas únicas → menciones (solo tecnologías, como antes).
  - Geo, ranking de ciudades: filas oferta × carrera × fuente de `job_offer_alignment` (ni ofertas ni menciones) →
    menciones (`job_offer_alignment.mentions`: tecnologías, lenguajes y metodologías de los cursos de la carrera, las
    mismas fuentes que ya usaba el alineamiento).
  - Siguen contando OFERTAS (decisión: no llegan a una carrera por tecnologías o son totales "vacantes"): Seniority
    (vacantes y distribución), Ranking de carreras (puestos técnicos), Empresas, Modalidad, Datos Generales, mapa de
    calor, Demanda por ciudad, Tendencias, y Alineamiento PE / CCTC (vacantes de la carrera, demanda de cursos y
    competencias: son puntajes de alineamiento curricular con umbrales y cuartiles propios).
  - Etiquetas: "menciones" en Seniority por carrera (gráfico, totales y metodología, que además decía "tech positions"
    por error), modal y export de evolución por carrera, y Geo (KPI, insignia, tabla, metodología).
- **Precálculo**: tablas `indicator_facts` (filas agregadas por indicador, año, semestre y dimensiones de la página) e
  `indicator_fact_runs` (último cálculo, filas, ms y MB). Cada indicador tiene una clase en
  `app/Services/Indicators/Facts/` con la consulta base, el precálculo y la lectura (precalculado o, si falta el periodo
  o se pide algo no precalculado, en vivo con la MISMA consulta). Filtros con pocas filas se aplican al leer. Semestres
  precalculados: 2024-s1 a 2026-s2 (Demanda por ciudad: años 2024-2026). Las páginas muestran la última actualización
  (hora de Perú). Equivalencia comprobada con `docs/produccion/herramientas/verificar_precalculo.php` (vivo vs
  precalculado, JSON idéntico) y `verificar_demanda_curricular.php` (precálculo vs SQL directo).
- Determinismo (necesario para que vivo y precalculado sean idénticos): de cada grupo "Lima"/"LIMA" (la intercalación no
  distingue mayúsculas ni tildes) se muestra la menor grafía por bytes; los rankings desempatan por nombre o id; las
  coordenadas promedio se redondean a 6 decimales (Demanda por ciudad: en millonésimas enteras y DECIMAL, porque en
  coma flotante variaba el 6.º decimal).
- **Pasos < 60 s** (`IndicatorRefresher`, `RefreshIndicatorsJob` en la cola `default`): alineamiento por tramos de
  25 000 ofertas; Geo por semestre y parte (carreras, ciudades, mapa); demanda curricular en 4 partes + suma + entidades
  por fuente; `pe:recalculate` por carrera (lee el conteo por competencia de la demanda curricular: 1-6 s, antes 64 s);
  `companies:backfill-all --month`; `careers:backfill-all --semester` (suma `job_offer_alignment.mentions`: 14-15 s,
  antes 151-230 s, 1 036 filas idénticas). `indicators:refresh-all` los ejecuta en un proceso (al final de
  `RunAllJobs.php`, después de `job-offers:apply-title-exclusions` y de los `ranking:refresh-*`, y a las 07:00 por
  `routes/console.php` con `withoutOverlapping`); `--queue` los encola. Botones: "Recalcular seniority" encola
  Seniority; "Reconstruir alineamiento" encola alineamiento + Geo; "Actualizar" de PE encola la carrera (antes corría en
  la petición, ~25 s); "Excluir de los indicadores" encola todos menos el alineamiento.
- Optimizaciones de consultas en vivo: ofertas de una empresa por las grafías guardadas (índice de `company`); ofertas
  recientes de CCTC en una consulta (antes ids en PHP + whereIn, que con asociaciones completas pasa de 65 535
  parámetros); brechas de CCTC desde un conjunto precalculado (4,1 s → 62 ms). Índices nuevos para autocompletados de
  filtros: `idx_jo_region_country`, `idx_jo_country_city`.
- **Migraciones** (producción: `migrate` con `--path` y `--force`; nunca sin `--path`): `2026_11_25_000001` (tablas
  resumen), `000002` (`job_offer_alignment.mentions`, INSTANT), `000003` (índices de filtros, INPLACE/LOCK=NONE).
  Idempotentes; SQL equivalente en `indicadores_optimizacion/01, 02, 04` y reversión `03`.
- Local: MySQL con `innodb_buffer_pool_size` = 128 MB (≈ 9 % de las lecturas van a disco): los tiempos varían mucho
  entre corridas; producción debería ser más rápida con un buffer pool adecuado.
- Resultados en local (2026-s2 salvo que se indique; "sin filtros" = sin ninguna exclusión, "título" = criterio nuevo;
  carga = página leyendo el precálculo, máximo de los casos verificados):

| Indicador | Carga antes → después | Sin filtros | Con título | Diferencia | Vivo = precalculado |
|---|---|---|---|---|---|
| Datos Generales (total / semestre) | 1,3 s → caché (0,7 s en frío) | 403 881 / 98 685 | 344 369 / 87 950 | −59 512 / −10 735 | — |
| Seniority (vacantes) | 20,6 s → 19 ms | 20 108 | 18 603 | −1 505 | 38 + 18 casos iguales |
| Seniority por carrera (menciones) | 16 s → 7 ms | — | Desarrollo de Software 85 391; Arquitectura de Datos 53 428 | — | ídem |
| Geo: página (demanda por carrera y ciudades, menciones) | 19,7 s → 0,52 s | — | 2 441 290 menciones por carrera | — | 21 casos iguales |
| Geo: mapa de calor (ofertas) | 1,9-6,8 s → 69 ms | 91 440 | 81 424 | −10 016 | ídem |
| Empresas (vacantes) | 6,0-10,7 s → 0,93 s (mediana 0,25) | 89 305 | 79 375 | −9 930 | 36 casos iguales |
| Empresas: ofertas de una empresa | 4,1 s → 0,33 s | — | — | — | ídem |
| Modalidad (total) | 3,4-17 s → 0,23 s | 19 637 | 17 671 | −1 966 | 24 casos iguales |
| Ranking de carreras (2025-s2) | 1,3-4,7 s → 80 ms | 20 367 | 20 255 | −112 | 8 casos iguales |
| Demanda por ciudad (2026) | 7,4-21 s → 0,49 s | 171 859 | 153 608 | −18 251 | 9 casos iguales |
| Alineamiento PE (carrera 1, 2026) | 3,6 s → 78 ms | 53 642 | 47 891 | −5 751 | 31 de 31 vs SQL directo; tabla PE idéntica |
| CCTC (carrera 1, 2026-s2) | 7,3 s → 0,34 s | 28 823 | 25 133 | −3 690 | ídem |
| CCTC: ofertas recientes / brechas | 4,7 s / 4,1-12,9 s → 46 ms / 62 ms | — | — | — | — |
| Tendencias (#109) | 0,23 s → 0,03-0,09 s | 2 981 | 2 923 | −58 | — |
| Evolución por carrera (menciones) | lee tabla (< 0,1 s) | — | DS al corte de octubre: 277 084 | — | 1 036 filas = cruce directo |

- **Menciones de ofertas con muchas tecnologías** (Geo, demanda por carrera, 2026-s2): 9 984 ofertas con más de 20
  tecnologías aportan 2 250 513 de las 2 441 290 menciones (92 %); las otras 28 381 ofertas, 190 777. Seniority por
  carrera con menciones: Desarrollo de Software junior 5,6 % / mid 1,1 % / senior 93,3 % (en ofertas únicas
  8,8 / 2,8 / 88,4); Arquitectura de Datos 5,8 / 1,0 / 93,3 (ofertas únicas 7,4 / 2,5 / 90,1).
- **indicators:refresh-all** en local: primera corrida completa 98 pasos en 1 452 s (24 min), pico 98 MB (alineamiento
  971 s con borrar y reinsertar; luego se optimizó). Con las optimizaciones: alineamiento sin cambios 283 s (tramo
  máximo ~15 s); Seniority 46 s; Geo ~100 s; curricular ~60 s; PE ~10 s; evoluciones ~150 s; resto ~60 s. Primera
  corrida tras la migración (`mentions` = 1 en todas las filas: hay que reescribir el millón de filas del alineamiento):
  ~36 min solo el alineamiento en local (tramos de hasta 220 s) → hacerla por consola, no desde un botón.

Bloque 10 (clasificación con IA de ofertas y tendencias, desde 2026-11-25; ver `docs/produccion/clasificacion_ia/`):
- Decisiones de la usuaria (resumen): histórico y dudosas sin Excel (Batch API + segunda pasada con la descripción +
  revisión manual); clave de título sin paréntesis ni "(m/w/d)"; lo no TI se guarda marcado; dudosas y pendientes cuentan;
  casos frontera (no TI: Sales Engineer, Technical Account Manager, Customer Success, diseño de contenido de videojuegos
  sin programación; TI: técnicos de campo de telecomunicaciones, instructores de TI, formadores de SAP; dudosa: Product
  Manager y Business Analyst genéricos); gpt-search = ruido por regla; tendencias: relevante si la entidad es el tema
  principal, categoría inmediata = dudosa; filtro de tendencias en los rankings solo tras mostrar su efecto; guardar el
  extracto de Tavily; gpt-4.1-mini; LinkedIn 2024 al final; títulos genéricos una por una; UN SOLO ESTADO por oferta y
  por tendencia que leen los indicadores; sin Jobs ni colas (comandos de consola en jobs:run-all).
- Fase 0 (sin consulta): prompts v2 en `database/data/ai_prompts/` (fuente de la versión 1 de la base). Piloto 2 sobre
  los mismos 300 elementos dos veces (borrador A y final; 0,054 USD en total, ver `clasificacion_ia/README.md`).
  `TitleKey` (clave y títulos genéricos) entra en esta fase porque lo usa el piloto. Sin descripción no hay segunda
  pasada: genérico o dudoso → dudosa; `d = 1` con clase decidida → clase del título. Segunda pasada con gpt-4.1-mini
  (gpt-4.1 dio las mismas clases a 5-6 veces el costo).
- Fase 1 (migraciones `2026_11_25_000004-6`, idempotentes, `--path`):
  - `job_offers`: `ti_status` ENUM(pendiente, en_proceso, ti, no_ti, dudosa) NOT NULL DEFAULT pendiente, `ti_origin`
    ENUM(keyword, ia, manual), `title_key` CHAR(32) ascii, `ti_result_id`, `ti_batch_id` (INSTANT). Valores actuales:
    `title_exclusion_id` NOT NULL → no_ti / keyword (por tramos de 20 000 ids). Índices `idx_jo_pub_ti`,
    `idx_jo_created_ti`, `idx_jo_source_created_ti` (los mismos de antes con `ti_status` en lugar de
    `title_exclusion_id`), `idx_jo_ti_status_key`, `idx_jo_title_key`; los tres `*_excl` quedan INVISIBLES.
  - `entity_trends`: `relevance_status` ENUM(pendiente, en_proceso, relevante, ruido, dudosa), `relevance_origin`
    ENUM(regla, ia, manual), `ai_result_id`, `ai_batch_id`, `source_snippet` TEXT; índices `idx_et_relevance`,
    `idx_et_year_q_relevance`. Todo queda pendiente (las reglas las aplica `ai:classify`).
  - Tablas: `ai_prompts`, `ai_prompt_versions` (siembra los prompts v2 como versión 1 activa), `ai_title_classifications`
    (decisión VIGENTE por título; caché derivada: `--reclassify-version` borra las filas de esa versión, el historial
    queda en `ai_classification_results`), `ai_classification_results` (una fila por decisión: estado, categoría, motivo,
    confianza, versión, modelo, origen, pasada, lote, corrida, usuario), `ai_batches`, `ai_batch_requests` (índice corto
    de cada línea → elemento), `ai_runs` (cada corrida: procesados, heredados, por regla, llamadas, tokens, costo,
    errores), `ai_prompt_tests`, `ai_classification_settings` (fila única: interruptor, filtro de tendencias apagado,
    corte histórico/nuevo = MAX(id) al migrar, fecha del `--submit`).
- Fase 2 (clasificador y comandos; `app/Services/AiClassification/`, `config/ai_classification.php`):
  - **Corte histórico / nuevo**: `ai:classify` (en jobs:run-all, llamadas directas) solo toma ids posteriores al corte;
    el histórico lo toma `ai:classify-history` (Batch API). Así jobs:run-all nunca clasifica el histórico en directo.
    Tope de `ai:classify`: 5 000 elementos por tipo y corrida (`sync_max_items`).
  - Ofertas: clave → herencia por SQL (título decidido ti/no_ti sin d = 1, o sin descripción ni paréntesis) → pasada por
    título (50 títulos por llamada, hasta 3 empresas) → herencia → pasada por oferta (25 por llamada, descripción de
    hasta 2 000 caracteres: funciones, descripción o requisitos). Genéricos sin descripción ni paréntesis → dudosa sin
    llamada (una fila de historial por corrida, `pass = sin_descripcion`). Los títulos con ofertas en un lote en curso
    se esperan (no se envían dos veces).
  - Al aplicar, `ti_origin IS NULL` (y `relevance_origin IS NULL`): nunca se pisa manual ni keyword.
  - Tendencias: reglas sin IA (gpt-search y gpt-*-gap; URL de cursos, perfiles, empleo, portadas, sitemaps) → IA (50 por
    llamada). Una "dudosa" de la IA con categoría distinta de `categoria` se guarda como ruido (decisión 8).
  - Batch API: `--submit` (operador, una vez) marca lo enviado en_proceso con el id del lote; `--collect` (jobs:run-all)
    aplica, devuelve a pendiente lo que no volvió y, si ya hubo `--submit`, envía lo que falte (segunda pasada incluida)
    con un tope de 3 lotes en curso (`--max-in-flight`, por el límite de tokens en cola de la cuenta) y 2 000 peticiones
    por lote. LinkedIn se envía cuando no queda histórico sin LinkedIn pendiente o en proceso.
  - Keywords y estado: `job-offers:apply-title-exclusions` escribe no_ti / keyword (si la keyword deja de aplicar,
    vuelve a pendiente; manual nunca se toca; una keyword nueva gana sobre una decisión de la IA). Restaurar ofertas
    eliminadas recupera no_ti / keyword. `JobOffer::creating`: clave de título y herencia (no TI se guarda marcado);
    `updating` con título nuevo: keyword o vuelve a pendiente.
  - Interruptor de emergencia = sin llamadas a la IA (las reglas y la herencia siguen). No apaga el filtro de los
    indicadores: estos solo leen el estado (decisión 14).
  - `trends:discover-languages/-technologies/-methodologies` RETIRADOS (sin `--legacy` no hacen nada) y quitados de
    jobs:run-all: pedían a GPT tendencias sin búsqueda web. **No descubrían entidades**: el alta de entidades nuevas está
    en `*:discover-gaps` (`technologies/languages/certifications:discover-gaps`), que no cambia ni estaba en jobs:run-all.
  - Tavily guarda `source_snippet` (extracto de hasta 1 000 caracteres) en los tres comandos.
  - "Sugerir con IA" de la exclusión por título ya propone excepciones con aprobación manual (decisión 5): no se tocó
    (sigue el timeout anotado en el análisis).
- Fase 3: `IndicatorScope::offers*/countSql` leen `ti_status <> 'no_ti'` (con `title_exclusion_id` si la columna no
  existe). `IndicatorScope::trends*` (filtro de reportes en ruido) en la consulta de reportes de `EntityRankingService`
  y en los listados de reportes de los modales de los tres rankings; solo actúa con `trends_filter_enabled = 1`
  (apagado). El efecto se mide con `docs/produccion/herramientas/efecto_filtro_tendencias.php`.
- Fases 4 y 5: módulo `/ai-classification` (menú Datos, solo administradores; `AiClassificationController`,
  `ModuleService`): resumen, prompts y versiones (diferencias por línea, activar, volver a una versión), probar versión
  (queda pendiente; la ejecutan `ai:classify` o `ai:prompt-test`), revisión manual (ofertas agrupadas por título con
  ejemplos y descripción; botón por grupo y por oferta; tendencias con enlace). Una decisión manual por grupo en un título
  específico aplica a todas sus ofertas que no son de keyword y queda como decisión del título (la heredan las nuevas);
  en un título genérico, solo a las ofertas del grupo. Las de keyword no se revisan aquí (se corrigen con excepciones).
  job-offers: insignia, filtro "Clasificación TI", enlace y dos columnas en el export. Entity Trends: insignia, filtro
  y enlace.
- Verificación del estado único (local, 2026-11-25): migración 2 min 45 s (job_offers tiene FULLTEXT: MySQL no admite
  INSTANT y reconstruye la tabla; bloquea escrituras); 59 512 ofertas → no_ti / keyword, 0 desajustes con
  `title_exclusion_id`; re-ejecutar las migraciones no cambia nada. Fotos doradas de los tres rankings
  (`storage/app/foto_dorada/clasificacion_ia_antes_2026-11-25/`): **0 diferencias**; huella de las 18 tablas que escribe
  `indicators:refresh-all` (`docs/produccion/herramientas/huella_indicadores.php`): **0 diferencias**.
- Fase 6 (prueba local):
  - `arbeitnow:technologies --pages=1`: 78 ofertas nuevas guardadas con `title_key` y pendientes; 14 descartadas por
    keyword (sin cambios, decisión 15). Tavily respondió "límite de pago excedido" (no se pudo probar el extracto en vivo);
    `searchtrend:discover-technologies --limit=3` no devolvió reportes. Para probar tendencias "nuevas" se movió el corte
    local 200 ids hacia atrás y luego se restauró (`ai_runs` lo registra).
  - `ai:classify --limit=100`: 81 s, 7 llamadas, 0,022 USD (incluida la prueba de versión pendiente, 0,008 USD). Ofertas:
    72 títulos enviados, 73 heredadas, 5 por descripción → 63 TI, 14 no TI, 1 dudosa. Error visto: "Data Analyst -
    Logistics" → no TI (corregido a mano en la prueba). Tendencias: 4 por regla, 100 con IA → 76 ruido, 23 relevantes,
    1 dudosa; "AI Agents Transform Enterprise Workflows" para RNN quedó relevante (corregido a mano).
  - Prueba de versión con un borrador que solo agrega una línea: concordancia 88 % → la IA no es determinista en los casos
    límite aun con temperatura 0; tenerlo en cuenta al comparar versiones (una concordancia de ~90 % es el piso).
  - Herencia al crear (en transacción revertida): un título ya no TI se guarda marcado; "(m/w/d)" comparte clave; un título
    genérico queda pendiente; una keyword sigue descartando. Revisión manual por HTTP (grupo, oferta, tendencia,
    interruptor) correcta; una oferta de keyword devuelve 422. `job-offers:apply-title-exclusions` deja 0 desajustes y no
    toca lo manual.
  - `ai:classify-history --dry-run` (con la base local): ofertas sin LinkedIn 278 862 pendientes → 118 415 títulos,
    3 293 por descripción, 4 895 genéricas sin descripción (→ revisión manual), ~3 250 de segunda pasada estimada:
    **4,78 USD**; tendencias 34 955 por regla y 56 692 a la IA: **2,21 USD**; LinkedIn 65 507 → 38 918 títulos:
    **1,45 USD**. Total **≈ 8,4 USD** con la Batch API (21 s, 2 631 + 1 134 + 821 peticiones).
  - Reglas aplicadas en local al histórico de tendencias (34 951; sin IA) para medir el efecto real del filtro
    (`clasificacion_ia/efecto_tendencias/`). Con el filtro apagado no cambia ningún indicador.
- Fase 7: `docs/produccion/clasificacion_ia/GLPI_CLASIFICACION_IA.md`.
- Pendientes de la clasificación con IA:
  - Enviar el histórico (`ai:classify-history --submit`) solo con la confirmación del costo; luego medir otra vez el efecto
    del filtro de tendencias (`efecto_filtro_tendencias.php 2026 s2 actual`) antes de activarlo.
  - El límite de tokens en cola de la Batch API depende del nivel de la cuenta de OpenAI: si los lotes fallan, bajar
    `--max-requests` / `--max-in-flight`.
  - La cuenta de Tavily está en su límite de pago: los comandos `trends:discover-*-tavily` fallan.
  - Decisión 15 (recomendación en el informe final): guardar marcadas las ofertas nuevas que coinciden con una keyword.
- **Simulación del despliegue con una copia de la base de producción (2026-11-26, base local `observatorio_3`, 418 451
  ofertas, buffer pool de 128 MB)**. Producción ya tenía `DESPLIEGUE_RANKINGS_PRODUCCION.sql` (las 9 verificaciones del
  final dan lo esperado) y la primera ejecución del detector (fecha de confianza 2026-11-23 15:42:35); le faltaban las 10
  migraciones de los dos GLPI. Resultado → **`docs/produccion/GLPI_CONSOLIDADO.md`** (reemplaza a los dos GLPI):
  - Migraciones juntas: 5 min 43 s, idempotentes (segunda vez 3 s). La del estado único corrió ANTES de aplicar las
    keywords y `job-offers:apply-title-exclusions` dejó igual el estado coherente (0 desajustes).
  - `entities:exclude-associations` repetido: 21 min y ningún cambio (252 729 / 1 569 786 / 13 827 vigentes) → en el
    consolidado solo se comprueba con `entities:exclusions`.
  - Exclusión por título: 60 752 de 418 451 (14,5 %); 65 s en seco y 3 min 13 s al aplicar.
  - Rankings: 19 s, 72 s, 23 s. Top 10 de 2026-s2 casi igual al que mostraba la copia (vecinos que se intercambian;
    Certificaciones: salen CDMP y CISM, entran ITIL 4 y CEH). Vacantes analizadas: Lenguajes 12 554 → 12 320,
    Tecnologías 9 993 → 9 590, Certificaciones 551 → 506.
  - `indicators:refresh-all`: la primera ejecución se cortó sin ningún mensaje (código 1) al empezar el paso 99
    (`companies:backfill-all 2026 --month=4`, que solo funciona: 84 s); la segunda terminó bien (114 pasos, 44,6 min,
    98 MB). No se encontró la causa (nada en el log). El consolidado indica repetirlo si no termina con "Listo".
  - `ai:classify` procesa 0 elementos justo después del despliegue (todo lo existente es histórico).
    `ai:classify-history --dry-run`: 5,00 + 2,33 + 1,45 = **≈ 8,8 USD**.
  - Diferencias con `observatorio_2`: 20 lenguajes activos y 220 reglas (no existen Perl, Ruby, VBA, Lua, COBOL ni F# como
    entidades en producción); Certificaciones lidera PMP (251 vacantes); el módulo de clasificación tarda 4-9 s en cargar
    (los `GROUP BY` del resumen sobre `job_offers` con 128 MB de buffer pool).
- **Rediseño del módulo para usuarios no técnicos (2026-11-26)**. Estilo de los rankings (cabecera teal, tarjetas, (i)
  de ayuda en cada número, estado y botón), lenguaje simple y todo lo técnico en "Detalles técnicos" (plegable, al final).
  Resumen con tarjetas (de TI / no TI / por revisar / pendientes, y lo mismo en tendencias), barra de avance, costo del
  mes y última clasificación en hora de Perú; prompts con explicación, botón "Editar", advertencia al guardar y activar,
  e historial simple; "Probar versión" como asistente de 3 pasos; revisión manual con tarjetas por título, botones
  grandes y contador. Rendimiento (tiempo de la aplicación, sin el servidor web local):
  - Módulo 4-9 s → 20-80 ms: migración `2026_11_26_000001_add_status_origin_indexes` (índices (ti_status, ti_origin) y
    (relevance_status, relevance_origin), 59 s en la copia) y conteos guardados en caché: la página usa el último conteo
    y, si quedó viejo (cambió la versión de los datos o pasaron 10 min), lo recalcula después de responder;
    `ai:classify` y `ai:classify-history` lo recalculan al terminar. Solo la primera carga con la caché vacía cuenta en
    la petición (1-16 s según el buffer pool).
  - Empleos con "No TI" 4,6 s → 80-470 ms: cada carga enviaba 1,6 MB de opciones de filtros (18 380 empresas, 2 885
    ciudades; página de 2,5 MB). Ahora salen de `/job-offers/filter-options` (caché de 30 min en el servidor y en el
    navegador) y la página pesa 39 KB.

Bloque 11 (histórico en STAGING local y cruce en producción, 2026-11-29; pasos en `docs/produccion/clasificacion_ia/STAGING.md`):
- Pedido de la usuaria: clasificar el histórico en la copia local de producción SIN modificar `job_offers` ni
  `entity_trends`, revisar los resultados y llevar a producción SOLO esos resultados (nunca se restaura `job_offers`
  ni la base desde local). Ejecución de corrido, detenida antes del `--submit` real.
- Migración `2026_11_29_000001_create_ai_staging_tables` (idempotente, `--path`): `ai_staging_title_results` (PK
  `title_key`), `ai_staging_offer_results` (PK `job_offer_id`, título exacto en `utf8mb4_bin`),
  `ai_staging_trend_results` (PK `entity_trend_id`, `market_entity_id`, `source_url`), `ai_staging_prompt_versions`
  (id local, cuerpo, md5, modelo, `was_active`, `production_version_id`), `ai_batches.staging` y
  `ai_classification_settings.staging_submitted_at`. Las tablas de resultados llevan `applied_at` (y las de ofertas y
  tendencias, `apply_status`), que escribe el cruce.
- `ai:classify-history --staging` (`--dry-run`, `--submit`, `--collect`, `--limit`, `--kind`, `--max-*`): mismo flujo
  que el modo normal (`StagingStore` + `BatchRunner` en modo staging). Decisiones tomadas sin consulta:
  - No se escribe nada en `job_offers` ni `entity_trends`, **tampoco `title_key`** (en la copia está vacío en las 418 451):
    la clave se calcula en memoria. Las empresas de la pasada por título (hasta 3, orden alfabético, como el
    `GROUP_CONCAT` del modo normal) se juntan al recorrer las ofertas.
  - No hay `en_proceso`: lo que está en un lote de staging en curso se lee de `ai_batch_requests` (no se envía dos veces).
    Los lotes llevan `ai_batches.staging = 1`; el `--collect` normal (jobs:run-all) los ignora y el de staging solo toca esos.
  - En local tampoco se escriben `ai_title_classifications` ni `ai_classification_results`: las decisiones viven solo en
    `ai_staging_*` (el historial con `run_id` se crea en producción al cruzar).
  - Reglas gratuitas en staging: tendencias (gpt-search, gpt-*-gap, URL de cursos, perfiles, empleo, portadas, sitemaps)
    y "título genérico sin descripción" (dudosa, origen regla, pasada 0). Las **keywords de ofertas no se copian**: ya
    están en `job_offers` de las dos bases (`no_ti / keyword`) y producción aplica las suyas con
    `job-offers:apply-title-exclusions`.
  - Segunda pasada: un título dudoso o con d = 1 manda sus ofertas con descripción a la pasada por oferta (pasada 2);
    los genéricos con descripción son pasada 1. LinkedIn espera a que al histórico sin LinkedIn no le quede nada por
    enviar ni en curso.
  - `--limit` en staging: considera las N pendientes más recientes de la base; en ofertas cuentan las ya decididas en
    staging (siguen pendientes en la base), en tendencias no (igual que en el modo normal). Solo para pruebas.
  - Memoria: las decisiones por título se guardan como enteros (estado + 4 si depende de la descripción) y las empresas
    como un texto por título; el plan completo (292 192 + 65 507 ofertas, 123 493 títulos) corre en 5 s con 128 MB
    (la primera versión, con arreglos, se quedaba sin memoria).
  - Al recoger, el comando calcula el efecto estimado (`StagingApplier::impact`) y lo guarda en caché para el módulo.
- **Prompt de ofertas corregido (sin consulta, solo en local)**: la versión activa (v1) no tenía la corrección de
  "Data Analyst - Logistics". Se creó `database/data/ai_prompts/ofertas_v3.txt` (v1 + regla 5: el área o sector del
  título no cambia la clase; un analista de datos o desarrollador de cualquier área es TI; ventas / marketing / RR. HH. /
  finanzas siguen no TI aunque el producto sea de tecnología), cargada como **versión 2** y activada en la base local.
  Prueba directa con 26 títulos, dos corridas por versión (0,01 USD): v1 38/44 (fallaba "Marketing Data Analyst",
  "Financial Data Analyst", "Analista de Datos - Recursos Humanos"), v2 44/44. Un primer borrador de la regla empeoró
  "Marketing Data Analyst" y se reescribió. La v2 viaja en `ai_staging_prompt_versions`.
- Módulo: pestaña **"Resultados en staging"** (solo lectura; `StagingReport`, `/ai-classification/staging` y
  `/staging/list`): totales de títulos, ofertas una por una y tendencias; efecto estimado de aplicar (el último que
  calculó la consola: recorrer 360 mil ofertas no cabe en una petición web); 5 ejemplos al azar de cada estado; listado
  con búsqueda, filtro por estado y orden por confianza (primero lo más dudoso); paquetes, costo y versiones de prompt.
- `ai:apply-staging` (`--dry-run`, `--kind`, `--chunk=5000`; `StagingApplier`). Decisiones sin consulta:
  - Versiones de prompt: se buscan por tipo + md5 del texto + modelo; si no existen se cargan como versión siguiente
    (`created_by = ai:apply-staging`) y la que estaba activa en local se **activa** (para que lo nuevo de cada día use el
    mismo prompt que el histórico). Nunca se duplican.
  - Orden: prompts → `fillTitleKeys` de las pendientes → títulos a `ai_title_classifications` (solo títulos sin decisión;
    una fila de historial por título con el `run_id` de la corrida) → ofertas individuales (id + título exacto binario +
    pendiente sin origen) → herencia `OfferClassifier::inherit` sobre TODAS las pendientes (también las que entraron
    después del respaldo) → tendencias (id + URL exacta binaria, NULL = NULL; reglas con una fila de historial por
    categoría y corrida, como `applyRules`).
  - La regla "genérico sin descripción" se aplica como en el modo normal: `ti_origin = ia`, `pass = sin_descripcion`
    (el ENUM de `ti_origin` no tiene "regla").
  - Idempotente por el estado de destino (solo `pendiente` sin origen) y por `ai_title_classifications`; por tramos de
    5 000 filas de staging con SQL de conjunto (memoria ~50 MB). Registra la corrida en `ai_runs` y, en cada fila de
    staging, `apply_status` (aplicada / no_coincide / ya_clasificada).
  - El efecto (`--dry-run`) se calcula en PHP recorriendo las pendientes, con las mismas condiciones que `inherit`.
  - Reversión documentada en `STAGING.md` (por `run_id` de la corrida).
- Exportación: `mysqldump --single-transaction --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4
  --skip-triggers` de las 4 tablas `ai_staging_*` (no se exporta `ai_prompt_versions`: importarla pisaría la de producción).
- GLPI consolidado: la migración de staging es la n.º 12 del paso 5; el paso 17 pasa a ser el cruce de staging
  (`STAGING.md`, sección c) y el envío directo queda como 17-bis para lo que siga pendiente.
- **Prueba del ciclo completo (2026-11-29, 0,009 USD)** con dos bases del mismo MySQL: `observatorio` como local y
  `observatorio_prod_prueba` como producción (misma estructura, tablas chicas, `entity_trends` completa y las 30 000
  ofertas más recientes; sin las tablas de staging y con el prompt de ofertas solo en v1):
  - Local: `--staging --submit --limit=60` → 3 lotes (48 títulos, 3 ofertas genéricas con descripción, 60 tendencias) y
    35 690 tendencias por regla; `--collect` (1 min) → 2 lotes más (60 tendencias; 50 títulos de LinkedIn) y 3 LinkedIn
    genéricas sin descripción por regla. Total: 98 títulos (51 TI, 43 no TI, 4 dudosas con d = 1), 6 ofertas
    individuales, 35 810 tendencias (45 relevantes, 35 765 ruido). **`CHECKSUM TABLE job_offers, entity_trends` igual
    antes y después.** Segunda pasada comprobada en seco (título dudoso con descripción → pasada por oferta).
  - Exportación: 7,8 MB, 0 s. "Producción": migración con `--path`, importación y escenarios: 2 ofertas nuevas
    (después del respaldo) con títulos decididos, 1 decisión manual, 1 título cambiado, 1 URL cambiada, 1 tendencia
    revisada a mano.
  - `ai:apply-staging --dry-run` (0,4 s): ofertas 231 TI / 9 no TI / 5 dudosas, 27 255 siguen pendientes; tendencias
    45 relevantes / 35 763 ruido, 59 702 pendientes; prompt v2 "se cargaría como versión 2; se activaría".
  - `ai:apply-staging` (10,7 s, 52 MB): **exactamente los mismos números**; las 2 nuevas heredaron (no TI y TI), la manual
    y la tendencia manual no cambiaron, el título y la URL cambiados quedaron pendientes (`no_coincide`), la v2 quedó
    activa como versión 2, 98 decisiones de título con su versión, ninguna oferta o tendencia sin fila de historial.
    Segunda ejecución: 0 cambios. `ai:classify-history --dry-run` considera solo las 27 255 pendientes (0 heredables).
  - La base `observatorio_prod_prueba` queda para inspección (se puede borrar). Los resultados de la prueba quedan en el
    staging local: se hicieron con los mismos prompts activos y forman parte del histórico.
- `ai:classify-history --staging --dry-run` (local, 5 s, prompt de ofertas v2): ofertas sin LinkedIn 292 192 pendientes
  → 123 493 títulos, 3 472 por descripción, 5 047 genéricas sin descripción, ~3 382 de segunda pasada estimada:
  **5,08 USD**; tendencias 59 701 a la IA (las 35 690 por regla ya están en staging): **2,32 USD**; LinkedIn 65 507 →
  38 863 títulos: **1,48 USD**. Total **≈ 8,88 USD**. Confirmado por la usuaria el 2026-11-29.
- **Revisión de las exclusiones por palabra clave (pedido de la usuaria, solo staging)**: `--keyword-review` manda los
  títulos de las ofertas `no_ti / keyword`, agrupados por clave, a la pasada por título con el mismo prompt. Resultado en
  `ai_staging_keyword_review` (migración `2026_11_29_000002`, **solo local**): no cambia ninguna oferta, `ai:apply-staging`
  no la usa y no se exporta. Sirve para decidir excepciones en "Exclusión por título". En la pestaña de staging, sección
  "Excluidas por palabra clave que parecen de TI" (palabra clave, motivo, ofertas por título, primero las de más
  ofertas). Estimado 1,01 USD (27 138 títulos de 60 752 ofertas) ≤ 2 USD → se envió con el histórico sin consultar.
  Va al final, después de LinkedIn; el `--collect` la continúa si existe un lote `keyword` o un `ai_runs` con
  `staging` y `keyword-review`.
- **Envío real (2026-11-29)**, decisiones sin consulta:
  - El primer `--submit` se quedó sin memoria (128 MB) al armar el JSONL: los comandos `ai:classify-history` y
    `ai:apply-staging` suben `memory_limit` a 512 MB. El lote 6 quedó `fallido` (nunca se subió, 0 USD) y su `ai_runs`, en error.
  - `--max-requests=500 --max-in-flight=3` (25 000 títulos por lote) para no pasar el límite de tokens en cola de la cuenta.
  - Recogida cada 3 min con `--staging --collect` hasta `Lotes de staging en curso: 0` (lotes 7 a 23; unas 5 h en total).
- **Resultado del histórico en staging** (prompt de ofertas v2, tendencias v1, gpt-4.1-mini):
  - Títulos: 158 815 (88 083 TI, 64 329 no TI, 6 403 dudosos; 8 978 dependen de la descripción).
  - Ofertas una por una: 18 436 (5 302 TI, 2 782 no TI, 2 172 dudosas por IA, 8 180 dudosas por regla "genérico sin descripción").
  - Tendencias: 95 511 (10 201 relevantes, 82 003 ruido —35 690 por regla y 46 313 por IA—, 3 307 dudosas).
  - `ai:apply-staging --dry-run` contra la copia local (4,5 s, 80 MB): de 357 699 ofertas pendientes, **224 754 TI,
    116 425 no TI, 16 520 dudosas, 0 siguen pendientes**; tendencias 10 201 / 82 003 / 3 307, 0 pendientes; 0 sin
    coincidencia. `job_offers` y `entity_trends` siguen intactos (todo `pendiente` salvo las 60 752 `no_ti / keyword`).
  - Revisión manual: 16 520 ofertas dudosas (6 168 heredadas de títulos dudosos, 2 172 por IA una por una, 8 180 por la
    regla) y 3 307 tendencias.
  - Keywords: de 27 138 títulos excluidos, la IA ve **1 313 de TI (2 260 ofertas)**, 288 dudosos (452) y 25 537 no TI
    (58 040). Patrones con más ofertas "TI": marketing (311), retail (227), clinical (193), manufactur (192), sales (171),
    warehouse (141), electrical engineer (115). Casi todos son títulos técnicos con un área en el nombre ("Manager,
    Business Intelligence - Retail", "Clinical Statistical Programmer", "Technical Account Manager", "Sales Engineer").
    Pendiente de la usuaria: decidir excepciones.
  - **Costo real: 9,50 USD** (títulos 5,57; ofertas una por una 0,61; tendencias 2,35; keywords 0,97). Estimado: 9,89.
- Siguiente: exportar las 4 tablas (STAGING.md a6; 272 764 filas) y el cruce del lunes (sección b).

Bloque 12 (nuevos indicadores: análisis, Computrabajo y fase 1 "Hallazgos por rol", 2026-11-30 / 2026-12-01; ver
`docs/produccion/nuevos_indicadores/`):
- **Análisis de factibilidad** (`ANALISIS.md`, commit 05e3e52) de tres indicadores: Hallazgos por rol, Requisitos y
  funciones, Indicios para una nueva carrera. Piloto de 300 ofertas con IA (0,12 USD).
  - El 68 % de las ofertas TI solo tiene título y el 3 % trae texto completo.
  - `functions` está vacía en el 100 % de la copia de producción y `description` en el 99,8 %.
  - Perú: 24 de 2 042 ofertas con texto.
  - El crecimiento solo es medible desde 2025-s2: las búsquedas por entidad cambian los volúmenes.
- **Decisiones de la usuaria (2026-12-01)**: `ANALISIS.md`, sección 11. Entre ellas:
  - catálogo de roles nuevo, con carrera principal y secundaria opcional;
  - requisitos solo de las ofertas con texto, con el denominador visible;
  - sin extractos de Adzuna y Jooble en la IA;
  - variación semestral hasta enero de 2027;
  - vínculo con las 77 competencias a nivel de catálogo;
  - sin proyección a 10 años;
  - dudosas fuera;
  - revisión del área usuaria en Excel;
  - histórico en staging local.
- **Computrabajo (prioridad)**: no guardaba descripción ni funciones, por tres causas:
  1. El detalle respondía 403 por el User-Agent corto.
  2. El selector `.description_offer .t_word_wrap` ya no existe.
  3. El detalle solo se pedía si el título no confirmaba la entidad.

  Corrección:
  - `ComputrabajoHelper::fetchDetail()` / `parseDetail()`: cabeceras de navegador, la estructura
    `div[div-link="oferta"]`, saltos de línea, la lista "Requerimientos" → `requirements`, `education_level`,
    `experience_level` y `skills`, y las funciones con `JobFunctions::fromDescription`.
  - Los 4 comandos diarios descargan el detalle de **toda oferta nueva**.
  - Se quitó el `scrapeJobDetail` muerto del comando de lenguajes.
  - Prueba `tests/Unit/ComputrabajoDetailTest.php` (fragmento real).
  - Comando `computrabajo:fill-details` para las ofertas ya guardadas: fuera de `jobs:run-all`, solo llena vacíos.

  Prueba en vivo: 6 de 6 ofertas con descripción y requerimientos, 5 con funciones. El detalle de una oferta solo sigue
  en línea 4 a 6 semanas: el histórico no se recupera. GLPI consolidado, paso 16-bis.
- **Fase 1, catálogo de roles** (`FASE1_ROLES.md`):
  - Migración `2026_12_01_000001_create_job_roles_tables` (idempotente, `--path`; 0,6 s): `job_roles` y
    `job_role_changes`. Si el catálogo está vacío carga `database/data/job_roles/catalogo_v1.json`: 93 roles (81 con
    carrera, 9 emergentes, 3 transversales). Cada rol trae carrera principal, secundaria, qué hace, ejemplos, por qué
    esa carrera (código de competencia) y los ids de `tech_positions` de origen.
  - Tipos de rol: `carrera`, `emergente` (sin carrera ISIL: "Oportunidad emergente") y `transversal` (instructor,
    practicante sin especialidad, redactor técnico; no cuentan como emergentes).
  - Ingeniería de Sistemas: gestión, arquitectura, servicios y soporte TI. Tecnologías de Información: producto,
    agilidad, UX e IoT (UX/UI no es emergente: TI3 y TI5).
  - Revisión: módulo "Clasificación con IA", pestaña "Catálogo de roles".
    - Excel con desplegables (tipo, carreras, estado), hoja de competencias y filas libres para roles nuevos.
    - "Cargar Excel revisado": vista previa de cambios, nuevos y errores por fila; "Aplicar" en una transacción, con
      historial (usuario, valor anterior).
    - "Rechazado" desactiva el rol, nunca lo borra.
    - Servicios `App\Services\JobRoles\{RoleCatalog, RoleCatalogExcel}`, `JobRoleCatalogController` y rutas
      `/ai-classification/roles*` (`permission:administrar`).
  - Comando `roles:catalog [--export | --import [--apply] | --estimate]`.
  - Validación sin tocar la base: 2 × 1 000 títulos, 0,10 USD.
    - Sin rol: 2 % de los principales y 4 % de la cola.
    - Revisión manual: ≈ 93 % correctas.
    - Estabilidad entre corridas: 88 %, con cambios entre roles vecinos; el indicador debe poder agruparse por familia.
    - Se agregaron "Ingeniero de Soluciones" y "Arquitecto de IA".
  - Borrador del prompt de asignación: `database/data/ai_prompts/roles_v1.txt` (título → rol + nivel; r = 0 con un
    nombre propuesto si ningún rol encaja).
  - **Costo estimado** (`roles:catalog --estimate`, prompt real): 89 925 títulos TI de 224 754 ofertas → **≈ 3,8 USD** el
    histórico con la Batch API (conservador; lo medido sugiere ≈ 3 USD) y **≈ 0,5 USD al mes**
    (≈ 6 300 títulos nuevos).
  - **Detenido aquí**: no se asignó ningún rol. Falta:
    1. la revisión del catálogo por el área usuaria;
    2. la confirmación del costo;
    3. las tablas de asignación y `roles:classify-history --staging` / `roles:classify` (en `jobs:run-all`);
    4. el precálculo en `indicators:refresh-all`;
    5. la página.
- GLPI consolidado: 13 migraciones (se suma `2026_12_01_000001`) y paso 16-bis (`computrabajo:fill-details` de los
  últimos 45 días).

Semestre por defecto en los indicadores (2026-12-01):
- **Antes**, sin parámetros:
  - Tecnologías, Lenguajes, Certificaciones, Nivel Profesional, Empresas, Demanda Ciudad, Modalidad y Alineación Cursos
    (CCTC) abrían en **2026 Ene – Jun**, con el año fijo en el código.
  - Tendencias Macro y Alineación Competencias (PE) abrían en el año actual, siempre en Ene – Jun.
  - Ranking de carreras abría en **2025 Jul – Dic** (fijo).
  - Solo el botón "Recalcular ranking" usaba el semestre actual.
  - Los selectores ofrecían los años fijos [2025, 2026] (Demanda Ciudad, [2024, 2025, 2026]): en 2027 no habrían
    mostrado el año nuevo.
- **Ahora**, una sola fuente: `App\Support\CurrentSemester` (hora de Perú: enero-junio = s1 "Ene – Jun", julio-diciembre =
  s2 "Jul – Dic").
  - `year($request)` / `period($request)` respetan un año o semestre válido de la petición y, si no, dan el actual.
    Reemplazaron las 63 lecturas con valor fijo de los 11 controladores de indicadores (páginas, modales, evolución y
    exportes) y el valor por defecto del recálculo de rankings.
  - Se comparte con el frontend como prop de Inertia `currentSemester` (`HandleInertiaRequests`). Lo leen
    `resources/js/lib/semester.ts` (`useCurrentSemester`, `yearOptions`; el cálculo de respaldo con `Intl` y
    America/Lima es el mismo), los encabezados de las 10 páginas con selector y los modales de evolución.
  - Los años del selector van desde el primero de cada página hasta el año actual.
  - Prueba `tests/Unit/CurrentSemesterTest.php`: bordes en hora de Perú, por ejemplo 2026-07-01 03:00 UTC = Ene – Jun.
- **Verificado en el navegador**: las 11 páginas abren en 2026 Jul – Dic sin parámetros. Con `?year=2025&period=s1`
  muestran ese periodo y lo mantienen en la URL. Sin errores de JavaScript.
- **Propuesta, no aplicada: inicio de semestre.** Ofertas no excluidas en los primeros días:

  | Semestre | Día 7 | Día 14 | Día 21 | Día 30 | Total |
  |---|---:|---:|---:|---:|---:|
  | 2025-s2 | 353 | 793 | 1 133 | 1 765 | 90 286 |
  | 2026-s1 | 2 025 | 4 805 | 7 545 | 13 431 | 96 286 |
  | 2026-s2 | 2 912 | 5 652 | 8 415 | 12 267 | 96 919 |

  Recomendación: si la página se abre **sin año ni semestre** y el semestre actual tiene **menos de 5 000 ofertas TI**
  (umbral leído de `indicator_facts`), abrir el semestre anterior, con un tope de 30 días: pasado el día 30 se abre
  siempre el actual. Mostrar un aviso del tipo "Mostrando Jul – Dic 2026: Ene – Jun 2027 aún tiene pocos datos (N
  ofertas)", con un botón para ver el semestre actual. Con los datos de 2026 la regla habría actuado unos 14 días.

### Hallazgos por rol: página preliminar y asignación del histórico lista (2026-12-02)

Detalle en `docs/produccion/nuevos_indicadores/FASE1_ROLES.md`, sección 7.

- **Página** `/dashboard/indicators/roles` (`RoleFindingsController`, `resources/js/pages/DashboardRoles/Index.tsx`),
  en el menú: Indicadores → **Roles y Competencias** → **Hallazgos por rol**. Sigue el mockup 01: tarjetas de roles
  por carrera ISIL, oportunidad emergente, transversales, filtro de carrera en la URL, semestre actual por defecto y
  fecha de actualización.
- **Datos preliminares** mientras el catálogo no esté aprobado: los 988 títulos de la validación
  (`database/data/job_roles/validacion_v2.json`), con el aviso "Datos preliminares: muestra de validación, el
  catálogo de roles está en revisión". Cubren el 21-32 % de las ofertas TI de cada semestre.
- **Migración** `2026_12_02_000001_create_job_role_assignment_tables` (idempotente, `--path`; 0,9 s):
  `job_role_title_assignments`, `job_role_batches`, `job_role_batch_requests`, la columna `indicator_facts.role_id`
  (ALGORITHM=INSTANT) y la carga de la muestra.
- **Precálculo** indicador `roles` en `indicators:refresh-all` (`RoleFacts`): 6 semestres en 54 s.
- **Asignación del histórico** `roles:classify-history --dry-run | --submit | --collect` (`RoleHistoryAssigner`, Batch
  API, sin Jobs ni colas). `--submit` se niega con el catálogo sin aprobar. Dry run: 89 538 títulos, ≈ 3,77 USD.
  **No se ejecutó.**
- Criterio TI compartido (`TiTitles`, sin dudosas) entre la página, la estimación de costo y la asignación.
- Pruebas: `tests/Unit/RoleAssignmentTest.php` (4).
- **Requisitos y funciones** e **Indicios para una nueva carrera**: solo análisis y mockups; sin desarrollo ni página.

### Hallazgos por rol: correcciones de datos y mejoras de la página (2026-12-02)

Detalle en `docs/produccion/nuevos_indicadores/FASE1_ROLES.md`, sección 8. Sin migraciones; recalcular con
`indicators:refresh-all --only=roles`.

- **Rol por variante del título:** un título clasificado con paréntesis de contenido vale solo para esa variante
  ("Software Engineer" ya no hereda "Automatización Industrial" de "Software Engineer (MATLAB/Simulink)").
  `roles:classify-history` envía el título sin paréntesis.
- **Nivel más pedido:** moda entre avisos distintos (título + empresa), sin "sin dato", mínimo 5 avisos. Un aviso de
  formación repetido 679 veces ya no pone "Practicante" a Ingeniero DevOps.
- **Habilidades:** frecuencia por tipo (lenguajes, tecnologías, metodologías, certificaciones), mínimo 5 ofertas;
  metodologías confirmadas en el texto (sus scrapers asocian por búsqueda, no por texto).
- **Propuesta sin aplicar:** `entities:exclude-associations --type=methodologies` (dry-run: 96,8 % de 295 734
  asociaciones sin mención).
- **Página:** variación "—" mientras los datos sean preliminares, chips por tipo con color, leyenda, filtro de tipo
  (`?skill=`) y tooltips de ayuda.

### Metodologías sin mención, tipos de entidad, texto de las ofertas y asignación de roles (2026-12-02)

- **Metodologías:** reglas del matcher para LeSS, SAFe, RUP, XP, OCTAVE, BPM y Cascada
  (`database/data/entity_aliases/methodologies.php`, SQL `docs/produccion/nuevos_indicadores/01_matcher_aliases_metodologias.sql`)
  y `entities:exclude-associations --type=methodologies` ejecutado en local: 289 509 de 295 734 asociaciones
  excluidas (97,9 %), sin borrar. Quedan DevOps 2 516, Agile 1 470, Scrum 770, Kanban 489.
- **Tipos:** `entities:change-type` (nuevo, idempotente): ISO 27001, CompTIA y SANS → certificación; JSON y XML →
  tecnología; Cisco Systems inactiva. Pasos para QA/prod en `docs/produccion/nuevos_indicadores/02_metodologias_y_tipos.md`.
- **Texto de las ofertas:** `description` nunca se llenó para Adzuna, reed, Arbeitnow, Computrabajo ni Jooble; el texto
  de la API va a `requirements` y solo en parte. Diagnóstico, corrección y recuperación propuestas en
  `03_descripciones_y_duplicados.md` (sin cambios todavía).
- **Avisos repetidos:** 26 % de las ofertas TI repiten título + empresa en el mes (reed 39 %). Propuesta: aviso
  único = título + empresa + mes (solo reporte).
- **Roles del histórico:** enviados a la Batch API con el catálogo en revisión (89 538 títulos, ≈ 3,3-3,8 USD);
  `roles:export-assignments` / `roles:import-assignments` para producción. Ver `FASE1_ROLES.md`, sección 9.

### Roles del histórico recogidos y aplicados en local (2026-12-03)

- 89 516 de 89 538 títulos clasificados, 0 errores, 3,28 USD reales; 4 120 sin rol del catálogo.
- La página usa todo el histórico en cuanto hay filas `ia` (antes esperaba la aprobación del catálogo y quedaba vacía);
  aviso "Catálogo de roles en revisión". Cobertura 96-97 % por semestre; variaciones visibles.
- `roles:export-assignments` / `roles:import-assignments` por líneas (`.jsonl.gz`), sin depender del límite de memoria.
- `indicators:refresh-all` completo re-ejecutado (la corrida del 2026-12-02 se cortó en geo_career 2026-s1).
- Ticket de producción: `docs/produccion/nuevos_indicadores/04_ticket_glpi_prod.md`. Ver `FASE1_ROLES.md`, sección 10.

### Hallazgos por rol: panel de detalle, "Sin rol asignado" y catálogo completo (2026-12-03)

- Clic en una tarjeta → panel lateral (`?role=slug`): títulos originales agrupados (búsqueda y páginas en el servidor),
  portal, país, habilidades completas y Excel. "Sin rol asignado" (`?role=sin-rol`) y "Ver catálogo completo"
  (`?catalogo=1`).
- Precálculo hermano `roles_titulos` (≈ 40 000 filas por semestre) en el mismo paso `roles`; índice nuevo
  `2026_12_03_000001_add_role_index_to_indicator_facts.php`. Recalcular: `indicators:refresh-all --only=roles`.
- Ver `FASE1_ROLES.md`, sección 11.

### reed: detalle también al reencontrar; cursos de pago presentados como oferta (2026-12-14)

- `ReedDetail::refresh($existing, $snippet)`: los scrapers de reed (`reed:languages|technologies|methodologies|
  certifications` en `jobs:run-all` y `reed:competencies`, que antes no guardaba texto) piden `/api/1.0/jobs/{id}` al
  **reencontrar** una oferta con menos de 1 000 caracteres; antes solo lo hacían al crear. No pide las `no_ti`; la
  marca "sin detalle" (30 días, caché) es la misma de `offers:backfill-text reed`. Test `ReedDetailRefreshTest`.
- Cursos de pago o financiados presentados como oferta (ITOL Recruit, Qualify Nation, Newto Training, IT Career
  Switch, Netcom Online Learning, HGV Training Network): ≈ 8 560 ofertas de reed en `observatorio_5`, 5,3 % de lo que
  cuenta en 2026-s2. La API no entrega "Training Course" (`contractType` = Permanent). La regla 3 del prompt v3
  ("trainee de desarrollo = ti") las clasificaría como TI. **Aprobado e implementado el mismo día** (ver abajo).

### Cursos presentados como oferta: exclusión por empresa, sospechosas y regla del prompt (2026-12-14)

- Migración `2026_12_14_000001_create_company_exclusions.php` (lista + marcas con el estado anterior; semilla de 6
  empresas). `job-offers:apply-company-exclusions [--dry-run] [--suspects] [--revert-all]`; las ofertas nuevas de esas
  empresas se guardan `no_ti` / `manual`. Página Empleos → Exclusión por empresa (con pestaña Sospechosas).
- `RequirementFacts` ignora extracciones de ofertas `no_ti`. Prompt `ofertas_v3_formacion.txt` (versión 3, borrador en
  local); `ai:prompt-version` y `ai:prompt-test --draft --offers --with-description`.
- Local: 8 599 ofertas marcadas; 2026-s2 Ciberseguridad −60 %, Redes (admin.) −65 %, DevOps −13 %, Soporte −21 %,
  nivel Practicante 7,8 % → 2,6 % del total. Detalle y pase a prod: `nuevos_indicadores/06_cursos_como_oferta.md`.

### Requisitos y funciones: catálogo, rankings separados y panel de detalle (2026-12-15)

- `requirements:catalog`: tecnologías y certificaciones vinculadas a `market_entities` con el detector de los rankings
  (424 variantes, 232 entidades), el resto agrupado con IA (13 150 requisitos) y 460 funciones en 12 familias (93,4 %
  de las frases asignadas). Excel de revisión para I+D, `--dump` / `--load` entre entornos y `--sync` diario sin IA.
- Migración `2026_12_14_000002_widen_requirement_items_type.php` (idempotente).
- Página: rankings de técnicos, blandas, idiomas y funciones; variación oculta si los semestres no son comparables;
  panel con ofertas de ejemplo y Excel. Capturas en `docs/responsive/capturas/requisitos/`.
- IA: ≈ 2,04 USD en total, de los que 0,96 fueron un lote de funciones con un formato defectuoso, ya corregido.
- Tests: `tests/Unit/RequirementCatalogTest.php` (8). Detalle: `nuevos_indicadores/05_requisitos_funciones_propuesta.md`.

**Pase a producción:** todo lo pendiente (requisitos y funciones, exclusión por empresa, reed, Perú, clasificación,
roles y duplicados) está en `docs/produccion/PASE_PENDIENTE.md`, que se actualiza en cada commit que agrega un paso
de prod y se archiva en `docs/produccion/pases/AAAA-MM-DD.md` al enviarse.

### Pendientes fuera de alcance (anotados, no tocados)
- Greenhouse, GetOnBoard, reed, Remotive, RemoteOk, USAJOBS, Wantedly y BuiltIn solo buscan lenguajes **con cursos**
  (`course_language`): los 6 lenguajes nuevos solo los buscan Adzuna, Arbeitnow, Computrabajo, Jooble, Selecta y
  JobsDataFeeds. Adzuna y Computrabajo recorren entidades (ya incluían a los 6); las filas nuevas suman 8 llamadas
  por lenguaje en Jooble.
- RemoteOk, BuiltIn, Remotive, Wantedly y JobsDataFeeds no están en `RunAllJobs.php` (no se ejecutan).
- Computrabajo no tiene asociaciones de lenguajes en 2026-s2 (¿scraper caído?).
- (Resuelto en el Bloque 3) Greenhouse guardaba en `requirements` el HTML escapado; ahora usa `OfferEntityLinker::plain()`.
- Adzuna busca la oferta existente por `external_id` sin filtrar la fuente.
- `tests/Unit/ExampleTest` falla con SQLite: `market_entities` (y otras tablas base) no se crean en ninguna migración.
- (Resuelto en el Bloque 5) Los scrapers de certificaciones leían `keywords` (JSON) sin decodificar.
- Rutas de Certificaciones a métodos inexistentes (error 500): `/trending` → `trendingCertifications`,
  `/trend/{trend}/jobs` → `jobsByTechnologyTrend`. (Las de Lenguajes, ya anotadas, siguen igual.)
- `app/Exports/CertificationsWeeklyExport.php` y `certification_evolution_cache` quedan sin uso (no se borran).
- La administración de entidades no tiene botón para **reactivar** una entidad desactivada (se hace por SQL).
- La plantilla de limpieza (`generar_limpieza_sql.php`) no respalda `certification_job.certification_name_raw`.
- (Resuelto en el Bloque 8) Los modales "ver ofertas" de cada entidad no aplicaban las exclusiones.
- Errores de TypeScript previos en las páginas de ranking (`tsc --noEmit`); `npm run build` compila igual.
- (Exclusión por título) `retry_after = 90` de la cola `database` con `--timeout=170`: los Jobs de más de 90 s ya
  existentes (p. ej. `RefreshEntityRankingJob` completo de Tecnologías desde el botón "Recalcular") pueden ejecutarse dos
  veces si hay más de un worker. No se cambió la configuración (decisión: sin tocar el worker ni el `.env`).
- (Exclusión por título) `ImportController` (importar CSV) y `JobOfferController::import` no informan cuántas filas se
  descartaron por título (quedan en el log `[TITLE_EXCLUSION]`).
- (Exclusión por título) Errores de TypeScript previos en `resources/js/pages/job_offers/` (`implicit any`): 46 antes,
  41 después (ninguno en los archivos nuevos).
- (Exclusión por título) `app/Exports/JobOffersExport.php` queda sin uso (no se borra).
- (Exclusión por título) La interfaz se probó por HTTP (mismo kernel, usuario administrador) y con `npm run build`; no se
  revisó visualmente en el navegador.
- (Bloque 8) Widgets de dashboards y entrenamientos de IA (`sqltrainings`, `dashboard_widgets.data_source`): ejecutan
  SQL libre con alias arbitrarios; no hay un punto seguro donde inyectar el criterio. Siguen contando todo.
- (Bloque 8) Brechas de CCTC (`getCourseGaps`): `->flip()` antes de `merge()` pierde los ids, así que "conectadas" se
  compara contra posiciones (error previo, no se corrigió). Ahora solo busca las entidades del curso.
- (Bloque 8) Rutas a métodos inexistentes en CCTC (`summary`, `detail`, `critical`, `history`, `competencyImpact`,
  `analyzeCourseWithAI`), PE (`competenciesByCareer`, `jobsByCompetency`, `trendsByCompetency`), Macrotendencias
  (`detail`, `getReports`, `getJobs`) y `/dashboard/job-market/status` → `JobMarketStatusController::index`.
- (Bloque 8) Código muerto sin tocar: `PeAlignmentService`, `MacroTrendScoreService`, `CertificationLaborScoreService`,
  `groupCoursesByCompetency`, `calculateCareerAlignmentSummary`. `trends:populate-macro` llena `macro_trend_job` con todas
  las ofertas (operativo; el indicador de macrotendencias no lee `job_offers`).
- (Bloque 8) La evolución de Empresas, Seniority y Carreras la escriben también `*:take-snapshot` (cron externo); con el
  backfill diario de RunAllJobs el año en curso queda recalculado con el criterio común. `job_offer_alignment` estaba
  desactualizada desde 2026-06-04 (ciudades de Geo en 2026-s2 = 0) hasta que se reconstruyó en esta prueba.
- (Bloque 8) Medir en producción el precálculo curricular, Geo y CCTC: en local el buffer pool de 128 MB hace que las
  búsquedas en `entity_association_exclusions` vayan a disco; pedir `innodb_buffer_pool_size` al DBA (paso 12).
- (Bloque 9) Las ofertas con muchas tecnologías dominan las menciones (92 % de las menciones por carrera en 2026-s2
  vienen de ofertas con más de 20 tecnologías): revisar si conviene un tope por oferta o normalizar (decisión de
  negocio, no se tocó).
- (Bloque 9) Las primeras corridas en producción: el alineamiento con `mentions` = 1 en todas las filas reescribe el
  millón de filas (~36 min en local): ejecutar `indicators:refresh-all` por consola la primera vez; los botones encolan
  pasos que, en esa primera vez, pueden pasar de 60 s.
- (Bloque 9) `careers:take-snapshot` (cron externo) cruza oferta × tecnología × carrera directamente; el backfill usa
  `job_offer_alignment.mentions` (mismo resultado, más rápido).
- (Bloque 9) Un rango de fechas exacto en Demanda por ciudad y la selección de varias carreras en Seniority se calculan
  en vivo (no se pueden armar desde las filas precalculadas).
- (Bloque 9) Local: `innodb_buffer_pool_size` = 128 MB; los tiempos de los precálculos variaron hasta ×5 entre corridas.
- (Despliegue) `php artisan optimize` / `route:cache` fallan: dos rutas se llaman `logout` (`GET /logout` en
  `routes/web.php` y `POST logout` en `routes/auth.php`). El GLPI usa `config:cache`, `event:cache` y `view:cache`.
  Corregirlo toca el cierre de sesión (SAML): no se hizo.
- (Despliegue) Las migraciones `2026_11_17_000001/2` (funciones del puesto en `job_offers`) son posteriores a
  `DESPLIEGUE_RANKINGS_PRODUCCION.sql` y van en el GLPI final; no tienen SQL equivalente (requieren `ALTER`).

### VERA: reporte de coherencia (2026-12-15) y resumen general en /dashboard (2026-12-17)

- **VERA:** solo reporte, `nuevos_indicadores/07_vera_coherencia.md`. Sus SQL no aplican ningún filtro de los indicadores;
  propuesta de vistas `vera_*` pendiente de aprobación. No se cambió ninguna consulta.
- **Resumen general:** 10 tarjetas con desglose en el dashboard principal (vacantes, tendencias, empresas, países, fuentes,
  roles, carreras, oportunidades emergentes, Perú y LatAm, fecha). `SummaryFacts` (paso `resumen`, el último de
  `indicators:refresh-all`) guarda dos filas en `dashboard_summaries`: semestre en curso y todo el histórico. La página no consulta
  `job_offers`.
- Criterio: `IndicatorScope`. Empresas sale de `CompanyFacts` y roles de `RoleFacts`, así coinciden con sus indicadores.
  `App\Support\CountryNames` junta las grafías de un país solo al contar.
- Recalcular: `indicators:refresh-all --only=resumen` (≈ 15-25 s).

### Hallazgos por rol: detalle con IA (2026-12-17)

- "Ver detalle" en cada tarjeta: qué hace el rol, cómo lo cubre ISIL (o por qué no, en los emergentes) con sus cursos y lo que
  no aparece en ellos, y la propuesta de carrera que agrupa emergentes parecidos. El panel lateral sigue igual.
- `RoleAiDetail` + `IsilCourses` (cursos, sílabos y competencias), prompts `rol_detalle_v1.txt` (gpt-4.1-mini) y
  `rol_propuestas_v1.txt` (gpt-4.1, una llamada para todos los emergentes). La respuesta se rechaza si cita un curso que no está
  en la lista o una cifra que no está en los datos.
- Tabla `job_role_ai_details`: texto de la IA y correcciones de I+D en columnas separadas; al regenerar, las correcciones quedan.
- `roles:ai-details` (a mano) y `--auto` en `jobs:run-all` (máximo 10 por corrida, solo si los datos cambiaron mucho).
- Estado: los 93 roles generados en local (2026-12-17). Los números de curso que no existen se descartan.

### Ofertas válidas y VERA (2026-12-17)

- **Fuente única:** `valid_ti_offers` (`ValidOffers`, paso `ofertas_validas`, el primero de `indicators:refresh-all`): `ti_status = ti`
  sin `duplicate_of_id`, con rol, nivel y semestre; `valid_ti_associations` tiene sus entidades con los filtros de `IndicatorScope`.
  La usan las tarjetas del dashboard y las vistas `vera_*`. En local, lo pendiente toma el resultado de staging, como Hallazgos por rol.
- **VERA** solo ejecuta un SELECT sobre las vistas y los catálogos (`VeraSql`); prompt en `vera_sql_v2.txt`; el chat sin consulta no da cifras.
- `vera:use-valid-views` (`--dry-run`, `--rollback`): 169 consultas y 12 widgets migrados; 51 antiguas (48 de `*_metrics`) quedan
  "revisar": no se ejecutan ni se sugieren. `vera:check` (paso `cuadre_vera`, al final): 4 de 5 cifras cuadran.
- **Pendiente de decisión:** rankings, empresas, geo, modalidad, nivel, carreras y PE cuentan también dudosas y sin clasificar. Se unifica con
  `IndicatorScope::$confirmedOnly = true` y recalculando; medido: los lenguajes quedan idénticos a VERA.
- Rutas `/api/ai/*` con sesión; las que ejecutan SQL, solo administradores.

## 3. Estado actual (2026-11-16: plan completo)

### Lenguajes — hecho y probado
- Tablas de resumen, evolución como foto, botón, export, activos (Fase A), matcher en los 14 scrapers (Fase B) y
  limpieza de `language_job` (Fase C: 267 926 → 34 419 filas). Página: 35,7 s → ~0,06 s.
- Scripts DBA: `ranking_lenguajes/01-15` (ver su README).

### Tecnologías — hecho y probado
- Fase 2 (resumen, entidades, carreras), Fase 3 (matcher en los 12 scrapers, 968 reglas, Transformers reactivado) y
  Fase 4 (limpieza con reasignación de duplicados: `technology_job` 2 159 306 → 536 880). Página: 15-32 s → ~0,08 s.
- Scripts DBA: `ranking_tecnologias/01-14` (ver su README).

### Certificaciones — hecho y probado
- Todo el criterio de una vez (ver Bloque 4 en "Decisiones tomadas sin consulta"). `certification_job` 45 214 → 726.
  Página: cálculo en vivo → ~0,04 s.
- Scripts DBA: `ranking_certificaciones/01-11` (ver su README).

### Certificaciones: vacantes y ponderaciones (2026-11-16)
- Con los scrapers corregidos (corrida local de prueba): 20 certificaciones con vacantes en 2026-s2 (antes ~12), 112
  asociaciones, máximo 29 (CCIE). Siguen siendo pocas: 103 ofertas analizadas en el semestre.
- **Recomendación (no aplicada): 0,5 laboral / 0,5 tendencia mientras `vacantes_analizadas` del semestre sea menor
  que ~1 000; volver a 0,7 / 0,3 cuando haya más datos.** Con tan pocas ofertas, 1 vacante vale 20 puntos laborales
  (escala logarítmica sobre un máximo de 29) y el componente laboral es ruido; la tendencia sale de 5 833 reportes.
  Efecto real limitado: el top 10 es el mismo con 0,7/0,3, 0,5/0,5 y 0,4/0,6 (solo cambia el orden del 8 al 10),
  porque la tendencia está comprimida (93 de media, desviación 11). Lo que más moverá el ranking es acumular
  vacantes con los scrapers corregidos, no los pesos.

### Estado de la base local
- La base local quedó como quedará producción: **sin limpieza** (language_job 267 926 filas, technology_job
  2 159 517, certification_job 31 577), con el despliegue consolidado aplicado y las exclusiones calculadas
  (en la prueba local se fijó `trust_since = '2026-11-16 10:30:00'` por SQL, para simular una primera ejecución
  anterior a las pruebas de los scrapers nuevos de ese día; en producción la guarda el comando). Las
  fotos doradas `*_post_limpieza` ya no corresponden a estos datos: para comparar de nuevo hay que recapturarlas o
  volver a aplicar la limpieza local (scripts 13-14 / 12-13 / 09-10).

### Verificación final
- Foto de la semana actual = ranking principal: Lenguajes 26/26, Tecnologías 313/313, Certificaciones 79/79.
- Fotos doradas post-limpieza (`storage/app/foto_dorada/*_2026-11-16_post_limpieza/`): Lenguajes y Tecnologías siguen
  con 0 diferencias después de todo el Bloque 4; Certificaciones capturada y verificada.
- Tests: `tests/Unit/EntityTextMatcher*Test.php` (15 tests).

---

## 4. Pendientes conocidos

### Fase A de Lenguajes: decisiones confirmadas y aplicadas (2026-11-16)
- Script `ranking_lenguajes/09` (+ rollback `10`), probado en local y recalculado (26 lenguajes activos):
  Perl, Ruby, VBA, Lua, COBOL activos; Shell y Ada desactivados con motivo (Fase B: "Shell scripting" con alias
  Bash/sh; Ada se evalúa con el matcher); F# slug `f` → `fsharp`; Go/Rust/Scala vinculados; GNU/Linux y CLI `enabled = 0`.
- **Hallazgo:** Perl, Ruby, VBA, Lua, COBOL y F# **no tienen fila en `languages`**: ningún scraper los busca y salen
  con 0 ofertas. Crear sus filas en la Fase B (cuando el matcher confirme las asociaciones).
- Foto dorada recapturada después del recálculo: `storage/app/foto_dorada/lenguajes_2026-11-16/` (79 bloques, 0 dif.).

### Mitigación temporal (2026-11-16)
- `arbeitnow:languages`, `arbeitnow:technologies` y las 28 líneas de `greenhouse:languages` comentados en
  `RunAllJobs.php` hasta la Fase B. `greenhouse:technologies` no estaba en `RunAllJobs.php` (no hay nada que comentar;
  revisar que no esté en el crontab del servidor).
- Precisión medida en 2026-s2 (mención del lenguaje en título+texto guardado):
  - **Greenhouse**: 401 asociaciones, todas a R, 0 %. Busca con `/{nombre}/i` sin límites de palabra (R coincide con
    cualquier título con "r"); no guarda la descripción. `greenhouse:technologies` usa la misma expresión.
  - **GetOnBoard**: 25 % en ofertas con descripción (72 % no la guarda). Bien en SQL/Python/TypeScript/Java/JavaScript
    (75-91 %), mal en C#, C++, R, PHP, DAX (0-4 %): la búsqueda de la API es difusa.
  - Adzuna (referencia): 53 %.

### Bugs / deuda que no se tocaron
- **Bug de tendencias sin filtro de tipo en Lenguajes: NO aplica** (Lenguajes siempre filtró `entity_type='language'`).
- `app/Console/Commands/RunAllJobs.php`:
  - bloque `computrabajo:technologies` (9 países) **duplicado** (al inicio y otra vez antes de `adzuna:certifications`);
  - cada comando se lanza con `popen("php artisan …")`: usa el `php` del PATH (en local es 8.1 y falla). Usar `PHP_BINARY`.
- Rutas de Lenguajes que apuntan a métodos inexistentes en `RankingLenguajesController` (error 500):
  `/{language}/reports` → `reportsByLanguage`, `/trend/{trendId}` → `languageTrendDetail`,
  `/trend/{trend}/jobs` → `jobsByTrendLanguage`.
- `languages.slug` no existe pero `LanguageController::store` intenta escribirlo (lo descarta `$fillable`).
- `app/Console/Commands/getTrends/DiscoverLanguageGapsCommand.php` tiene cambios locales sin commitear que no son de este trabajo.
- Metodologías contiene organizaciones (Cisco Systems, CompTIA, SANS): revisar cuando se haga ese indicador.
- `*_evolution_cache` y `career_market_entity` sin uso: decidir cuándo borrarlas (no antes de validar en producción).
- Local: buffer pool InnoDB de 128 MB (los tiempos varían mucho). Pedir al DBA revisar `innodb_buffer_pool_size` en producción.
- Local: había un `php artisan queue:work` viejo (iniciado antes del refactor) que hace fallar los jobs nuevos →
  reiniciar workers (`php artisan queue:restart`) tras cada despliegue.

### Marcado para la Fase 3 de Tecnologías (alias y reglas estrictas)
- **REST, SOAP, AJAX**: activos, pero "rest" es palabra común en inglés → reglas estrictas (mayúsculas, contexto API/RESTful).
- **Transformers**: desactivado; reactivar con alias estrictos (Hugging Face Transformers, contexto ML).
- **31 protocolos/estándares/algoritmos desactivados** (Wi-Fi, TCP, UDP, SSL/TLS, SSH, SFTP, MQTT, AMQP, CoAP, LoRaWAN,
  Zigbee, IPsec, Kerberos, RADIUS, PKI, RSA, DSA, ECC, Diffie-Hellman, RC4, VAES, EtherChannel, NFS, AFS, STP, DHCP, NTP…):
  reconsiderar cuáles reactivar con alias estrictos.
- **41 duplicados** desactivados → pasan a alias de su principal; en la limpieza (Fase 4) sus ofertas se reasignan a la principal.
- Ambiguos a tratar con cuidado: Express (Express.js vs "American Express"/"express"), Unity (motor vs palabra),
  Swift (en lenguajes: lenguaje vs SWIFT bancario), Go (en lenguajes: sensible a mayúsculas + golang), Spring, Docker
  (0 % de precisión en reed), Excel.
- Cyberops y CompTIA A+ → dar de alta en Certificaciones si no existen.

---

## 5. Plan (histórico; completado el 2026-11-16)

**Antes de empezar cualquier paso:** recapturar la foto dorada de Lenguajes el mismo día
(`php83 docs/produccion/herramientas/foto_dorada_lenguajes.php capture <dir>`): la anterior quedó obsoleta por la fecha
y por mostrar 0 en el export.

### Paso 1 — Fase B: matcher genérico (validado en Lenguajes)

**Avance 2026-11-16 (sin commitear):** pasos B1 y B2 hechos, detenido antes de tocar scrapers.
- `app/Services/Matching/EntityTextMatcher.php` + `AliasSpec.php`; reglas en `database/data/entity_aliases/languages.php`
  (fuente única: tests y generador del SQL); `tests/Unit/EntityTextMatcherTest.php` (8 tests, 77 aserciones).
- Tabla `market_entity_aliases` (migración `2026_11_16_000001` + `ranking_lenguajes/11` y rollback `12`, 298 reglas;
  bloque generado con `herramientas/generar_aliases_sql.php`). Aplicado en local.
- `php artisan entities:match-audit --type=languages --semester=2026-s2` (chunks, ~56 MB, 21-105 s; CSV en
  `storage/app/match_audit/`). Resultado 2026-s2: Arbeitnow 2,5 % de precisión con texto completo; Adzuna 49 %
  (texto = extracto de ~500 caracteres); GetOnBoard 9 % (72 % sin texto); Greenhouse 0 %.
- Texto guardado: Adzuna/Arbeitnow/Jooble lo guardan en `requirements`, no en `description`; Computrabajo y Greenhouse no guardan texto.
- Pendiente de decisión: ¿JavaScript se infiere de Node.js/Next.js/Vue.js? (hoy no: 123 asociaciones rechazadas).
- `EntityTextMatcher` reutilizable por tipo de entidad + tabla `market_entity_aliases`
  (alias, sensible a mayúsculas, límites de palabra, contextos negativos).
- Reglas: R y Go sensibles a mayúsculas, `golang`, `C#`/`c sharp`, `F#`, Swift sin contexto bancario, `.NET`, etc.
- Aplicarlo en los 14 scrapers de lenguajes: los de **feed** (Arbeitnow — su API ignora `search` —, Greenhouse,
  GetOnBoard, …) descargan una vez y clasifican cada oferta por su texto; los de **búsqueda** solo asocian si el
  matcher lo confirma. Ojo: Adzuna y reed guardan solo un extracto de la descripción.
- Medir precisión antes/después y verdaderos positivos perdidos.
  Línea base (2026-s2): R 7 %, Go 12 %, Swift 3 %, DAX 1 %, Python 26 %, Java 17 %, SQL 17 %; Arbeitnow asocia
  cada oferta a ~17 lenguajes (0-15 % de precisión).
- Scripts SQL para el DBA (tabla de alias + datos) en `ranking_lenguajes/`, idempotentes con rollback y verificación.

### Paso 2 — Fase C: limpieza de `language_job`
- Revalidar asociaciones existentes con el matcher: comando con `--dry-run` que informe por lenguaje y fuente qué se borraría.
- Script SQL para el DBA con **tabla de respaldo** de las filas a borrar, borrado y rollback.
- Recalcular y comparar top 10 por periodo antes/después (R debería bajar de ~9 000 a ~600 en 2026-s2).

### Paso 3 — Fases 3 y 4 de Tecnologías
- Fase 3: el mismo matcher con alias/reglas de tecnologías (sección 4) en los 12 scrapers.
  Línea base de precisión (2026-s2): APIs 10 %, DevOps 16 %, Docker 3 %, REST 3 %, .NET 21 %, Linux 3 %, Express 0 %,
  MongoDB 1 %, jQuery 0 %, Excel 4 %, Kubernetes 63 %; Arbeitnow asocia cada oferta a ~87 tecnologías.
- Fase 4: limpieza de `technology_job` (dry-run por entidad y fuente, respaldo, reasignar ofertas de duplicados a su principal).
- Fase 5: recalcular y comparar top 10 por periodo.

### Paso 4 — Certificaciones con todo el criterio
Mismo orden que Tecnologías: diagnóstico → refactor a `EntityRankingService` (agregar `certifications` en
`config/entity_rankings.php`) + tablas/índices/activos/evolución/botón/export → entidades que no corresponden →
matcher (siglas PMP, CCNA, CISSP, ITIL con nombres completos) → limpieza → recálculo.
Scripts en `docs/produccion/ranking_certificaciones/`.

---

## 6. Producción: pasos pendientes (en orden)

> **Al DBA se le entrega UN SOLO archivo: `docs/produccion/DESPLIEGUE_RANKINGS_PRODUCCION.sql`** (generado con
> `python docs/produccion/herramientas/generar_despliegue_consolidado.py`; no editarlo a mano). Sin DELETE, TRUNCATE ni
> DROP; sin DELIMITER; idempotente. La reversión, `DESPLIEGUE_RANKINGS_ROLLBACK.sql`, no se entrega salvo que haga falta.
>
> **La limpieza de asociaciones queda fuera del despliegue** (no se ejecutan `entities:clean-associations` ni
> `ranking_lenguajes/13-15`, `ranking_tecnologias/12-14`, `ranking_certificaciones/09-11`). En su lugar, los rankings
> **ignoran sin borrar** las asociaciones que el matcher no confirma (`entities:exclude-associations`, ver
> `ranking_comun/README.md`). Lo que se pierde frente a la limpieza: las ofertas de las entidades duplicadas no pasan a
> su principal, y la copia de asociaciones de CompTIA A+/Cyberops desde tecnologías no se hace.

### Pasos, en orden (sin ningún cambio en el `.env`)

**DBA**
0. Respaldo de la base (recomendado; el script no borra datos). Coordinar con el operador que no corran
   `jobs:run-all` ni scrapers.
1. Ejecutar `DESPLIEGUE_RANKINGS_PRODUCCION.sql` en la base del Observatorio (1-3 min; mysql, Workbench o HeidiSQL).
2. Revisar las verificaciones del final del archivo (cada una indica el resultado esperado) y avisar al operador.

**Operador** (servidor de la aplicación)
3. Mantener detenidos `jobs:run-all` y los scrapers hasta el paso 8.
4. Desplegar el código.
5. ```sh
   php artisan optimize:clear
   php artisan queue:restart       # los workers deben cargar el código nuevo
   ```
6. ```sh
   php artisan entities:exclude-associations   # 1ª ejecución: evalúa todo y guarda la fecha de confianza (3-6 min)
   php artisan entities:exclusions             # comprobar: ACTIVAS, fecha de confianza y exclusiones por pivote
   ```
7. ```sh
   php artisan ranking:refresh-languages
   php artisan ranking:refresh-technologies
   php artisan ranking:refresh-certifications  # cada uno imprime "Exclusiones del matcher: APLICADAS"
   php artisan schedule:list                   # 0 7 * * * para los tres ranking:refresh-*
   ```
8. Reanudar `jobs:run-all` y los scrapers.
9. **Crons a quitar** (crontab del servidor o panel de tareas): `languages:take-snapshot`,
   `technologies:take-snapshot`, `certifications:take-snapshot` y los `*:backfill-all` si estuvieran programados.
   Revisar que `greenhouse:technologies` no esté programado fuera del repo.
10. Comprobar el cron `* * * * * php artisan schedule:run` y el worker
    `php artisan queue:work --sleep=3 --tries=3 --timeout=170`.
11. **Adzuna**: `adzuna:languages` = 26 entidades × 17 países = 442 llamadas por ciclo completo; `adzuna:certifications`
    = 79 × 17 = 1 343. Ambos retoman desde la última entidad procesada. Revisar el límite del plan en el panel de Adzuna.
12. Pedir al DBA: `SELECT @@global.time_zone, @@session.time_zone` e `innodb_buffer_pool_size`.

**Exclusión por título (2026-11-23, independiente del despliegue anterior)**: el DBA ejecuta
`docs/produccion/ofertas_exclusion/01_exclusion_titulos.sql` (80 s en local; detener scrapers mientras tanto); el
operador ejecuta `symfony php artisan optimize:clear`, `symfony php artisan queue:restart`,
`symfony php artisan job-offers:apply-title-exclusions` y los tres `symfony php artisan ranking:refresh-*`. Detalle en
`docs/produccion/ofertas_exclusion/README.md`.

**Criterio común en todos los indicadores (2026-11-24, después de la exclusión por título)**: el DBA ejecuta
`docs/produccion/ofertas_exclusion/03_indices_indicadores.sql` (~10 s, no bloquea); el operador despliega el código y
ejecuta `symfony php artisan optimize:clear`, `symfony php artisan queue:restart`,
`symfony php artisan indicators:curricular-demand`, `symfony php artisan seniority:backfill-all 2026`,
`symfony php artisan companies:backfill-all 2026`, `symfony php artisan careers:backfill-all 2026`,
`symfony php artisan jobs:build-alignment --truncate` y `symfony php artisan pe:recalculate <carrera> --year=2026` por
cada carrera activa (o el botón "Actualizar" de PE). Después de cada `entities:exclude-associations`: también
`jobs:build-alignment --truncate` e `indicators:curricular-demand`.

**Los demás indicadores: solo título, menciones y precálculo (2026-11-25)**: el operador despliega el código y ejecuta
`symfony php artisan migrate:status`, luego `symfony php artisan migrate --path=database/migrations/2026_11_25_000001_create_indicator_facts.php --path=database/migrations/2026_11_25_000002_add_mentions_to_job_offer_alignment.php --path=database/migrations/2026_11_25_000003_add_filter_indexes_to_job_offers.php --force`
(nunca `migrate` sin `--path`), `symfony php artisan optimize:clear`, `symfony php artisan queue:restart`,
`symfony php artisan indicators:refresh-all` (la primera vez por consola: reescribe el alineamiento) y
`symfony php artisan schedule:list`. Detalle en `docs/produccion/indicadores_optimizacion/README.md`.

**Todo lo pendiente desde `DESPLIEGUE_RANKINGS_PRODUCCION.sql`, en un solo ticket**: `docs/produccion/GLPI_DESPLIEGUE_FINAL.md`.

**Mantenimiento**: volver a ejecutar `entities:exclude-associations` (y luego `ranking:refresh-*`) cuando cambien las
reglas del matcher o se reactive una entidad. **Apagado de emergencia**: `php artisan entities:exclusions --disable` y
`ranking:refresh-*` (para volver: `--enable` y `ranking:refresh-*`).

Reversión: `DESPLIEGUE_RANKINGS_ROLLBACK.sql` (desplegar antes el código anterior).

---

## 7. Estado del repositorio

Todo el trabajo está commiteado y subido en la rama `observer`:

| Commit | Contenido |
|---|---|
| `b048f75` | Optimización y Fase A del Ranking de Lenguajes (tablas de resumen, evolución, activos, botón, scrapers, migraciones 000001-000004) |
| `d84a4dd` | Servicio genérico `EntityRankingService`, comando/Job/trait genéricos, export en streaming y componentes compartidos |
| `439803e` | Fase 2 del Ranking de Tecnologías (incluidos entidades, carreras y export; migraciones 000005-000006) |
| `e927c61` | `docs/produccion`: scripts SQL, README, CSV de entidades, `PLAN_RANKINGS.md` y herramientas |
| `65d50cf` | Decisiones de la Fase A de Lenguajes (scripts 09/10) y pausa temporal de Arbeitnow y Greenhouse |
| `957b7dd` | Matcher (`EntityTextMatcher`), tabla `market_entity_aliases`, auditoría `entities:match-audit`, tests |
| `bd41c7d` | Matcher en los 14 scrapers de lenguajes, `OfferEntityLinker`, filas de `languages` nuevas |
| `fa93728` | Limpieza de `language_job` (`entities:clean-associations`, scripts 13-15) |
| `83c841c` | Fases 3 y 4 de Tecnologías (reglas, 12 scrapers, limpieza con reasignación, scripts 10-14) |
| `1990bdf` | Ranking de Certificaciones completo (scripts `ranking_certificaciones/01-11`) |
| `0e4f50d` | Búsqueda de certificaciones corregida (keywords, script 12-13) y despliegue consolidado `DESPLIEGUE_RANKINGS_PRODUCCION.sql` |
| `42c724d` | Exclusión de asociaciones sin borrar (`entity_association_exclusions`, `entities:exclude-associations`) |
| `b83044e` | Configuración de la exclusión en la base (`entities:exclusions --enable/--disable`, fecha de confianza automática), sin `.env` |
| `5b771a9` | Exclusión de ofertas por título (roles no TI): lista y pantalla, scrapers, `title_exclusion_id`, IA, análisis, eliminación con respaldo, filtros por periodo, export en cola, índices (`ofertas_exclusion/01-02`) |
| `eed1738`…`51a5a21` | Criterio común de los indicadores (Bloque 8): `IndicatorScope`, Datos Generales, Empresas, Modalidad, Seniority, Carreras, Geo, PE, CCTC (`CurricularDemand`), modales y tendencias, demanda por ciudad, RunAllJobs (`ofertas_exclusion/03-04`) |
| `7da0d23`…`e12006f` | Los demás indicadores (Bloque 9): solo título, menciones, tablas resumen `indicator_facts`, `indicators:refresh-all`, migraciones `2026_11_25_000001-3` (`indicadores_optimizacion/01-04`) |

**El commit `b048f75` no funciona solo**: sus archivos de Lenguajes ya usan `EntityRankingService`, que entra en
`d84a4dd`. **A partir de `d84a4dd` todo es coherente.** No conviene desplegar ni hacer checkout de `b048f75` aislado.

Fuera de los commits quedan, a propósito, `app/Console/Commands/getTrends/DiscoverLanguageGapsCommand.php`
(cambios locales que no son de este trabajo) y `MAPEO_OBSERVATORIO.md`.
