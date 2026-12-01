# Nuevos indicadores: análisis de factibilidad

**Hallazgos por rol · Requisitos y funciones · Indicios para una nueva carrera**

Fecha: 2026-11-30. Base usada: `observatorio_4`, copia local de producción con 418 451 ofertas, publicadas hasta el 24-11-2026. En
esta base, "oferta TI" significa: TI según el histórico clasificado con IA (tablas `ai_staging_*`, Bloque 11 de
`PLAN_RANKINGS.md`). Es como quedarán las ofertas en producción después del cruce (`ai:apply-staging`).

Alcance: **solo análisis.** No se modificó código ni la base; solo se hicieron consultas de lectura. El piloto con IA
costó **0,12 USD** y procesó 300 ofertas. Los scripts y los resultados están en `piloto/`.

---

## 1. Resumen en una página

| | Hallazgos por rol | Requisitos y funciones | Indicios para una nueva carrera |
|---|---|---|---|
| ¿Es factible? | **Sí, con todas las ofertas TI** | **Sí, pero solo con las ofertas que traen texto** (hoy 1 de cada 3, casi todas extranjeras) | **Sí, la parte interna.** La proyección a 10 años solo con fuentes externas |
| Lo que ya existe | Título de 224 754 ofertas TI; tecnologías, lenguajes y certificaciones ya asociados a cada oferta | Texto en el 32 % de las ofertas TI (casi siempre un extracto corto); 77 competencias ISIL cargadas y vinculadas a cursos | Ofertas, tendencias clasificadas (10 201 relevantes) |
| Lo que falta | **Un catálogo de roles** (el actual, `tech_positions`, no sirve tal cual) | Texto de las ofertas peruanas; un catálogo de requisitos normalizados; la relación requisito → competencia | Indicadores 1 y 2; fuente externa para el largo plazo |
| Costo de IA, histórico | ≈ 3 USD | ≈ 6 USD (recomendado) a ≈ 20 USD (todo con IA) | < 0,1 USD |
| Costo de IA, mensual | ≈ 0,4 USD | ≈ 1,5 a 3 USD | < 0,1 USD |
| Primera versión | Rápida (fase 1) | Fase 2 | Fase 3 (depende de 1 y 2) |

Lo más importante que encontró el análisis:

1. **El 68 % de las ofertas TI solo tiene título.** reed, Computrabajo y LinkedIn no traen ningún texto. Adzuna y
   Jooble traen un extracto de 300 a 500 caracteres. **Solo el 3 % trae la descripción completa** (Arbeitnow,
   Remotive, Get on Board). Por eso:
   - el rol y el nivel se pueden sacar para todas las ofertas, a partir del título;
   - los requisitos y las funciones solo salen de un tercio de las ofertas. Las habilidades blandas, la formación y
     las funciones salen casi solo del 3 % con texto completo.
2. **El mercado peruano casi no tiene texto.** De las 2 042 ofertas de Perú publicadas desde julio de 2025, solo 24
   traen texto, y todas son de Computrabajo o Get on Board. Mientras no se despliegue la descarga del detalle de
   Computrabajo, "Requisitos y funciones" reflejaría sobre todo ofertas de Europa y EE. UU. Esa descarga ya está
   programada (Bloque 1), pero no está en producción: hoy, en la copia, `description` está vacía en el 99,8 % de las
   ofertas y `functions` en el 100 %.
3. **El crecimiento solo se puede medir desde el segundo semestre de 2025.**
   - 2024 tiene únicamente un conjunto de LinkedIn (8 370 ofertas TI) y el primer semestre de 2025, 3 894 ofertas.
     Los scrapers empezaron en serio a mediados de 2025.
   - Las ofertas se buscan por nombre de tecnología o certificación (911 búsquedas distintas). Por eso, el volumen de
     un rol sube o baja también cuando cambia lo que se busca. Ejemplo: DevOps pasa del 3,8 % al 9 % de las ofertas TI
     en 2026-s2, y la causa principal es que se empezó a buscar "Ansible", "Prometheus" y "Argo CD".
   - "Crecimiento anual" con datos propios estará disponible recién en enero de 2027 (2026-s2 frente a 2025-s2).
     Hasta entonces, lo honesto es mostrar la variación semestral corregida (sección 5.3).
4. **El catálogo de roles actual no alcanza.**
   - `tech_positions` tiene 54 roles en inglés.
   - Se llenó una sola vez (23-01-2026) buscando el nombre exacto en el título. Por eso un título en español casi
     nunca coincide.
   - En el piloto, el 20 % de las ofertas no encajó en ninguno de esos 54 roles: QA, UX, Scrum Master, consultor ERP,
     soporte, embebidos, etc.
   - Hace falta un **catálogo nuevo** (≈ 80-120 roles en español), que puede partir de esos 54.
5. **La asignación actual de oferta a carrera no sirve para un rol.** `job_offer_alignment` asocia cada oferta con
   4,5 carreras en promedio, y 49 577 ofertas quedan asociadas a las 9. El indicador necesita una carrera principal
   por rol, decidida sobre el catálogo y revisada por una persona.
6. **Las competencias de las mallas existen, pero son amplias.**
   - Son 77, vinculadas a 109 cursos y a las 9 carreras.
   - Ejemplo: "C2 · Programar aplicaciones web, móviles y empresariales" cubre casi todo lo técnico de Desarrollo de
     Software. En el piloto recibió 290 de los 1 186 vínculos.
   - Conectar requisitos con competencias es posible, pero el resultado será grueso. En una revisión manual del piloto:
     60 % de vínculos correctos, 24 % parciales y 16 % incorrectos.
   - Recomendación: vincular una sola vez el **catálogo** de requisitos (no cada oferta), con revisión humana.
7. **Los números de los mockups son mucho más altos que los reales.** Por ejemplo, "Excel avanzado 79 %". En las
   ofertas reales con texto completo, lo más pedido es "trabajo en equipo" (40 %) y "comunicación" (38 %), y lo técnico
   más pedido, SQL (21 %). Además, el porcentaje depende mucho del tipo de texto: las habilidades blandas aparecen en
   el 40 % de las ofertas con texto completo, pero solo en el 3 % de las que traen un extracto. Las páginas deben
   decir sobre cuántas ofertas se calcula cada porcentaje.

---

## 2. Qué datos existen hoy

### 2.1 Ofertas: estado TI y textos

Total: 418 451 ofertas. Según el histórico clasificado:

| Estado | Ofertas |
|---|---|
| TI | 224 754 |
| No TI | 177 177 |
| Dudosas | 16 520 |

**Cobertura de los textos en las ofertas TI, por fuente.** Se consideró "texto útil": descripción de 200
caracteres o más, requisitos de 50 o más, funciones de 50 o más. Se limpió el HTML.

| Fuente | Ofertas TI | Algún texto | Requisitos | Habilidades | Descripción | Funciones | Texto ≥ 1 000 car. | Solo título | Nivel (seniority) |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| **Todas** | **224 754** | **32 %** | 32 % | 7 % | 0 % | **0 %** | **3 %** | **68 %** | 29 % |
| Adzuna | 128 804 | 35 % | 35 % (extracto de 500 car.) | 5 % | 0 % | 0 % | 0 % | 65 % | 29 % |
| reed | 32 393 | 0 % | 0 % | 0 % | 0 % | 0 % | 0 % | 100 % | 22 % |
| Jooble | 21 503 | 100 % | 100 % (extracto de ~300 car.) | 43 % | 0 % | 0 % | 0 % | 0 % | 25 % |
| LinkedIn (2024) | 13 461 | 0 % | 0 % | 0 % | 0 % | 0 % | 0 % | 100 % | 61 % |
| Computrabajo | 12 488 | 0 % | 0 % | 0 % | 0 % | 0 % | 0 % | 100 % | 19 % |
| Arbeitnow | 9 980 | 55 % | 55 % (texto completo) | 0 % | 0 % | 0 % | 55 % | 45 % | 29 % |
| Get on Board | 4 531 | 10 % | 0 % | 0 % | 10 % | 0 % | 4 % | 90 % | 37 % |
| Remotive | 722 | 100 % | 100 % (texto completo) | 93 % | 0 % | 0 % | 100 % | 0 % | 55 % |
| Greenhouse, Jobicy, USAJOBS, RemoteOK, Wantedly | 872 | 0-100 % | | | | | | | |

**Por semestre (ofertas TI).** El crecimiento confiable empieza en 2025-s2.

| Semestre | Ofertas TI | Algún texto | Texto ≥ 1 000 car. | Solo título | Nivel conocido |
|---|---:|---:|---:|---:|---:|
| 2024-s1 | 8 586 (casi todo LinkedIn) | 1 % | 0 % | 99 % | 81 % |
| 2024-s2 | 1 456 | 34 % | 0 % | 66 % | 20 % |
| 2025-s1 | 3 894 | 45 % | 0 % | 55 % | 27 % |
| 2025-s2 | 63 667 | 50 % | 1 % | 49 % | 30 % |
| 2026-s1 | 71 858 | 25 % | 2 % | 75 % | 30 % |
| 2026-s2 (hasta el 24-11) | 68 913 | 29 % | 6 % | 71 % | 21 % |
| Antes de 2024 y sin fecha | ≈ 6 380 | | | | |

**Ofertas TI por fuente y semestre.** La mezcla de fuentes cambia mucho de un semestre a otro.

| Fuente | 2024-s1 | 2024-s2 | 2025-s1 | 2025-s2 | 2026-s1 | 2026-s2 |
|---|---:|---:|---:|---:|---:|---:|
| Adzuna | 213 | 1 414 | 3 002 | 39 015 | 45 130 | 38 748 |
| reed | 0 | 1 | 25 | 4 689 | 10 135 | 17 542 |
| Jooble | 0 | 36 | 713 | 13 757 | 6 997 | 0 |
| LinkedIn | 8 370 | 0 | 0 | 0 | 0 | 0 |
| Computrabajo | 0 | 0 | 0 | 3 563 | 5 508 | 3 417 |
| Arbeitnow | 0 | 0 | 0 | 453 | 1 926 | 7 601 |
| Get on Board | 3 | 4 | 154 | 1 224 | 1 796 | 1 350 |

Qué significa:

- **`functions` / `functions_headline` están vacías en el 100 % de la copia de producción.** El código que las llena
  (Get on Board, Greenhouse, Jobicy, RemoteOK, Wantedly, USAJOBS; migraciones `2026_11_17_*`) todavía no está en
  producción. Además, solo llena ofertas nuevas.
- **`description` está vacía en el 99,8 %.** Adzuna, Jooble, reed y USAJOBS guardan su extracto en `requirements`. La
  descripción completa de Computrabajo y Greenhouse llegará con el despliegue, y solo para ofertas nuevas.
- **`skills` (7 %), `education_level` (3 %) y `experience_level` (7 %)** casi no sirven. `seniority` tiene dato en el
  29 %.
- **Perú:** desde julio de 2025 hay 2 042 ofertas peruanas (1 824 de Computrabajo y 218 de Get on Board), y solo 24
  tienen texto.
- **Títulos:** las 224 754 ofertas TI tienen **89 925 títulos distintos** (60 261 aparecen en 2026). Los 5 154 títulos
  con 5 o más ofertas cubren 114 429 ofertas (51 %). Agrupar por título, como en la clasificación TI, ahorra mucho.

### 2.2 Roles: `tech_positions`

| Tabla | Filas | Estado |
|---|---:|---|
| `tech_positions` | 54 | Roles en inglés con su categoría ("Desarrollo de Software", "Ciberseguridad"…). Todos activos |
| `career_tech_position` | 54 | Cada rol, con una sola carrera |
| `tech_position_job_offer` | 27 243 | 26 932 ofertas. Se llenó **una sola vez** (23-01-2026) con `SyncCareerRolesService`, que busca el nombre exacto en inglés dentro del título |

Calidad:

- Solo el ~12 % de las ofertas TI tiene un rol.
- Un título en español ("Desarrollador Backend", "Analista Programador") no coincide.
- "Software Engineer" se lleva 6 838 ofertas de todo tipo.
- No hay roles para QA, UX, soporte, ERP, producto, gestión, embebidos, etc.
- En el piloto, la IA no encontró un rol adecuado entre los 54 en el 20 % de las ofertas.

**Conclusión:** sirve como semilla, no como catálogo. Se propone un catálogo nuevo (`job_roles`) que parta de esos 54
roles, traducidos y completados.

### 2.3 Carreras, cursos y competencias

| Tabla | Filas | Estado |
|---|---:|---|
| `careers` | 9 activas | Arquitectura de Datos, Ciberseguridad, Ciencia de Datos e IA, Computación en la Nube, Desarrollo de Software, Redes y Comunicaciones, Sistemas de Información, Ingeniería de Sistemas y Tecnologías de Información |
| `courses` / `career_course` | 123 / 327 | Mallas cargadas para las 9 carreras (31 a 53 cursos por carrera) |
| `competencies` | 77 | 6-11 por carrera, con nombre, descripción y categoría. **`embedding` vacío en las 77** |
| `competency_course` | 497 | Las 77 competencias, vinculadas con 109 cursos |
| `competency_market_entity` | 159 | Competencia ↔ tecnología/lenguaje: 99 de las mallas y 60 inferidas. Útil para el mapeo por reglas |
| `competency_job_offer` | 3 975 | Ofertas encontradas por búsquedas de texto (nov-2025 a feb-2026). Cobertura muy baja: no sirve |
| `syllabus` | 533 (529 procesados) | Sílabos con contenido: permitirían un mapeo más fino que las competencias (por curso) |
| `pe_alignment_*` | 77 / 1 | Alineamiento de competencias (un año). No es reutilizable para esto |
| `market_entity_career` | 675 | Entidad ↔ carrera |
| `job_offer_alignment` | 1 081 742 | Oferta ↔ carrera, por las entidades. **4,5 carreras por oferta en promedio; 49 577 ofertas con las 9.** No sirve para asignar un rol a una carrera |

**Conclusión:** las competencias están cargadas y vinculadas a cursos y carreras. Son amplias, lo que limita el detalle
de la pestaña "Sin match ISIL" (sección 5.4).

### 2.4 Habilidades ya asociadas a las ofertas (sin IA)

`technology_job` (2,29 M), `language_job` (293 mil), `methodology_job` y `certification_job` ya vinculan las ofertas
con las entidades activas del Observatorio. Las alimentan los scrapers con el matcher estricto de los rankings. **Sirven
directamente para "las 3 habilidades principales por rol" y para los requisitos técnicos**, sin costo de IA (sección 6).

### 2.5 Tendencias

| Tabla | Estado |
|---|---|
| `entity_trends` + staging | 95 511 reportes: 10 201 relevantes, 82 003 ruido y 3 307 dudosos. El 98 % es de 2026, así que no hay serie histórica. Son por entidad (tecnología, lenguaje, certificación), no por rol. Ninguna metodología quedó como relevante (Scrum, Agile, Design Thinking: 0) |
| `macro_trends` | 36 macrotendencias, todas de 2026-T1. Casi todas sobre certificaciones |
| `global_trends` | 5 680 elementos (GitHub, Stack Overflow 2021-2025, Product Hunt, Hacker News…). Popularidad de tecnologías, no de empleos |
| `trend_market_signals` | 132 señales de 2026 (certificación, lenguaje y tecnología) |
| `trend_topics` | 42 temas de búsqueda |

**Conclusión:** las tendencias permiten decir si las tecnologías de un grupo de ofertas tienen reportes relevantes.
**No dan proyecciones de empleo a 10 años.**

---

## 3. Indicador 1: Hallazgos por rol (imagen 01)

**A. Qué necesita y qué existe**

| Elemento del mockup | De dónde sale | Estado |
|---|---|---|
| Rol | Título de la oferta → catálogo de roles | Falta el catálogo; se asigna con IA, por título |
| Carrera ISIL del rol | Carrera principal (y opcionalmente una secundaria) del rol en el catálogo | Se decide una vez por rol, con revisión |
| Número de ofertas | Ofertas TI del rol en el periodo | Real |
| Nivel (junior / semi senior / senior) | Título y texto, con la IA; `seniority` como apoyo (84 % de coincidencia con la IA cuando tiene dato) | Real, con mucho "sin dato" en las ofertas con solo título (59 %) |
| Crecimiento | Participación del rol entre semestres | Real desde 2025-s2, con advertencias (sección 5.3) |
| 3 habilidades principales | Pivotes existentes (`technology_job`, `language_job`, …) | Real, sin IA |
| Filtro por carrera | Carrera del rol | Viable |
| "Oportunidad emergente" | Roles sin carrera ISIL en el catálogo | Real. En el piloto, 11 de 300 (3,7 %) → ≈ 8 000 ofertas TI |

**B. Qué falta:** el catálogo de roles, con su carrera, y la asignación de cada título a un rol. Nada más.

**Tarjetas con datos reales.** El rol se tomó con reglas simples sobre el título (la versión final usaría el catálogo),
y las habilidades, de los pivotes existentes. Periodo: jul-2025 a nov-2026. Crecimiento = variación de la
participación del rol entre las ofertas TI de 2025-s2 y 2026-s1, los dos semestres completos.

| Carrera | Rol | Ofertas TI | Nivel por el título | Crecimiento | Habilidades principales (% de las ofertas del rol) |
|---|---|---:|---|---:|---|
| Desarrollo de Software | Desarrollador Full Stack | 13 587 | 33 % senior/líder · 2 % semi senior · 2 % junior · 62 % sin dato | ▲ 36 % | JavaScript (11 %) · TypeScript (10 %) · Python (6 %) |
| Desarrollo de Software | Desarrollador Backend | 6 902 | 42 % senior · 2 % junior · 55 % sin dato | ▲ 58 % | Python (9 %) · Java (7 %) · FastAPI (7 %) |
| Ciencia de Datos e IA | Ingeniero de IA / Machine Learning | 6 511 | 32 % senior · 14 % junior · 54 % sin dato | ▲ 49 % | scikit-learn (11 %) · Pandas (9 %) · NumPy (9 %) |
| Ciencia de Datos e IA | Analista de Datos / BI | 3 139 | 21 % senior · 12 % junior · 67 % sin dato | ▼ 21 % | DAX (19 %) · Power BI (15 %) · Tableau (13 %) |
| Computación en la Nube | Ingeniero DevOps / SRE | 10 717 | 33 % senior · 8 % junior · 58 % sin dato | ▲ 38 % ⚠ | DevOps (18 %) · Prometheus (14 %) · Ansible (12 %) |
| Tecnologías de Información | Soporte TI / Mesa de ayuda | 1 870 | 8 % senior · 17 % junior · 75 % sin dato | ▲ 9 % | Active Directory (16 %) · Windows Server (12 %) · Hyper-V (9 %) |
| Oportunidad emergente | Diseñador UX/UI | 1 606 | 41 % senior · 3 % junior · 57 % sin dato | ▼ 27 % | Design Thinking (19 %) · CSS (17 %) · HTML (15 %) |
| Oportunidad emergente | Ingeniero Embebido / Electrónico | 1 552 | 34 % senior · 4 % junior · 62 % sin dato | ▼ 16 % | C++ (21 %) · MATLAB (13 %) · Linux (8 %) |

⚠ El salto de DevOps se debe en buena parte a búsquedas nuevas, no al mercado (sección 1, punto 3).

Observaciones:

- Los porcentajes de habilidades son más bajos que en el mockup (79 %): solo se cuenta una habilidad si la oferta la
  menciona, y el 68 % no trae texto. Las habilidades de las ofertas con solo título vienen del título o de la búsqueda.
- El nivel aparece como "sin dato" en más de la mitad de las ofertas. Es mejor mostrar la distribución ("40 % senior,
  10 % junior, 50 % sin dato") que una sola etiqueta.
- Los títulos genéricos dudosos (Product Manager, Business Analyst: 16 520 ofertas) no entran mientras no se revisen.

---

## 4. Indicador 2: Requisitos y funciones (imágenes 02 y 03)

**A. Qué necesita y qué existe**

| Elemento | De dónde sale | Estado |
|---|---|---|
| Requisitos normalizados con tipo (técnico, blando, formación, experiencia; se sugiere sumar idioma y certificación) | Título + requisitos + descripción + habilidades + funciones | Solo el 32 % de las ofertas TI tiene texto, y el 3 % trae texto completo |
| Funciones normalizadas | Lo mismo | Hoy solo salen bien del 3 % con texto completo (en el piloto: 5 funciones por oferta con texto completo y 1,4 con extracto) |
| % de ofertas que piden el requisito | Ofertas con texto del periodo | Viable si el denominador son las ofertas con texto, separado por tipo de texto |
| Variación | Entre semestres | Débil: pocas ofertas con texto completo por semestre (≈ 700 en 2025-s2 y ≈ 4 000 en 2026-s2) |
| Conexión con competencias | Catálogo de requisitos → 77 competencias | Falta: se construye una vez, con revisión |
| Filtro por carrera | Carrera del rol de la oferta (indicador 1) | Viable |

**B. Qué falta**

1. **Texto en las ofertas peruanas y latinoamericanas.**
   - El despliegue pendiente de los scrapers (detalle de Computrabajo, contenido de Greenhouse, descripción completa y
     funciones de Get on Board) lo resuelve solo para las ofertas **nuevas**.
   - Para el histórico de Computrabajo habría que descargar el detalle por URL. Un aviso viejo puede ya no existir: hay
     que medir cuántos siguen en línea.
   - reed tiene un endpoint de detalle con la descripción completa (por verificar).
   - Adzuna solo entrega el extracto por API.
2. Un **catálogo de requisitos y de funciones** normalizados: "Git", "Trabajo en equipo", "3-4 años de experiencia"…
3. La **relación requisito/función → competencia**.

**Tarjetas con datos reales del piloto.** Son 190 ofertas TI con texto y la normalización es aproximada. Sirven para
ver la forma del indicador; la muestra es chica.

*Requisitos más pedidos, todas las carreras.* Se muestran por separado, porque el tipo de texto cambia mucho el
resultado:

| # | Requisito | Tipo | Ofertas con texto completo (100) | Ofertas con extracto (90) |
|---|---|---|---:|---:|
| 1 | Trabajo en equipo / colaboración | Blando | 40 % | 3 % |
| 2 | Comunicación | Blando | 38 % | — |
| 3 | SQL | Técnico | 21 % | 8 % |
| 4 | Inglés | Idioma | 18 % | — |
| 5 | CI/CD | Técnico | 17 % | — |
| 6 | Título universitario (computación o afín) | Formación | 16 % | — |
| 7 | 5+ años de experiencia | Experiencia | 16 % | 8 % |
| 8 | JavaScript / TypeScript | Técnico | 14 % | 9 % |
| 9 | Python | Técnico | 12 % | 12 % |
| 10 | Java | Técnico | — | 12 % |

*Desarrollo de Software* (94 ofertas con texto): JavaScript/TypeScript 19 % · SQL 16 % · Java 16 % · APIs REST 15 % ·
Comunicación 14 % · Trabajo en equipo 13 % · React 13 % · Python 13 % · 5+ años 13 % · Git 12 %.

*Funciones → competencias.* Ejemplo real (Remotive, "Backend Engineer"):

- "Diseñar e implementar APIs escalables" → C2
- "Realizar pruebas de integración" → C5
- "Mentorear a desarrolladores junior" → C7
- "Mantenerse actualizado en tendencias tecnológicas" → sin competencia

*Sin match ISIL.* Requisitos técnicos sin competencia en el piloto:

- automatización low-code (n8n, Zapier, Make);
- Unity / realidad virtual;
- RTOS y C embebido;
- colas de mensajería (RabbitMQ);
- asistentes de código con IA (Copilot, Claude Code, Cursor);
- Microsoft Access;
- centros de contacto (Genesys).

Con un catálogo revisado, esta lista sería la parte más útil para las mallas.

---

## 5. Indicador 3: Indicios para una nueva carrera (imagen 04)

### 5.1 Qué sería real, qué estimado y qué externo

| Elemento del mockup | Tipo de dato | Cómo se obtiene |
|---|---|---|
| Ofertas sin carrera ISIL | **Real** | Ofertas TI cuyo rol no tiene carrera (indicador 1). Piloto: 3,7 % → ≈ 8 000 ofertas |
| Roles emergentes | **Real** | Roles del catálogo sin carrera |
| Agrupación en una "posible carrera" | **Estimado** (propuesta automática) | Grupos de roles emergentes con requisitos parecidos, nombrados por IA y revisados por una persona |
| Crecimiento | **Real con advertencias** | Variación semestral de la participación (5.3). Anual desde enero de 2027 |
| Tendencias relacionadas | **Real** | Reportes relevantes de las tecnologías más pedidas por el grupo. Ejemplos: Rust 53, Figma 37, UiPath 32, C++ 24 |
| Roles de egreso | **Real** | Los roles del grupo |
| Base curricular sugerida | **Estimado** | Requisitos y funciones más pedidos por el grupo (indicador 2). La IA los puede redactar como sugerencia |
| Superposición con carreras actuales | **Estimado** | % de los requisitos principales del grupo que ya cubren las competencias de cada carrera (5.4) |
| Score de oportunidad | **Índice calculado** (estimado) | Fórmula transparente sobre datos reales. Por ejemplo: 40 % volumen + 30 % crecimiento + 20 % tendencias relevantes + 10 % (1 − superposición). Se muestra su desglose |
| Proyección a 10 años | **Externo** | No existe en la base. Fuentes posibles: proyecciones de empleo de EE. UU. a 10 años (BLS, 2024-2034), *Future of Jobs* del Foro Económico Mundial (2025-2030), estudios de demanda de Perú (MTPE/INEI) cuando existan. Carga manual, con fuente y fecha visibles. **Si no se carga, no se muestra** |

### 5.2 Tarjetas con datos reales

Los candidatos salen de los roles sin carrera del piloto y se cuentan con reglas de título. No hay score todavía,
porque faltan la superposición y el catálogo.

| Posible carrera (propuesta) | Ofertas TI (jul-2025 a nov-2026) | Variación semestral | Roles de egreso | Habilidades más pedidas | Tendencias relevantes |
|---|---:|---:|---|---|---|
| Diseño de experiencia y producto digital | 1 606 UX/UI + 1 276 Product Owner/Manager de TI (+ 1 069 de producto dudosas) | ▼ 27 % (UX) · ▼ 37 % (producto) | Diseñador UX/UI, Product Owner, Product Manager | Design Thinking, CSS, HTML; Scrum, Kanban | Figma: 37 |
| Sistemas embebidos y electrónica | 1 552 | ▼ 16 % | Ingeniero embebido, firmware, FPGA | C++, MATLAB, Linux, Rust | Rust: 53 · C++: 24 |
| Automatización (RPA / low-code) | 925 (hoy con carrera "Desarrollo de Software" en el piloto) | ▲ 6 % | Desarrollador RPA, Automation Developer | Ansible, UiPath, Python | UiPath: 32 · Power Automate: 10 |

Lectura honesta:

- Con datos propios, ninguno de estos grupos crece. La caída de UX y de Scrum Master (▼ 70 %) se debe sobre todo a
  que esas ofertas llegan por búsquedas de metodologías y tecnologías que cambiaron, no a un mercado que se achica.
- El indicador sirve para **detectar** grupos sin cobertura ISIL, no para afirmar que una carrera tendrá demanda
  dentro de 10 años. Para eso hacen falta fuentes externas y un estudio aparte. El propio mockup lo advierte.

### 5.3 Cómo calcular el crecimiento con datos desde 2024

- **No usar 2024 ni 2025-s1.** 2024 es casi solo un conjunto de LinkedIn y 2025-s1 tiene 3 894 ofertas.
  Compararlos con 2026 daría crecimientos enormes y falsos.
- **Medir participación, no volumen.** El volumen total cambia con los scrapers. La medida es la participación del
  rol entre las ofertas TI del semestre: (ofertas del rol / ofertas TI) frente al semestre anterior.
- **Panel constante.** Calcular la variación solo con las fuentes y búsquedas presentes en los dos semestres. Así se
  quita el efecto de "empezamos a buscar Ansible".
- **Mínimo de casos.** No mostrar el crecimiento de un rol con menos de ~100 ofertas en alguno de los dos semestres,
  ni de un requisito con menos de ~50 ofertas con texto.
- **Confiabilidad:**
  - media para los roles grandes;
  - baja para los roles chicos y para los requisitos;
  - el crecimiento anual estará disponible desde enero de 2027 (2026-s2 frente a 2025-s2);
  - con 3 semestres no se puede proyectar una tendencia.

### 5.4 Superposición y "Sin match"

- Se calcula sobre el catálogo de requisitos ya vinculado a competencias: cada requisito cubierto o no por cada
  carrera.
- Como las competencias son amplias, la superposición tenderá a ser alta en todo lo técnico. Lo que no cubre ninguna
  carrera es, sobre todo, lo nuevo: low-code, IA generativa aplicada, embebidos, XR.
- Para más detalle, el mismo mapeo se puede hacer contra los **sílabos** (533, con contenido) en vez de las 77
  competencias. Decisión 6.

---

## 6. Cómo extraer requisitos, funciones y roles

### 6.1 Opciones comparadas

| Opción | Rol y nivel | Requisitos técnicos | Blandos, formación, experiencia, idioma | Funciones | Costo | Precisión esperada |
|---|---|---|---|---|---|---|
| **Reglas y diccionarios** | Regular: los títulos son muy variados, en 5 idiomas | **Buena**: ya existe el matcher de entidades de los rankings | Baja-media: experiencia e idioma, con expresiones regulares; los blandos, difícil | Mala | 0 | Técnicos: alta. Lo demás: baja |
| **IA para todo** | Buena | Buena, pero repite lo que el matcher ya hace | Buena | Buena | ≈ 20 USD el histórico | Ver piloto |
| **Mezcla (recomendada)** | IA por título, con catálogo cerrado | Pivotes existentes (gratis) + IA solo en las ofertas con texto completo | IA en las ofertas con texto completo; reglas para experiencia e idioma en los extractos | IA en las ofertas con texto completo | ≈ 9 USD el histórico | La mejor relación costo/calidad |

### 6.2 Patrón de ahorro (el mismo de la clasificación TI)

1. **Roles por título.**
   - Se usa `TitleKey`, y la decisión por título la heredan las ofertas nuevas con el mismo título.
   - 89 925 títulos TI → 1 800 peticiones de 50 títulos, con Batch API (−50 %).
   - Los títulos genéricos ("Senior Engineer", "Developer II") con texto pasan a una pasada por oferta.
2. **Requisitos y funciones por oferta**, solo para las que tienen texto. Petición de 10 ofertas; texto completo de
   hasta 6 000 caracteres (en el piloto, el corte en 2 500 dejó ofertas "incompletas").
3. **Normalización del catálogo** (no por oferta):
   - los textos libres extraídos ("Conocimiento en Git", "Manejo de Git en Bitbucket") se agrupan en un elemento
     canónico ("Git");
   - primero por reglas: el mismo matcher de entidades;
   - el resto, con IA en lotes de 100 textos distintos;
   - y revisión en el módulo.
4. **Vínculo elemento canónico → competencia**: una vez por elemento (≈ 1 000-2 000 elementos) y no por oferta, con
   sugerencia de IA y revisión humana. Lo nuevo se vincula cuando aparece.
5. **Staging del histórico.** Se corre en la copia local, como en el Bloque 11, y en producción solo se cruzan los
   resultados. Lo nuevo de cada día va por llamadas directas dentro de `jobs:run-all`, con un tope por corrida.

### 6.3 Costo estimado de la IA (gpt-4.1-mini; Batch API para el histórico)

Calibrado con el piloto: ≈ 240 tokens de entrada y ≈ 220 de salida por oferta con texto, más las instrucciones.

| Parte | Volumen | Histórico | Mensual (lo nuevo) |
|---|---|---:|---:|
| Rol y nivel por título | 89 925 títulos → 1 800 peticiones | ≈ 3,2 USD | ≈ 0,4 USD (≈ 5 000 títulos nuevos al mes, en directo) |
| Requisitos y funciones, texto completo | ≈ 6 700 ofertas (hoy) | ≈ 4,6 USD | ≈ 1-2,8 USD (700-2 000 ofertas al mes, según el despliegue de los scrapers) |
| Requisitos y funciones, extractos (opcional) | ≈ 65 000 ofertas | ≈ 10-11 USD | ≈ 1 USD |
| Normalización del catálogo | ≈ 45 000 textos distintos | ≈ 0,9 USD | < 0,1 USD |
| Vínculo con competencias | ≈ 1 500 elementos | ≈ 0,1 USD | < 0,05 USD |
| Propuestas de nueva carrera (redacción) | Pocas llamadas | < 0,05 USD | < 0,05 USD |
| **Total recomendado (sin extractos)** | | **≈ 9 USD** | **≈ 1,5-3,5 USD** |
| **Total con extractos** | | **≈ 20 USD** | **≈ 2,5-4,5 USD** |

Recomendación: **no pasar los extractos por la IA.** En el piloto, un extracto dio 2,1 requisitos por oferta, casi
todos técnicos, y esos ya los capturan los pivotes sin costo. Los porcentajes de blandos y funciones saldrían solo de
las ofertas con texto completo, con el denominador visible.

### 6.4 Mapeo a competencias: opciones y precisión

| Método | Cómo | Precisión esperada |
|---|---|---|
| Coincidencia de texto | Palabras del requisito frente al nombre y la descripción de la competencia | Baja (< 50 %): las competencias son frases generales |
| Reglas por entidad | Requisito = tecnología/lenguaje → `competency_market_entity` (159 vínculos existentes) | Alta en lo que cubre; cubre solo lo técnico conocido |
| Embeddings | Similitud entre requisito y competencia (`embedding` está vacío; habría que calcularlo, con costo mínimo) | Media (≈ 60-70 %); confunde las competencias de carreras vecinas |
| IA por oferta (lo que hizo el piloto) | La IA elige los códigos en cada oferta | 60 % correcta, 24 % parcial, 16 % incorrecta (revisión de 45 vínculos al azar). Además, 48 vínculos vinieron mal formados (números de carrera en vez de códigos) |
| **IA sobre el catálogo + revisión (recomendado)** | Una sugerencia por elemento canónico, aprobada o corregida en el módulo | La que deje la revisión (≈ 1 500 decisiones, una sola vez) |

---

## 7. Prueba piloto

### 7.1 Qué se hizo

- **Muestra:** 300 ofertas TI (según el staging), elegidas al azar por estrato.

  | Tipo de texto | Ofertas | Fuentes |
  |---|---:|---|
  | Texto completo | 100 | Arbeitnow 50, Remotive 25, Get on Board 15, Jobicy 5, Wantedly 5 |
  | Extracto | 90 | Adzuna 50, Jooble 40 |
  | Solo título | 110 | reed 30, Computrabajo 35, LinkedIn 2024 25, Adzuna 20 |

- **Una sola llamada por oferta** (10 ofertas por llamada) extrae:
  - el rol en español libre y el rol del catálogo actual;
  - la carrera principal y una secundaria;
  - el nivel;
  - hasta 12 requisitos con su tipo y hasta 8 funciones, cada uno con sus códigos de competencia.

  Las instrucciones incluían las 9 carreras, las 77 competencias y los 54 roles actuales.
- **Costo real: 0,119 USD.**
  - 30 llamadas directas (sin Batch API).
  - Tokens: 150 679 de entrada (49 920 en caché) y 46 160 de salida.
  - Duración: 10 min.
- **No se escribió nada en la base.**
  - Resultados: `piloto/resultados_piloto.json`.
  - Scripts: `piloto/piloto_extraccion.php`, `piloto/cobertura.php` y `piloto/roles_por_titulo.php`. Son de solo
    lectura y sirven de referencia; no son código del sistema.

### 7.2 Resultados

| | Texto completo (100) | Extracto (90) | Solo título (110) |
|---|---:|---:|---:|
| Requisitos por oferta | 5,9 | 2,1 | 0 |
| Funciones por oferta | 5,0 | 1,4 | 0 |
| Tipos de requisito | 296 técnicos, 130 blandos, 93 de experiencia, 32 de formación, 30 de idioma, 5 de certificación | 147 técnicos, 26 de experiencia, 12 blandos | — |
| Nivel "sin dato" | 0 % | 33 % | 59 % |
| Sin rol en el catálogo actual (54 roles) | 16 % | 24 % | 21 % |
| Sin carrera ISIL | 1 % | 6 % | 5 % |
| Requisitos con al menos una competencia | 71 % | 75 % | — |

Otros hallazgos:

- **Carreras asignadas:**

  | Carrera | Ofertas |
  |---|---:|
  | Desarrollo de Software | 154 |
  | Ingeniería de Sistemas | 36 |
  | Ciencia de Datos e IA | 18 |
  | Ciberseguridad | 18 |
  | Arquitectura de Datos | 18 |
  | Sistemas de Información | 17 |
  | Tecnologías de Información | 14 |
  | Computación en la Nube | 11 |
  | Redes y Comunicaciones | 3 |
  | Ninguna | 11 |

- **Roles en texto libre:** **227 nombres distintos en 300 ofertas** ("Ingeniero de Datos" e "Ingeniero de Datos
  Senior" quedan separados). Confirma que hace falta un catálogo cerrado.
- **Requisitos en texto libre:** 748 textos distintos. Hace falta normalizarlos.
- **Nivel:** coincide con la columna `seniority` en 66 de 79 casos (84 %). Las diferencias suelen ser errores de la
  columna; por ejemplo, "Senior System Administrator" figura como junior.

### 7.3 Ejemplos reales de lo extraído

**[185441] Backend Engineer (Remotive, texto completo)**

- Rol: Desarrollador Backend.
- Catálogo actual: Backend Developer.
- Carrera: Desarrollo de Software (también Ingeniería de Sistemas).
- Nivel: semi senior.
- Requisitos:
  - Programación en C# y .NET 8 · técnico · C2
  - Experiencia con servicios en la nube AWS o Azure · técnico · C4, CN8
  - Conocimiento básico de Python · técnico · C2
  - Pruebas de integración · técnico · C5
  - Metodologías ágiles · blando (debería ser técnico) · C7
  - Docker y Kubernetes (preferible) · técnico · CN6
  - Terraform o infraestructura como código · técnico · CN6
  - Título universitario en computación o afines · formación · —
- Funciones:
  - Diseñar e implementar APIs escalables · C2
  - Desarrollar módulos reutilizables · C2
  - Realizar pruebas de integración · C5
  - Asistir en lanzamientos y soporte · C5
  - Mentorear a desarrolladores junior · C7
  - Mantenerse actualizado en tendencias · —

**[682712] Analista de Datos / Data Analyst (Get on Board, texto completo, en español)**

- Rol: Analista de Datos.
- Catálogo actual: Data Analyst.
- Carrera: Ciencia de Datos e IA (también Arquitectura de Datos).
- Nivel: junior.
- Requisitos:
  - Formación en Computación, Data Science, Estadística o afín · formación
  - Dominio de SQL · técnico · CD2
  - Power BI u otras herramientas de visualización · técnico · CD4
  - Python para análisis · técnico · CD7
  - Bases de datos y ETL/ELT · técnico · CD6
  - Estadística descriptiva y predictiva · técnico · CD3, CD4
  - Interés en IA generativa · técnico · CD9
  - Capacidad analítica · blando
  - Comunicación con usuarios técnicos y no técnicos · blando
  - Trabajo colaborativo · blando

  Los cuatro últimos, en el piloto, se vincularon con CD5, una competencia técnica: es un vínculo dudoso.

**[215572] ERP Consultant Microsoft Dynamics 365 Business Central (Arbeitnow, texto completo, en alemán)**

- Rol: Consultor ERP.
- Catálogo actual: ERP Analyst.
- Carrera: Sistemas de Información.
- Nivel: senior.
- Requisitos:
  - 5+ años de experiencia en consultoría ERP · experiencia
  - Microsoft Dynamics 365 Business Central · técnico
  - Estudios en informática empresarial o similar · formación
  - Orientación al cliente · blando
  - Alemán B2 · idioma
- Funciones:
  - Asesorar clientes en Dynamics 365
  - Planificar y gestionar proyectos ERP
  - Configurar Dynamics 365 según requerimientos
  - Capacitar usuarios
  - Apoyar la preventa
- ⚠ Error de formato: la IA puso el número de carrera (9) en lugar del código de competencia.

**[162331] Senior Full-Stack Engineer (Node.js TypeScript) (Adzuna, extracto de 512 caracteres)**

- Rol: Desarrollador Full Stack.
- Nivel: senior.
- Requisitos:
  - Full Stack con Node.js y TypeScript · técnico · C2
  - Git · técnico · —
- Funciones:
  - Desarrollar software full stack con Node.js y TypeScript · C2

Es todo lo que da un extracto.

**[46] "Urgente Programador de Software" (Computrabajo, solo título)**

- Rol: Desarrollador de Software.
- Carrera: Desarrollo de Software.
- Nivel: sin dato.
- Ni requisitos ni funciones.

**[203417] Senior Quant Developer (Python) (reed, solo título)**

- Rol: Desarrollador Cuantitativo (Python).
- Carrera: Ciencia de Datos e IA (también Desarrollo de Software).
- Nivel: senior.

### 7.4 Errores y dudas encontrados

1. **Roles demasiado específicos o con el nivel dentro del nombre** ("Ingeniero de Datos Senior", "Consultor ERP
   Microsoft Dynamics 365 Business Central"). Solución: catálogo cerrado; el nivel, aparte.
2. **Requisitos agrupados** ("Java, Spring Boot, Apache Kafka" en uno solo; nueve habilidades blandas en un solo
   elemento). Solución: una regla en el prompt y la normalización posterior.
3. **Vínculos a competencias perezosos o forzados.**
   - Un "Senior UI/UX Engineer" tuvo los 11 elementos vinculados a TI5.
   - Habilidades blandas vinculadas a "C7 · Gestionar proyectos con metodologías ágiles" o a CD5.
   - 48 vínculos con formato incorrecto.

   Solución: no vincular por oferta, sino el catálogo, con revisión.
4. **Texto cortado.** El límite de 2 500 caracteres dejó 20 ofertas con la duda "texto incompleto". Subir a 6 000.
5. **Carreras "comodín".** Ingeniería de Sistemas y Tecnologías de Información aparecen como segunda carrera de casi
   todo. Hay que definir qué roles son propios de cada una (decisión 2).
6. **Nivel con errores aislados** ("Full Stack Engineer" → practicante, sin motivo en el texto).
7. **Ofertas en 5 idiomas** (inglés, alemán, español, italiano, japonés). La IA las normalizó bien al español.

---

## 8. Diseño propuesto (no se desarrolla todavía)

### 8.1 Tablas nuevas

| Tabla | Para qué | Filas estimadas |
|---|---|---:|
| `job_roles` | Catálogo: nombre en español, familia, carrera principal, carrera secundaria (opcional), emergente sí/no, activo y fecha de revisión. Parte de `tech_positions` | 80-120 |
| `job_title_roles` | Decisión vigente por título (`title_key`): rol, nivel, confianza, versión del prompt, modelo, lote, origen (IA o manual). Las ofertas nuevas con el mismo título la heredan. Igual que `ai_title_classifications` | ≈ 90 000 |
| `job_offer_roles` | Excepción por oferta (títulos genéricos con texto) | ≈ 5 000 |
| `requirement_items` | Catálogo canónico de requisitos y funciones: nombre, clase (requisito o función), tipo, entidad del Observatorio si es técnica, estado de revisión | 1 000-2 000 |
| `requirement_item_aliases` | Texto extraído normalizado → elemento canónico | ≈ 45 000 |
| `job_offer_requirements` | Oferta ↔ elemento (requisito o función), con su origen (pivote o IA) | ≈ 80 000 (IA) + los de los pivotes, que se leen de las tablas existentes |
| `requirement_item_competency` | Elemento ↔ competencia, con origen (regla, IA o manual) y revisado sí/no | ≈ 2 000 |
| `role_indicator_period` | Precálculo por semestre (y foto mensual) × carrera × rol: ofertas, participación, variación, niveles, habilidades principales | Miles |
| `requirement_indicator_period` | Precálculo por semestre × carrera (o todas) × elemento: ofertas con texto, %, variación, tipo de texto | Decenas de miles |
| `career_signal_proposals` | Propuestas de nueva carrera por periodo: grupo de roles, componentes del score, roles, base curricular, superposición por carrera, texto de la IA, revisión | Decenas |
| `external_projections` (opcional) | Proyecciones externas cargadas a mano: fuente, fecha, rol u ocupación, horizonte, valor | Decenas |

Se reutilizan:

- `ai_prompts` / `ai_prompt_versions`, con dos tipos nuevos: "rol" y "requisitos";
- `ai_batches`, `ai_batch_requests` y `ai_runs`, con su costo;
- el módulo "Clasificación con IA", con pestañas nuevas para revisar roles y el catálogo de requisitos;
- `TitleKey`;
- el `BatchRunner` (modo staging incluido).

`job_offers` no cambia (`ALTER` reconstruye la tabla por el índice FULLTEXT). Todo se une por `title_key` e `id`.

### 8.2 Integración con lo diario (sin Jobs ni colas nuevas)

- **`jobs:run-all`**, después de `ai:classify`, agrega dos comandos de consola con llamadas directas y un tope por
  corrida, como `ai:classify`:
  1. `roles:classify`: títulos TI nuevos sin rol.
  2. `requirements:extract`: ofertas TI nuevas con texto completo, más el vínculo de los alias nuevos.
- **Histórico**: `roles:classify-history` / `requirements:extract-history` con `--staging --submit/--collect`, en la
  copia local, como en el Bloque 11. En producción solo se cruzan los resultados.
- **`indicators:refresh-all`** agrega `indicators:refresh-roles`. Recalcula el semestre en curso y el anterior, con
  reemplazo en transacción, como los rankings: nunca se ve vacío ni a medias.
- Las páginas leen solo las tablas `*_indicator_period`, sin cálculo en vivo.

### 8.3 Pestañas y filtros de los mockups

| Elemento | ¿Viable? | Comentario o alternativa |
|---|---|---|
| Hallazgos: tarjetas, filtro por carrera, ofertas por rol | Sí | Con todas las ofertas TI |
| Hallazgos: nivel | Sí, con "sin dato" | Mostrar la distribución, no una sola etiqueta |
| Hallazgos: crecimiento | Parcial | Variación semestral de la participación con panel constante; "anual" desde enero de 2027; sin flecha si hay pocas ofertas |
| Hallazgos: 3 habilidades | Sí | De los pivotes existentes, sin IA |
| Requisitos → competencias | Sí, sobre las ofertas con texto | Indicar "% de N ofertas con texto completo"; filtro por tipo de texto o, al menos, la advertencia |
| Tipos (técnico, blando, formación, experiencia) | Sí | Se sugiere sumar "idioma" y "certificación" (en el piloto, 30 y 5 menciones en 100 ofertas) |
| Variación de cada requisito | Débil | Solo para los requisitos con ≥ 50 ofertas con texto en ambos semestres |
| Funciones → competencias | Sí, más delgado | Casi solo de las ofertas con texto completo (≈ 4 000 en 2026-s2) |
| Sin match ISIL | Sí | La pestaña más útil; depende del catálogo revisado. Más detalle si se mapea a sílabos |
| Matriz de oportunidad | Sí, si se define | Propuesta: eje X = demanda (% de ofertas), eje Y = variación, color = cubierto o no por ISIL, tamaño = ofertas |
| Perfil por nivel | Parcial | Requisitos por nivel, solo con las ofertas que tienen nivel y texto (texto completo: 100 % con nivel) |
| Filtro por carrera en requisitos | Sí | Por la carrera del rol de cada oferta |
| Indicios: ofertas sin carrera, roles emergentes, roles de egreso | Sí | Datos reales |
| Indicios: crecimiento anual | No todavía | Variación semestral hasta enero de 2027 |
| Indicios: score de oportunidad | Sí, como índice | Con el desglose visible; no es una probabilidad |
| Indicios: base curricular y superposición | Sí, estimado | Desde el catálogo de requisitos y las competencias |
| Indicios: proyección a 10 años | Solo externo | Carga manual con fuente; si no hay fuente, no se muestra |

---

## 9. Plan por fases

| Fase | Qué entrega | Depende de | IA |
|---|---|---|---:|
| **0. Requisito previo** | Cruce del histórico de la clasificación TI en producción (`ai:apply-staging`) y despliegue de los scrapers con descripción y funciones (GLPI consolidado) | Pendiente actual | — |
| **1. Catálogo de roles** | Propuesta de ≈ 100 roles en español con su carrera, generada con IA sobre los 5 154 títulos con más ofertas (51 % de las ofertas TI) y revisada por la usuaria | Decisiones 1-2 | < 0,5 USD |
| **2. Hallazgos por rol** | Rol y nivel de todo el histórico (staging + cruce); lo nuevo, a diario; página con tarjetas, filtro por carrera, emergentes, niveles, variación semestral y habilidades de los pivotes | Fase 1 | ≈ 3 USD + 0,4 USD/mes |
| **3. Requisitos y funciones** | Extracción en las ofertas con texto completo; catálogo canónico; vínculo con competencias revisado; pestañas Requisitos, Funciones, Sin match, Matriz y Perfil por nivel | Fase 2 (carrera por oferta) | ≈ 6 USD + 1-3 USD/mes |
| **4. Indicios para una nueva carrera** | Grupos de roles emergentes, score con desglose, base curricular sugerida, superposición; proyección externa opcional | Fases 2 y 3 | < 0,1 USD |
| **Paralelo (sin IA)** | Más texto: medir y, si conviene, descargar el detalle del histórico de Computrabajo; evaluar el detalle de reed. Más texto = mejor indicador 2 | Despliegue de los scrapers | — |

Lo rápido es la fase 2, porque solo necesita el título. La fase 3 depende de tener más texto y de la revisión del
catálogo; su calidad mejora con cada mes de ofertas nuevas con descripción.

**Costo total de IA estimado:**

- único: **≈ 9-10 USD** sin los extractos, o ≈ 20 USD con ellos;
- mensual: **≈ 1,5-3,5 USD**.

---

## 10. Decisiones que necesito de ti

1. **Catálogo de roles:** ¿se crea uno nuevo en español (`job_roles`) partiendo de los 54 de `tech_positions`, o se
   amplía `tech_positions`? Recomendado: uno nuevo; `tech_positions` queda como está.
2. **Carrera por rol:**
   - ¿una carrera principal y una secundaria opcional?
   - ¿qué hacer con Ingeniería de Sistemas y Tecnologías de Información, que en el piloto aparecen como segunda
     opción de casi todo?
   - Recomendado: principal obligatoria y secundaria opcional; que la usuaria defina qué roles son propios de esas
     dos carreras.
3. **Requisitos con poco texto:** ¿aceptas que "Requisitos y funciones" se calcule solo con las ofertas que traen
   texto (hoy 1 de cada 3 y casi nada de Perú), con el denominador visible? ¿O prefieres esperar a tener varios meses
   de ofertas nuevas con descripción?
4. **Extractos:** ¿pasar también los extractos de Adzuna y Jooble por la IA (+ ≈ 11 USD) o solo el texto completo?
   Recomendado: solo el texto completo; lo técnico de los extractos ya lo dan los pivotes.
5. **Crecimiento:** ¿aceptas "variación semestral de la participación" con panel constante, en lugar de "crecimiento
   anual", hasta enero de 2027?
6. **Detalle del mapeo:** ¿contra las 77 competencias (más simple, más grueso) o también contra los sílabos y cursos
   (más fino, más trabajo de revisión)?
7. **Proyección a 10 años:** ¿cargamos una fuente externa (BLS, Foro Económico Mundial u otra que prefieras) o se
   quita del indicador?
8. **Ofertas dudosas** (Product Manager, Business Analyst genéricos: 16 520): ¿quedan fuera hasta revisarlas, como en
   los rankings? Recomendado: sí.
9. **Revisión humana:** ¿quién revisa el catálogo de roles (≈ 100) y los vínculos requisito → competencia
   (≈ 1 500)? Es lo que más determina la calidad.
10. **Presupuesto de IA:** ¿≈ 10 USD únicos y ≈ 3 USD al mes están bien? ¿El histórico se corre en staging local, como
    en el Bloque 11?

---

## 11. Decisiones tomadas (2026-12-01)

1. **Catálogo de roles nuevo**, en español. Los 54 roles de `tech_positions` son solo el punto de partida.
2. Cada rol tiene **una carrera principal y una secundaria opcional**. El mapeo lo propone el equipo técnico (incluidos
   Ingeniería de Sistemas y Tecnologías de Información) y lo revisa el área usuaria.
3. **"Requisitos y funciones" se calcula solo con las ofertas que traen texto**, mostrando siempre sobre cuántas.
4. Los extractos de Adzuna y Jooble **no** pasan por la IA.
5. **Variación semestral** en lugar de crecimiento anual, hasta enero de 2027.
6. Los requisitos se vinculan con las **77 competencias**, a nivel de **catálogo** (una vez por requisito). Los
   sílabos quedan para después.
7. **Se quita la proyección a 10 años.** No se muestran datos simulados.
8. **Las ofertas dudosas quedan fuera** hasta que se revisen.
9. La revisión del catálogo de roles y de los vínculos la hace **el área usuaria**, con un Excel que se descarga y se
   vuelve a cargar desde el módulo.
10. Presupuesto aprobado. **El histórico se procesa en la copia local, en staging**, como la clasificación TI.

Prioridad agregada: que Computrabajo guarde la descripción y las funciones. Avance de la fase 1 y de Computrabajo:
`FASE1_ROLES.md`.
