# Indicador de funciones: revisión y propuesta

Fecha: 2026-12-08. **Solo revisión: no se creó código, tablas ni migraciones, y no se llamó a ninguna API de IA ni a
sitios externos.**

Base consultada: **`observatorio_2`** (localhost:3306), solo con lecturas. `observatorio_4`, la copia usada en
`ANALISIS.md`, no existe en este equipo; la usuaria eligió `observatorio_2`.
- Tiene 418 528 ofertas, el catálogo de 93 roles, el staging de la clasificación TI y lo importado en la fase 2 de
  fuentes.
- Las ofertas son una copia de producción hasta el 24-11-2026, más las importaciones locales del 6-12.

Criterio de "oferta TI", el mismo de Hallazgos por rol:
- `TiTitles`: `ti_status = ti` o, en la copia, la decisión del staging;
- sin dudosas;
- sin las variantes marcadas como duplicadas (`duplicate_of_id`).

Scripts de solo lectura: `f2.php` a `f8.php`, en el scratchpad de la sesión (no son código del sistema).

---

## 1. Definición del indicador

**Lo que ya está definido** (`ANALISIS.md` §4, §8.3 y §11; Bloque 12 de `PLAN_RANKINGS.md`; mockups 02 y 03):

- **Ubicación.** Las funciones son una pestaña, **"Funciones → competencias"**, de la página **"Requisitos y
  funciones"** (Roles y Competencias). No son una página aparte.
- **Para quién.** El área académica de ISIL. La página muestra "requisitos y funciones consolidados de las ofertas,
  conectados con las carreras ISIL y las competencias de sus mallas".
- **Qué mide.** Funciones normalizadas → % de las ofertas que las piden → competencia ISIL (de las 77) vinculada.
  - Filtro por carrera, a través del rol de la oferta.
  - El vínculo con la competencia se hace a nivel de catálogo, una vez por función, y lo revisa el área usuaria.
- **Reglas ya decididas (§11):**
  - se calcula **solo con las ofertas que traen texto**, mostrando siempre sobre cuántas;
  - variación **semestral**;
  - dudosas fuera;
  - sin extractos de Adzuna ni Jooble en la IA;
  - revisión en Excel por el área usuaria;
  - histórico en staging local.
- **Variación.** Solo cuando la función tiene ≥ 50 ofertas con texto en ambos semestres (§8.3).

**Lo que falta definir:** los mockups solo dibujan la pestaña de Requisitos. No están definidos el contenido de la
pestaña de funciones, el nivel de agrupación de una "función", el umbral mínimo ni el tratamiento de los idiomas.

**Propuesta para completar la definición:**

> **Funciones más demandadas.** % de las ofertas TI con funciones del periodo que incluyen cada función normalizada,
> para todas las carreras o una carrera ISIL, a través del rol de la oferta.
>
> Cada fila muestra:
> - la función, redactada en español con la forma "verbo + objeto", por ejemplo «Diseñar y mantener pipelines de datos»;
> - su familia de roles;
> - la competencia ISIL vinculada, o «Sin competencia ISIL»;
> - el % y la variación semestral (solo con ≥ 50 ofertas en ambos semestres);
> - y siempre el N: «sobre 1 240 ofertas con funciones».
>
> Las funciones sin competencia alimentan la pestaña «Sin match ISIL». Por nivel («Perfil por nivel»), solo cuando
> haya N suficiente.
>
> Se oculta toda función con menos de 20 ofertas en el periodo y filtro elegidos.

---

## 2. Cobertura de datos

### 2.1 Lo que ya está en la base local

`functions` está **vacía en todas las ofertas históricas**: el 0 % de 222 mil ofertas TI. Las únicas funciones
guardadas son de las fuentes de la fase 2, importadas el 6-12:

| Fuente | Ofertas | Con funciones | Origen | Idioma | Forma | Mediana |
|---|---:|---:|---|---|---|---|
| Ashby | 20 | 20 | heurística | inglés | lista | ≈ 2 300 car., 18 ítems |
| SmartRecruiters | 20 | 20 | campo propio (`jobDescription`) | inglés / español | lista o prosa | ≈ 1 000 car., 11 ítems |
| Working Nomads | 20 | 15 | heurística | inglés | lista | ≈ 680 car., 6 ítems |
| Lever | 19 | 14 | campo propio (lista) | español / portugués | lista | ≈ 790 car., 8 ítems |
| Hireline | 19 | 13 | heurística | español | lista | ≈ 840 car., 10 ítems |
| Bundesagentur | 20 | 7 | heurística | alemán | lista | ≈ 950 car., 8 ítems |
| Workable | 11 | 5 | heurística | inglés | lista | ≈ 580 car., 7 ítems |

Todas siguen en `ti_status = pendiente`: `ai:classify` todavía no las clasificó. Por mes:
- 2026-11: 18 ofertas TI con funciones;
- 2026-12: 13;
- todos los meses anteriores: 0.

**Funciones que se pueden sacar sin IA del texto ya guardado.** Es la misma heurística `FunctionsSection`, aplicada
sobre `requirements` o `description` de las ofertas TI con ≥ 800 caracteres. Se simuló, sin guardar nada:

| Fuente | Ofertas TI con texto completo | Sección de funciones encontrada | Por semestre | Encabezados más comunes |
|---|---:|---:|---|---|
| Arbeitnow | 5 468 | **1 725 (31,5 %)** | 2025-s2: 167 · 2026-s1: 822 · 2026-s2: 736 | Aufgaben, What you'll do, Responsibilities |
| Remotive | 718 | **129 (18 %)** | casi todo 2025-s2 | Responsibilities, What you'll do |
| Jobicy | 17 | 15 (88 %) | 2026-s2 | What you'll do, Key responsibilities |
| Get on Board | 249 | 0 | — | su texto no tiene encabezados; GoB entrega las funciones en un campo aparte de la API |

**Histórico total recuperable sin IA: ≈ 1 870 ofertas TI**, casi todas de Europa y EE. UU.: Arbeitnow es alemana y
Remotive es remota. Otras **≈ 4 600 ofertas** (Arbeitnow 3 743, Remotive 589, Get on Board 249) tienen texto completo
sin una sección reconocible; de esas, las funciones solo saldrían con IA. Del histórico de Perú no hay nada: el
Computrabajo histórico no tiene texto, y su detalle solo sigue en línea 4 a 6 semanas.

### 2.2 Lo que llegará con el despliegue del GLPI

La extracción ya programada (Computrabajo, Get on Board, Greenhouse, Jobicy, RemoteOK, Wantedly, USAJOBS) solo
aplica a las ofertas **nuevas**. Proyección con los volúmenes TI recientes de la copia y la tasa esperada por fuente:

| Fuente | Ofertas TI al mes (jun-oct 2026) | Cómo trae las funciones | Tasa esperada | Ofertas TI con funciones al mes |
|---|---:|---|---|---:|
| Computrabajo | ≈ 760 (**≈ 97 de Perú**) | heurística sobre el detalle | 5 de 6 en la prueba en vivo | ≈ 600-650 (≈ 80 de Perú) |
| Get on Board | ≈ 310 (≈ 8 de Perú) | campo `functions` de la API | sin medir (alta: es un campo del aviso) | ≈ 200-300 |
| Greenhouse | ≈ 45 | heurística sobre el contenido | sin medir (Ashby/Workable: 45-100 %) | ≈ 25-40 |
| Jobicy | ≈ 10 | heurística | 88 % (medido) | ≈ 9 |
| RemoteOK, Wantedly, USAJOBS | < 5 en conjunto | campo propio | alta | < 5 |
| **Subtotal GLPI** | | | | **≈ 850-1 000** |
| Fuentes de la fase 2 (ya en el código) | por medir tras el primer llenado | campo propio o heurística | 35-100 % según la fuente | **≈ 1 000-2 500** (estimado, a confirmar en 2-4 semanas) |

Ofertas TI con funciones:
- **por semestre: ≈ 11 000-20 000** desde 2027-s1, frente a ≈ 1 900 del histórico;
- **de Perú: ≈ 80-100 al mes, unas 500 por semestre.** Alcanza para "todas las carreras", pero es poco para cortar
  por carrera y país a la vez.

Las tasas de Get on Board, Greenhouse y RemoteOK se pueden medir antes del despliegue con `jobs:test-source`, sin
costo de IA (unas 10 peticiones por fuente, con las pausas de cada sitio). **No se hizo**: necesita tu aprobación.

---

## 3. Calidad

Los 10 ejemplos por fuente están en el **Anexo**. Se quitaron correos, teléfonos y URL. De Get on Board, Greenhouse,
RemoteOK, Wantedly y USAJOBS no hay ejemplos locales; para tenerlos hay que esperar el despliegue o aprobar la
medición en vivo (§2.2). De Computrabajo solo está el ejemplo del fixture de la prueba (`tests/Fixtures`).

| Problema | Dónde se vio | Gravedad | Cómo tratarlo |
|---|---|---|---|
| **Requisitos bajo un encabezado de funciones** | Ashby ("Open Application": «5+ years working…» bajo *Responsibilities*), Working Nomads («Ability to…, Competence in…»), Workable | Media (≈ 10-20 % de las ofertas de esas fuentes) | Filtro por línea (años de experiencia, «ability to», «experience with», «you have») y descartar la oferta si más de la mitad son requisitos. La IA también puede marcar «no es función» |
| **Prosa introductoria o de la empresa** en vez de lista | SmartRecruiters (`jobDescription` empieza con «We're looking for…», «Role mission»), Remotive (#6, #7: descripción de la empresa), Arbeitnow (#5, #9: «Deine Mission…») | Media | Descartar líneas sin verbo de acción o con más de 300 caracteres; en SmartRecruiters usar solo la parte desde «Key Responsibilities» si existe |
| **Subtítulos como ítems** | Jobicy («Security Operations & Incident Response», «Risk Management»), Ashby («Coding:», «Data Stores:») | Baja | Línea corta sin verbo seguida de ítems → subtítulo, se descarta |
| **Varios idiomas** | Inglés (mayoría), alemán (Arbeitnow, Bundesagentur), español (Hireline, Lever, Computrabajo), portugués (Lever) | Baja para la IA, alta para reglas | El catálogo va en español; la asignación con IA es independiente del idioma. Por reglas (sin IA) no se puede normalizar |
| **Funciones idénticas en varias ofertas** | Ashby: «Adobe Multi-Solution Architect» ×3 y «Senior Full-stack» México/Colombia; Workable US/EMEA | Media: infla el % | Contar por vacante: `duplicate_of_id` ya marca las variantes de región. Las repeticiones con el mismo título dentro de una fuente siguen contando: está pendiente de tu decisión con I+D y **no se cambió** |
| **Entidades HTML** (`&amp;`, `&#x26;`) | Jobicy, Arbeitnow | Baja | Decodificar al segmentar |
| **Texto en minúsculas** | Remotive (el texto histórico se guardó así) | Baja | Ninguna para la IA; solo afecta la lectura |
| **Ofertas no TI con funciones** | SmartRecruiters (Business Developer de ventas, programador de PLC) | Se filtra | Ya las excluye el criterio TI (`ai:classify`, dudosas fuera) |
| **Emojis y numeración** | Lever («✔️», «1.») | Baja | Limpieza al segmentar |

**Fuentes de mejor calidad:** Hireline, Lever, Computrabajo (fixture) y Working Nomads. Son listas limpias de
«verbo + objeto», y las tres primeras están en español.

---

## 4. Método propuesto

Es el mismo patrón que el catálogo de roles y la clasificación TI:
- un catálogo cerrado y revisado por personas;
- la IA solo elige del catálogo;
- se reutiliza la decisión por texto repetido;
- el histórico va en staging local;
- lo diario va en `jobs:run-all`, sin Jobs ni colas nuevas.

**Paso 1. Segmentar y limpiar (sin IA, código).** Cada `functions` se parte en ítems, uno por línea:
- se quitan viñetas, emojis y entidades;
- se descartan subtítulos, prosa larga y líneas de requisitos (§3);
- cada ítem queda con un hash del texto normalizado, para no clasificar dos veces el mismo texto.

Mediana esperada: 6-10 ítems por oferta.

**Paso 2. Catálogo de funciones (IA una vez, más revisión).**
- Muestra estratificada de ≈ 4 000 ítems distintos, por las 12 familias del catálogo de roles y por idioma.
- La IA propone **≈ 150-250 funciones canónicas** en español («Diseñar y desarrollar APIs y servicios backend»,
  «Administrar redes y equipos de comunicaciones», «Atender incidencias de soporte TI»…). Cada una con su familia
  principal y hasta 2 competencias sugeridas de las 77.
- El área usuaria revisa con el mismo flujo de Excel del catálogo de roles: desplegables, vista previa y aplicar con
  historial.
- **Conviene esperar 2-4 semanas de Computrabajo tras el despliegue**, para que el catálogo incluya el vocabulario de
  las ofertas peruanas y no solo el de Europa y EE. UU.

**Paso 3. Asignación ítem → función (IA con catálogo cerrado).**
- Lotes de 50 ítems. Se envía el catálogo (en caché) más el ítem y el título de la oferta.
- Respuesta: id de la función, confianza, o 0 = «otra» con un nombre propuesto, como en roles.
- La asignación **no depende del rol de la oferta.** Así, si el catálogo de roles cambia en la revisión, no hay que
  reasignar las funciones. El rol y la carrera se cruzan recién en el precálculo.
- Un mismo texto se asigna una vez y lo heredan todas las ofertas que lo repiten (hash).

**Paso 4. Vínculo función → competencia.** Una vez por función del catálogo, con la sugerencia del paso 2 y la
revisión del área usuaria (decisión 6 de §11).

**Paso 5. Precálculo** en `indicators:refresh-all`, por semestre × (todas | carrera) × función:
- ofertas con funciones (N) y ofertas con la función, contadas por vacante;
- % y variación;
- con un umbral mínimo.

**Encaje con lo ya diseñado.** `ANALISIS.md` §8.1 propone un catálogo común `requirement_items` con clase «requisito»
o «función». Recomiendo usarlo con clase «función»: así la parte de requisitos reutiliza las mismas tablas, el mismo
flujo y la misma revisión.

**Alternativa más barata, no recomendada como única:** similitud con embeddings contra el catálogo
(text-embedding-3-small, ≈ 0,02 USD el histórico) y IA solo para lo dudoso. Confunde funciones vecinas (≈ 60-70 % en
`ANALISIS.md` §6.4). Puede servir como prefiltro si el volumen diario crece mucho.

### 4.1 Costo estimado

Precios de gpt-4.1-mini por millón de tokens: 0,40 de entrada y 1,60 de salida; Batch API −50 %; entrada en caché 0,10.
- Calibrado con los 4 lotes reales de roles (2-3 dic): 9,58 M tokens de entrada y 1,70 M de salida, por 3,28 USD.
- Por ítem: ≈ 35 tokens de entrada y ≈ 10 de salida, más el catálogo (≈ 3 000 tokens) en caché.

| Parte | Volumen | Costo | Cuándo |
|---|---|---:|---|
| Propuesta del catálogo de funciones | ≈ 4 000 ítems distintos, ≈ 20 peticiones directas | ≈ 0,2-0,4 USD | Una vez |
| Vínculo función → competencia (sugerencia) | ≈ 200 funciones | < 0,05 USD | Una vez |
| Validación (repetición de 1 000 ítems, dos corridas) | 2 000 ítems | ≈ 0,1 USD | Una vez |
| **Histórico** sin IA de extracción (≈ 1 900 ofertas, ≈ 14 000 ítems) | Batch | **≈ 0,4-0,5 USD** | Una vez |
| *Opcional:* extraer funciones con IA de las ≈ 4 600 ofertas con texto completo sin sección | Batch, ≈ 1 500 tokens de entrada por oferta | ≈ 2,5-3 USD | Una vez |
| **Diario** (≈ 2 000-3 500 ofertas TI con funciones al mes, ≈ 14 000-25 000 ítems, menos los textos repetidos) | Directo, con caché | **≈ 0,7-1,5 USD/mes** | `jobs:run-all` |
| **Total único** | | **≈ 0,8-1 USD** (≈ 3,5-4 USD con la extracción opcional) | |

Este costo está dentro de lo aprobado en `ANALISIS.md` (≈ 6 USD únicos y 1-3 USD/mes para requisitos y funciones
juntos). Nada se ejecuta sin tu aprobación previa del monto exacto: se calcularía con un `--estimate` sobre los datos
reales, como en `roles:catalog`.

### 4.2 Validación

1. **Segmentación.** Revisión manual de 100 ofertas al azar, estratificadas por fuente. Meta: ≥ 90 % de los ítems son
   funciones de verdad.
2. **Conjunto de referencia.** 300 ítems estratificados (fuente, idioma, familia), etiquetados por el área usuaria.
   Metas:
   - ≥ 85 % de acierto en la función;
   - ≥ 95 % en la familia;
   - «otra» < 15 %.
3. **Estabilidad.** Los mismos 1 000 ítems en dos corridas. Metas: ≥ 85 % iguales en la función y ≥ 95 % en la familia.
   Con roles fue 88 %; si no se alcanza, el indicador muestra la familia y despliega las funciones.
4. **«Otra».** Revisión mensual de los nombres propuestos con más ofertas; los que se repiten pasan al catálogo.
5. **Sesgo de fuente.** Se muestra la mezcla de fuentes y países de cada periodo junto al N. Antes de 2027-s1 domina
   Arbeitnow, alemana.

---

## 5. Dependencias con el catálogo de roles y su asignación

| Necesita | Para qué | Estado | ¿Bloquea? |
|---|---|---|---|
| Catálogo de 93 roles **aprobado** | Familias para estratificar el catálogo de funciones; carrera de cada rol para el filtro por carrera | Los 93 siguen en «propuesto», sin revisión del área usuaria | Bloquea el **filtro por carrera** y la versión final. **No bloquea** proponer el catálogo de funciones ni asignarlas: la asignación no depende del rol |
| Rol de cada oferta (histórico) | Cruce oferta → carrera en el precálculo | En `observatorio_2` ya hay **89 515 títulos asignados por IA** (4 lotes, 2-3 dic, 3,28 USD) con el catálogo sin aprobar. En producción no se aplicó | Si el catálogo cambia en la revisión, basta volver a asignar los títulos de los roles tocados. Funciones no se reasigna |
| Rol de las ofertas **nuevas** (`roles:classify` en `jobs:run-all`) | Las fuentes nuevas casi no tienen rol: Ashby 1 de 20, SmartRecruiters 1 de 20, Lever 6 de 19, Hireline 5 de 19 | Pendiente (Bloque 12, punto 3) | Bloquea el filtro por carrera de lo diario |
| Clasificación TI de lo nuevo (`ai:classify`) | Denominador de ofertas TI | Funciona; las ofertas de la fase 2 están «pendiente» hasta la próxima corrida | No |
| Cruce del histórico TI en producción (`ai:apply-staging`) | Que producción use el mismo criterio TI | Pendiente (requisito previo, fase 0) | Bloquea el pase a producción, no el trabajo local |
| Despliegue del GLPI con las funciones | Volumen y texto de Perú | Pendiente | Bloquea la calidad del catálogo (vocabulario peruano) y el indicador con N útil |
| Decisión sobre repetidos dentro de una fuente (I+D) | Contar por vacante | Pendiente; no se tocó | Afecta los % |
| Revisión de vínculos función → competencia | Columna de competencia y «Sin match ISIL» | Aún no existe | Bloquea esas dos vistas |

---

## 6. Plan por etapas

| Etapa | Qué | Depende de | IA | ¿Se puede ya? |
|---|---|---|---:|---|
| **0. Datos** | Desplegar el GLPI. A las 2 y 4 semanas, medir en producción la cobertura de funciones por fuente y país, con un script de solo lectura. *Opcional:* medir ya Get on Board, Greenhouse y RemoteOK con `jobs:test-source` (sin IA) | Tu GLPI | 0 | **Sí** (la medición en vivo, con tu aprobación) |
| **1. Limpieza** | Segmentador de ítems con filtros de requisitos, prosa y subtítulos (§3), con pruebas unitarias sobre los ejemplos del anexo. Corrección de SmartRecruiters (solo la parte de funciones). Sin tablas: un comando de diagnóstico | Aprobación de código | 0 | **Sí** |
| **2. Catálogo de funciones** | Propuesta con IA sobre ≈ 4 000 ítems; Excel para el área usuaria; vínculo sugerido con las competencias | Etapa 1; 2-4 semanas de Computrabajo; aprobación del costo (≈ 0,3 USD) | ≈ 0,3-0,5 USD | Después del despliegue |
| **3. Tablas y asignación** | Migración (`requirement_items` con clase función, asignación por hash de texto, oferta ↔ función, función ↔ competencia); `functions:classify-history --staging` (histórico) y `functions:classify` en `jobs:run-all` | Catálogo de funciones revisado | ≈ 0,5 USD + ≈ 1 USD/mes | Después de la etapa 2 |
| **4. Precálculo y página** | Indicador en `indicators:refresh-all`; pestaña «Funciones → competencias» con N, umbral y variación; luego «Sin match ISIL» | Etapa 3. Para el filtro por carrera: catálogo de roles aprobado y `roles:classify` diario | 0 | Vista «todas las carreras» tras la etapa 3; el filtro por carrera, tras la aprobación de roles |
| *Opcional* | Extracción con IA de las ≈ 4 600 ofertas con texto completo sin sección | Tu decisión | ≈ 2,5-3 USD | Cuando quieras |

**Decisiones que necesito:**
1. ¿Apruebas la definición propuesta en §1? En particular, umbral de 20 ofertas, % por vacante y redacción en español.
2. ¿El catálogo de funciones va en `requirement_items` con clase «función» (recomendado) o en tablas propias?
3. ¿Mido ya Get on Board, Greenhouse y RemoteOK con `jobs:test-source`? Sin IA, unas 10 peticiones por fuente.
4. ¿Empiezo la etapa 1 (segmentador y diagnóstico, sin tablas) mientras se despliega el GLPI?
5. ¿Esperamos 2-4 semanas de Computrabajo antes de proponer el catálogo (recomendado), o lo propongo ya con lo que hay?
6. ¿Incluimos la extracción opcional con IA de las ≈ 4 600 ofertas sin sección (≈ 3 USD)? Agrega histórico, pero
   solo de Europa y EE. UU.

---

## Anexo: ejemplos de funciones por fuente

Recortes de hasta 420 caracteres; los ítems van separados por «·». Se quitaron correos, teléfonos y URL. «Guardado»
es lo que hay en `functions`. «Simulado» es lo que daría la heurística sobre el texto ya guardado, sin escribir nada.

#### Computrabajo (fixture de la prueba `ComputrabajoDetailTest`, 1 ejemplo; no hay funciones guardadas en la base)

| # | Encabezado | Funciones (recorte) |
|---|---|---|
| 1 | Principales funciones | Diseñar y lidera soluciones serverless de alta disponibilidad y rendimiento en AWS, utilizando Java 21 con Maven, AWS Lambdas, Step Functions y API Gateway… · Definir soluciones y arquitecturas aplicando principios de Clean Code, DDD, Arquitectura Hexagonal… · Gestionar el ciclo de vida del código fuente utilizando repositorios Git… · Acompañar y mentorizar técnicamente a los Software Engineers del equipo… |

**Sin ejemplos locales:** Get on Board, Greenhouse, RemoteOK, Wantedly y USAJOBS (ver §2.2).

#### Ashby (guardado, 10 ejemplos)

| # | Título | Origen · encabezado | Funciones (recorte) |
|---|---|---|---|
| 1 | DevOps Engineer - Open Application | heuristic · Responsibilities | 5+ years working on software development and DevOps practices professionally. · The ability to design and implement scalable, secure, and automated infrastructure using tools like Terraform, CloudFormation, and Ansible. · Solid experience with containerization and orchestration tools like Docker, Kubernetes, and Helm. · Strong understanding of CI/CD pipelines and tools like Jenkins, GitLab CI, and GitHub Actions. · E… |
| 2 | Adobe Multi-Solution Architect (Firefly / GenStudio / Commerce) - Advertising | heuristic · Responsibilities | Design and implement solutions to resolve Marketing or Care-based challenges using Adobe solutions, with particular emphasis on Firefly, GenStudio, Content Supply Chain, and Adobe Commerce (Magento). · Assess and audit existing client digital ecosystems to recommend optimizations based on communicated client objectives, proven past successes, and industry best practices. · Design relevant multi-channel/multi-tactic a… |
| 3 | Senior Full-stack Engineer (React/Node) (Backend-Focused) - Real Estate - Mexico/Remote | heuristic · Responsibilities | Own the full lifecycle of product features, from database schema design and backend implementation to frontend delivery and production monitoring. · Design, build, and maintain scalable event-driven and distributed systems with strong guarantees around reliability and data consistency. · Develop and optimize complex PostgreSQL queries, migrations, and transactional workflows for high-performance financial operations.… |
| 4 | Senior Backend Engineer – Live Events & Ticketing SaaS | heuristic · Responsibilities | Design, build, and maintain high-throughput backend services and public-facing REST APIs on a multi-tenant platform with end-to-end ownership. · Embed deep observability into all design phases using structured logging, time-series metrics, data capture, and proactive Grafana and PagerDuty alerting. · Lead code reviews, champion resilient architectural patterns, and continuously optimize database schema design and sys… |
| 5 | Adobe Multi-Solution Architect (Firefly / GenStudio / Commerce) - Advertising | heuristic · Responsibilities | Design and implement solutions to resolve Marketing or Care-based challenges using Adobe solutions, with particular emphasis on Firefly, GenStudio, Content Supply Chain, and Adobe Commerce (Magento). · Assess and audit existing client digital ecosystems to recommend optimizations based on communicated client objectives, proven past successes, and industry best practices. · Design relevant multi-channel/multi-tactic a… |
| 6 | Senior Full-stack Engineer (React/Node) (Backend-Focused) - Real Estate - Colombia/Remote | heuristic · Responsibilities | Own the full lifecycle of product features, from database schema design and backend implementation to frontend delivery and production monitoring. · Design, build, and maintain scalable event-driven and distributed systems with strong guarantees around reliability and data consistency. · Develop and optimize complex PostgreSQL queries, migrations, and transactional workflows for high-performance financial operations.… |
| 7 | Data Engineer - Open Application | heuristic · Responsibilities | 5+ years working on the role professionally. · Coding: · Coding Python and use in data processing solutions and related data technologies like Pandas, and PySpark. · Consume data from different sources like REST APIs. · Data Stores: · Work with relational and non-relational data stores (like: HBASE, Cassandra or MongoDB; S3, blobs). · Consumption; · Design. · Data Streams (Kafka, Kinesis, Flume,) and message queuing … |
| 8 | Forward Deployed Engineer - Truelogic Software | heuristic · What you will do | Partner with customers to understand workflows, technical environments, and success criteria · Support pre-sales discovery and technical solution shaping · Design and prototype AI-native applications and agents · Build and deploy production-ready systems · Integrate with APIs, enterprise systems, and customer environments · Troubleshoot issues and unblock adoption · Translate business needs into executable technical … |
| 9 | Adobe Multi-Solution Architect (Firefly / GenStudio / Commerce) - Advertising | heuristic · Responsibilities | Design and implement solutions to resolve Marketing or Care-based challenges using Adobe solutions, with particular emphasis on Firefly, GenStudio, Content Supply Chain, and Adobe Commerce (Magento). · Assess and audit existing client digital ecosystems to recommend optimizations based on communicated client objectives, proven past successes, and industry best practices. · Design relevant multi-channel/multi-tactic a… |
| 10 | Quality Engineer (Automation JS/TS) - Software Industry | heuristic · Responsibilities | Design and execute backend, API, integration, functional, and regression tests, validating REST APIs, authentication flows, data integrity, and error handling. · Perform database validation using SQL queries and troubleshoot backend defects through application logs, network traces, API responses, and database records. · Build and maintain scalable, reusable test automation frameworks using Playwright with JavaScript/… |

#### SmartRecruiters (guardado, 10 ejemplos)

| # | Título | Origen · encabezado | Funciones (recorte) |
|---|---|---|---|
| 1 | Programador de Maquinas Especiales | field ·  | Realizar la programación de Controladores Lógicos Programables (PLC), Computadoras Industriales (IPC), Interfaces Hombre-Máquina (HMI) y equipos especiales de control destinados a la construcción, modificación, integración y automatización de maquinaria, equipos y dispositivos especiales. · Liderar y coordinar la fase de programación en proyectos de servicios y procesos especiales, garantizando el cumplimiento de los… |
| 2 | SAP O2C consultant (S4 Public Cloud) | field ·  | Process lead role for SAP Sales & Distribution (Order Management, Pricing, Invoicing and Related Master Data) · Proactively supports the business processes with issue identification and resolution, and process optimization. · Proactively analyze the evolving SAP capabilities to meet the business requirements and work with key users to implement the process in the organization. · Identify cross-functional topics and e… |
| 3 | SQUAD LEADER & SAP SD / O2C FUNCTIONAL SPECIALIST -36858 | field ·  | Act primarily as Squad Leader, driving priority alignment, planning and coordination of squad deliveries, with a focus on business value, quality and predictability. In a secondary and complementary capacity, act as an SAP SD / Order-to-Cash (O2C) functional specialist, supporting solution decisions and complex requirements while maintaining squad leadership as the primary focus. · Specialist career-track position wi… |
| 4 | SR SAP SUCCESSFACTORS EMPLOYEE CENTRAL (EC) ANALYST - 36517 | field ·  | We are seeking a SAP SuccessFactors Employee Central (EC) Analyst to support and enhance our global HR systems, ensuring system stability, efficient operations, and continuous improvement. · Key Responsibilities · Provide functional and technical support for SAP SuccessFactors EC and SAP HCM. · Investigate and resolve incidents, including configuration and integration issues. · Participate in EC implementation, rollo… |
| 5 | INGENIERO (A) ESPECIALISTA EN SISTEMAS DE VISION Y LASER | field ·  | Diseñar, desarrollar, optimizar y mantener los sistemas de visión artificial y tecnología láser de la planta, asegurando la precisión, calidad y continuidad del proceso de manufactura de componentes electrónicos automotrices. El/La titular es responsable de liderar la resolución de problemas técnicos complejos y ejecutar proyectos de mejora continua, garantizando el cumplimiento estricto de los estándares de la indus… |
| 6 | SAP Process Coordinator - M2S | field ·  | Lead and support production related business processes within the automotive industry. This hybrid role bridges the gap between business process excellence and SAP system optimization, ensuring robust, scalable, and future ready production operations. The ideal candidate will have deep knowledge of manufacturing processes, particularly in the automotive sector, and a strong grasp of SAP modules such as PP (Production… |
| 7 | SENIOR PRODUCT OWNER - SAP INTEGRATION SUITE (36193) | field ·  | Role mission · The position acts as the IT/Product Owner for the SAP Integration Platforms (PI / CPI) within · HC/BDO2. Your mission is to take global product ownership of our central SAP middleware systems, · managing both our established SAP Process Integration (PI/PO) environment and driving the strategic · transition and cloud migration toward SAP Cloud Platform Integration (CPI / BTP Integration Suite). · As a v… |
| 8 | Junior Embedded SW Engineer - Audio | field ·  | We're looking for a detail-oriented and analytical Junior Embedded Software Engineer specializing in Audio to join our team in Guadalajara, Mexico. In this role, you will develop and optimize embedded Linux software solutions for audio systems, working collaboratively with cross-functional teams to deliver high-quality, efficient code. You will have the opportunity to deepen your expertise in audio processing while c… |
| 9 | MICROSOFT SQL SERVER DBA / MID-LEVEL OR SENIOR - 36685 / 36686 / 36687 | field ·  | We are looking for Database professionals with experience in Microsoft SQL Server to work on the administration, architecture, support, and continuous improvement of critical database environments within a global technology organization. · This role plays an important part in ensuring the availability, security, and performance of database environments, while contributing to technology modernization, automation, and … |
| 10 | Business Developer | field ·  | Establecer relaciones con profesionales de la construcción para promover las ventas de Herramientas Manuales y Accesorios Bosch como una solución para la construcción. · Impulsar la colocación de accesorios para herramientas eléctricas y herramientas manuales en nuevos canales de distribución mediante la prospección, la maximización de oportunidades de venta a través de programas de marketing y la conversión de clien… |

#### Lever (guardado, 10 ejemplos)

| # | Título | Origen · encabezado | Funciones (recorte) |
|---|---|---|---|
| 1 | Associate Product Owner II Mobility+ - Buenos Aires | field ·  | ✔️ Ser dueño de las métricas del equipo: escribir, correr y validar tus propias consultas en SQL sobre el datalake · ✔️ Medir y validar experimentos (pruebas A/B): comparar ramas, leer resultados y recomendar qué lanzar · ✔️ Gestionar el backlog y priorizar iniciativas con casos de negocio, historias de desarrollo y medición de resultados · ✔️ Automatizar con IA reportes y tareas repetitivas, documentarlos y proponer… |
| 2 | Associate Product Owner I - Canales Asistidos Buenos Aires | field ·  | 1. Identificar oportunidades y construir casos de negocio data-driven · Analizar data, detectar palancas de crecimiento y elaborar casos de negocio sólidos que nutran el backlog de desarrollo, priorizando iniciativas con mayor impacto esperado vs. esfuerzo requerido. · 2. Coordinar implementaciones end-to-end con IT y UX/UI · Trabajar junto a equipos de tecnología y diseño para ejecutar proyectos estratégicos y featu… |
| 3 | Senior Software Engineer | field ·  | Diseñar, construir y evolucionar los sistemas que habilitan la tarjeta de crédito. · Diseñar e iterar las herramientas operativas del producto. · Mejorar y reinventar componentes del proyecto para escalar a nuevos volúmenes de clientes. · Participar en reuniones con stakeholders de Producto y Negocio para traducir necesidades en soluciones técnicas. · Colaborar con proveedores tecnológicos externos en integraciones y… |
| 4 | Associate Product Owner II - Cross-Selling | field ·  | Trabajar sobre el dominio de producto Growth, con objetivos vinculados a aumentar la conversión y el valor por usuario mediante la venta cruzada de productos complementarios. · Identificar oportunidades y armar casos de negocio con un fuerte enfoque data-driven, basándose en la información de la competencia y los pain-points de los usuarios. · Trabajar junto a los equipos de IT e UX para llevar adelante la implementa… |
| 5 | Senior/Staff Software Engineer | field ·  | Mantener y operar el aplicativo SPEI y la conectividad de Cuenca con Banco de México, asegurando disponibilidad y estabilidad en todo momento. · Liderar el desarrollo de la versión 2.0 de la infraestructura SPEI, mejorando robustez, trazabilidad y performance del sistema. · Construir y lanzar los features de la tarjeta de crédito Kavak, esto implica una integración con un procesador de pagos y conectividad con Master… |
| 6 | Associate Product Owner II Loyalty - Buenos Aires | field ·  | Identificar oportunidades con un fuerte enfoque data-driven, armar casos de negocio y priorizar iniciativas en función del esfuerzo e impacto esperado. · Trabajar junto a los equipos de IT y UX/UI para llevar adelante la implementación tanto de grandes proyectos como de features que impacten en el negocio y en la experiencia de usuario. · Analizar la información de la competencia (benchmark) y de los productos de la … |
| 7 | Sr. Product Owner API B2B - Buenos Aires | field ·  | 1. Llevar a cabo la estrategia y roadmap de producto API B2B · Definir la visión del producto, priorizar iniciativas en función de impacto vs. esfuerzo e innovación, y establecer criterios de éxito con foco en outcomes concretos que generen valor para partners y negocio. · 2. Gestionar relaciones técnicas con partners y clientes B2B · Conducir reuniones técnicas con clientes/agencias para destrabar bloqueos en integr… |
| 8 | Associate Product Owner II - Metabuscadores | field ·  | Trabajar sobre el canal de metabuscadores (Trivago, Google Hotels y nuevos canales por incorporar) y redes sociales (Meta,Youtube, TikTok, y otros canales) de hoteles, con objetivos vinculados a mejorar la conversión y el targeting de estos canales. · Gestionar y desarrollar las integraciones con metabuscadores y proveedores (Trivago, Google y otros potenciales). · Entender las métricas del producto y del negocio, de… |
| 9 | UX/UI Designer | field ·  | Projetar experiências centradas no funil superior, focadas na aquisição, ativação e retenção de usuários. · Traduzir estratégias de Growth em interfaces intuitivas e inovadoras. · Trabalhar em um ambiente de experimentação contínua, projetando MVPs e testes A/B para validar hipóteses rapidamente. · Gerar propostas a partir de insights de comportamento que gerem impacto nos OKRs da tribo. · Analisar dados de uso e flu… |
| 10 | Associate Product Owner II - Product Growth | field ·  | Trabajar sobre el dominio de producto Growth, con objetivos vinculados a aumentar la adquisición, activación y engagement de usuarios. · Identificar oportunidades y armar casos de negocio con un fuerte enfoque data-driven, basándose en la información de la competencia y los pain-points de los usuarios de App. · Trabajar junto a los equipos de IT e UX para llevar adelante la implementación tanto de grandes proyectos c… |

#### Hireline (guardado, 10 ejemplos)

| # | Título | Origen · encabezado | Funciones (recorte) |
|---|---|---|---|
| 1 | Desarrollador de Automatización RPA | heuristic · Responsabilidades | Brindar soporte y mantenimiento a la plataforma de automatización RPA. · Monitorear la ejecución de procesos, alertas y colas de automatización. · Analizar y solucionar fallas en las ejecuciones mediante logs, herramientas de navegador y dashboards internos. · Identificar y resolver errores, retrasos e incidencias de automatización. · Colaborar con equipos de ingeniería y soporte para atender problemas técnicos y esc… |
| 2 | Arquitecto de Soluciones Tecnológicas | heuristic · Responsabilidades | Liderar el diseño de soluciones tecnológicas desde la planeación inicial hasta su implementación y puesta en producción. · Coordinar equipos de Application Development, Data, Infrastructure, Integration, Security y Operations para garantizar soluciones integrales. · Evaluar plataformas, productos y alternativas tecnológicas considerando costos, riesgos, beneficios y escalabilidad. · Elaborar y mantener documentación … |
| 3 | Oracle HCM Cloud Support Consultant | heuristic · Responsabilidades | Brindar soporte funcional y técnico-funcional en Oracle HCM Cloud , principalmente en el módulo Core HR. · Configurar y administrar transacciones de Recursos Humanos, como altas de empleados, bajas y modificaciones salariales. · Recopilar y analizar requerimientos del negocio para proponer soluciones alineadas con las funcionalidades estándar de Oracle HCM. · Demostrar las funcionalidades del sistema y presentar solu… |
| 4 | Ingeniero de Datos Snowflake y Fivetran | heuristic · Responsabilidades principales | Diseñar, desarrollar y mantener pipelines ELT utilizando Fivetran, dbt y Snowflake . · Desarrollar modelos de datos modulares y reutilizables con dbt , incluyendo staging, intermediate y marts. · Crear macros, utilizar Jinja, implementar snapshots SCD Type 2 y desarrollar pruebas de calidad de datos. · Diseñar modelos dimensionales, esquemas estrella y Data Vault cuando corresponda. · Optimizar el rendimiento y los c… |
| 5 | QA Test Analyst | heuristic · Responsabilidades principales | Diseñar, desarrollar e implementar estrategias y planes de prueba para sistemas ADMS/OMS. · Revisar requerimientos y documentos de diseño, identificando dudas y documentándolas en los registros de aclaraciones. · Definir el alcance de las pruebas y las funcionalidades que serán evaluadas. · Diseñar y documentar escenarios, historias y casos de prueba . · Preparar y validar datos de prueba, asegurando su disponibilida… |
| 6 | Enterprise Architecture Analyst | heuristic · Principales responsabilidades | Desarrollar y mantener documentación de arquitectura, mapas de capacidades de negocio, roadmaps tecnológicos, arquitecturas de referencia y estándares. · Colaborar con equipos de Seguridad, Aplicaciones, Infraestructura y Datos para documentar requerimientos y validar diseños tecnológicos. · Participar en la evaluación inicial de proyectos para identificar riesgos y necesidades de arquitectura. · Preparar documentaci… |
| 7 | RPA Developer - Automation Anywhere | heuristic · Responsabilidades principales | Analizar procesos de negocio e identificar oportunidades de automatización. · Realizar el diseño técnico y funcional de soluciones RPA mediante documentación PDD y SDD. · Diseñar, desarrollar e implementar bots y subprocesos reutilizables utilizando Automation Anywhere A360 . · Construir automatizaciones mediante Bot Editor y Task Bots , tanto para procesos atendidos como desatendidos. · Administrar y orquestar bots … |
| 8 | Líder Técnico Java | heuristic · Responsabilidades principales | Liderar y coordinar al equipo de Production Support. · Supervisar y gestionar incidentes productivos de alta prioridad (P1/P2). · Realizar análisis de causa raíz (Root Cause Analysis – RCA). · Diagnosticar y resolver problemas en aplicaciones desarrolladas en Java. · Dar seguimiento a problemas de performance, estabilidad y disponibilidad de aplicaciones. · Coordinar despliegues, releases y actividades de mantenimien… |
| 9 | QA Engineer- Playwright | heuristic · Responsabilidades | Diseñar, desarrollar y mantener frameworks de automatización utilizando Playwright y JavaScript/TypeScript . · Desarrollar y ejecutar pruebas automatizadas para aplicaciones web y móviles. · Implementar automatización de APIs REST utilizando herramientas como Postman, Supertest y Playwright API . · Diseñar frameworks reutilizables mediante Page Object Model (POM), fixtures y pruebas data-driven . · Ejecutar pruebas m… |
| 10 | Endpoint Security Engineer | heuristic · Responsabilidades | Administrar y mantener herramientas de seguridad como Microsoft Defender for Endpoint, Symantec Endpoint Protection y LastPass . · Gestionar soluciones EDR/XDR para detectar, investigar y remediar incidentes de seguridad. · Configurar, optimizar y administrar políticas de seguridad en endpoints. · Asegurar la correcta instalación y operación de agentes de seguridad en los dispositivos. · Monitorear alertas e investig… |

#### Working Nomads (guardado, 10 ejemplos)

| # | Título | Origen · encabezado | Funciones (recorte) |
|---|---|---|---|
| 1 | Senior QA Automation Engineer | heuristic · Responsibilities | Define the overall automation roadmap and select the appropriate tools to match the client's technical stack. · Write, maintain, and optimize complex end-to-end (E2E) integration and regression test suites. · Partner with Developers and Product Managers to define "Definition of Done" and ensure testability is considered during the design phase. · Identify, document, and track software defects, working closely with th… |
| 2 | Senior Data Scientist (Python) | heuristic · Responsibilities | Design, build, and optimize scalable predictive models and machine learning algorithms to solve complex business challenges. · Architect and maintain robust data pipelines and feature sets, ensuring data quality, consistency, and integrity across training and inference layers. · Partner with Data Engineers, Product Managers, and Backend Teams to integrate ML models seamlessly into core application APIs. · Conduct rig… |
| 3 | Senior Microsoft Dynamics 365 Developer | heuristic · Responsibilities | Lead the technical design and deployment of end-to-end solutions within the Dynamics 365 ecosystem. · Develop and maintain high-quality customizations (using X++ or C#/.NET) following "Clean Core" principles to ensure easy upgrades and maintainability. · Leverage Power Apps (Canvas & Model-Driven), Power Automate, and Dataverse to create low-code/pro-code hybrid solutions. · Architect and build secure integrations be… |
| 4 | Senior Fullstack Developer (React.js / Node.js) | heuristic · Responsibilities | Ability to build libraries and frameworks of reusable efficient code. · Competence in designing and implementing low-latency, stable and performing applications. · Capacity to effectively collaborate with other team members and stakeholders remotely. · Ability to implement data protection systems. · Competence in data storage solutions. |
| 5 | Senior DevOps Engineer (GCP) | heuristic · Responsibilities | Design, implement, and manage GCP-based cloud infrastructure to ensure optimal performance, reliability, and scalability. · Develop and maintain CI/CD pipelines for seamless deployment of applications and services. · Automate infrastructure provisioning and management using tools such as Terraform, Ansible, or Google Deployment Manager. · Monitor and optimise cloud resources and applications to ensure high availabili… |
| 6 | Senior Analytics Engineer / BI Developer (dbt, SQL & Power BI) | heuristic · Responsibilities | Design, build, and maintain production-ready data models using dbt, including staging, intermediate, and reporting layers. · Transform raw, unstructured or unprepared source data into reliable, well-structured reporting datasets. · Develop and optimize complex SQL queries for large datasets. · Design, develop, and test reusable BI dashboard templates that support client-specific configurations. · Implement dbt tests,… |
| 7 | Senior ML Engineer (Python) | heuristic · Responsibilities | Design and maintain scalable, reliable data pipelines and monitor models in production. · Develop and optimize classification, prediction, and recommendation models applied to real-world business problems. · Research and integrate new data sources to enhance model performance and accuracy. · Collaborate with software engineers, product teams, analysts, and other stakeholders to improve product performance. · Write pr… |
| 8 | Senior SecOps Engineer | heuristic · Responsibilities | Monitor, triage, and respond to security alerts from SIEM, EDR/XDR, and MDR/MSSP partners; support containment, recovery, root-cause analysis, and post-incident reviews. · Identify, prioritize, and drive remediation of vulnerabilities across infrastructure, cloud, and endpoint estates in coordination with system owners and external vendors. · Implement baseline configurations and hardening standards across hybrid env… |
| 9 | Senior DevOps Engineer (Azure) | heuristic · Responsibilities | Design, implement, and manage scalable and highly available cloud infrastructure on Microsoft Azure. · Develop and maintain automation scripts using tools such as Azure Resource Manager (ARM) templates, Terraform, and scripting languages (e.g., PowerShell, Bash) to automate infrastructure provisioning and configuration. · Establish and optimise CI/CD pipelines using Azure DevOps, GitHub Actions, and other relevant to… |
| 10 | Senior Data Engineer (Python) | heuristic · Responsibilities | Build and maintain scalable, automated ELT/ETL pipelines that provide a "single source of truth" for the organization. · Implement rigorous automated testing and monitoring to ensure data integrity and reliability. · Optimize warehouse storage and compute costs while reducing pipeline latency. · Partner with Data Scientists and Product Managers to translate business requirements into technical data models. · Promote … |

#### Bundesagentur (guardado, 7 ejemplos)

| # | Título | Origen · encabezado | Funciones (recorte) |
|---|---|---|---|
| 1 | Softwareentwickler (m/w/d) | heuristic · Deine Aufgaben | Konzeption, Design und Entwicklung moderner Softwarelösungen auf Basis von C#/.NET oder Java – von der ersten Idee bis zum Go-live. · Entwickeln und Betreiben performanter, gut versionierter APIs, die unsere Produkte und Partner sicher verbinden – langlebig, dokumentiert und skalierbar. · Mitarbeit an Lösungen im Umfeld von Künstlicher Intelligenz, Automatisierung und datengetriebenen Anwendungen – zum Beispiel durch… |
| 2 | Softwareentwickler/in (m/w/d) | heuristic · Aufgaben | Unterstützen Sie uns als Softwareentwickler/in beim Aufbau datengetriebener Systeme, die unsere Prüftätigkeit weiterentwickeln. · Als Teil eines agilen Teams zusammen mit Data Scientists, er­richten Sie die Dateninfrastruktur und entwickeln KI-gestützte Anwendungen, die unsere Prüfungsprojekte unterstützen. |
| 3 | Softwareentwickler/in | heuristic · DEINE AUFGABEN | Du entwickelst und betreibst leistungsstarke Backend-Systeme auf Basis moderner PHP-Technologien. · Du setzt Anforderungen in saubere, skalierbare Architekturen um, pragmatisch und zukunftssicher. · Du arbeitest an bestehenden Anwendungen und entwickelst diese technisch kontinuierlich weiter. · Du bringst dich aktiv in Architektur-Entscheidungen ein und gestaltest technische Lösungen mit. · Du arbeitest eng mit Front… |
| 4 | Softwareentwickler:in | heuristic · Deine Aufgaben | Wartung und Weiterentwicklung unseres zentralen Bestandsverwaltungssystems für Lebensversicherungen (Java/Cobol) im Kontext Leistung (Auszahlungen, Rente, Exkasso, Meldewesen, etc.) · Eigenständige Umsetzung von Features und Behebung von Defects nach fachlichen Vorgaben · Mitwirken bei der Modernisierung unserer Anwendung (Transformation vom Mainframe in ein Cloud-basiertes Bestandssystem, Nutzung von KI in der Anwen… |
| 5 | Softwareentwickler/in | heuristic · Deine Aufgaben | Bei uns gibt es keinen Elfenbeinturm. Du entwickelst, testest und sprichst mit Kund:innen. So siehst du jeden Tag, was deine Arbeit bewirkt. · Full-Stack-Entwicklung: Du entwickelst, wartest und verbesserst unsere Plattform mit TypeScript, React und Node.js. · UI/UX-Entwicklung: Du setzt Benutzeroberflächen mit Bootstrap um und verbesserst sie, mit Fokus auf Usability und Responsive Design. · Kundenkontakt: Du kommun… |
| 6 | Softwareentwickler/in | heuristic · Deine Aufgaben | Entwicklung moderner Web-Features sowie Weiterentwicklung bestehender Komponenten · Umsetzung fachlicher Anforderungen in enger Abstimmung mit dem Team · Aktive Beteiligung an Architekturentscheidungen und kontinuierlicher Optimierung des Codes · Sicherstellung hoher Codequalität durch Reviews, Testing und technischen Austausch · Mitarbeit an mobilen Anwendungen für iOS und Android (z. B. via Capacitor) · Integration… |
| 7 | Softwareentwickler/in | heuristic · Deine Aufgaben | Eigenständige Entwicklung neuer, innovativer Anforderungen inkl. Einbindung und Steuerung von internen und externen Expert_innenn sowie Entwickler_innen · End-to-End-Verantwortung für Applikationen und Services über den gesamten Software Development Life Cycle (SDLC) hinweg · Mitarbeit in der Abstimmung und dem Rollout neuer Software-Releases · Beitrag zur Gewährleistung eines stabilen Betriebs anhand von aktivem Sys… |

#### Workable (guardado, 5 ejemplos)

| # | Título | Origen · encabezado | Funciones (recorte) |
|---|---|---|---|
| 1 | QA Manual Engineer | heuristic · Responsibilities | Review requirements, specifications and technical design documents to provide timely and meaningful feedback · Create detailed, comprehensive and well-structured test plans and test cases · Estimate, prioritize, plan and coordinate testing activities · Identify, record, document thoroughly and track bugs · Develop and apply testing processes for new and existing products to meet client needs · Liaise with internal te… |
| 2 | Senior Software/Data Engineer, Bot Detection - US Remote | heuristic · What you'll do | Build and run detection pipelines on large-scale traffic and activity data (requests, sessions, accounts, repo interactions, API usage) · Develop and deploy detection models and heuristics: anomaly detection, clustering of coordinated activity, graph-based approaches, supervised classifiers where labels exist · Define features from client and network signals together with the signals engineer, and measure how robust … |
| 3 | Senior Software Engineer, Bot Detection (Client-Side & Signals) - EMEA Remote | heuristic · What you'll do | Design, build and deploy detection signals in production: browser and device fingerprinting, client-side challenges, TLS/HTTP fingerprinting, behavioral telemetry · Analyze how real-world bots and automation frameworks work (headless browsers, anti-detect browsers, residential proxies, CAPTCHA farms) and build countermeasures that hold up when attackers adapt · Work with our data-focused bot-detection engineer to tur… |
| 4 | Senior Software Engineer, Bot Detection (Client-Side & Signals) - US Remote | heuristic · What you'll do | Design, build and deploy detection signals in production: browser and device fingerprinting, client-side challenges, TLS/HTTP fingerprinting, behavioral telemetry · Analyze how real-world bots and automation frameworks work (headless browsers, anti-detect browsers, residential proxies, CAPTCHA farms) and build countermeasures that hold up when attackers adapt · Work with our data-focused bot-detection engineer to tur… |
| 5 | Senior Software/Data Engineer, Bot Detection - EMEA Remote | heuristic · What you'll do | Build and run detection pipelines on large-scale traffic and activity data (requests, sessions, accounts, repo interactions, API usage) · Develop and deploy detection models and heuristics: anomaly detection, clustering of coordinated activity, graph-based approaches, supervised classifiers where labels exist · Define features from client and network signals together with the signals engineer, and measure how robust … |

#### Arbeitnow (simulado: heurística sobre el texto ya guardado, sin guardar nada)

| # | Título | Encabezado | Funciones (recorte) |
|---|---|---|---|
| 1 | Test Automation Engineer (m/w/d) | Aufgaben | Du konzipierst und entwickelst inhouse oder in Kundenprojekten automatisierte Tests und führst diese durch, um sicherzustellen, dass die entwickelte Software reibungslos läuft. · Du bewertest Testergebnisse, findest Fehler im Testobjekt und arbeitest mit deinem Team an Lösungen. · Du unterstützt bei der Einführung und Pflege von Testframeworks und Automatisierungstools. · Du arbeitest eng mit Entwicklung, Test und Su… |
| 2 | ERP-Berater / Consultant ERP (m/w/d) | Aufgaben | Du analysierst bestehende Geschäftsprozesse der Kunden und leitest daraus konkrete Anforderungen an das ERP-System ab. · Du erweiterst oder konzipierst ERP-Lösungen neu, setzt diese technisch um und begleitest deren Einführung. · Du passt Module und Funktionen an individuelle Kundenbedürfnisse an, übernimmst Konfiguration und Datenmigration aus Altsystemen. · Du schulst Anwender, stehst als kompetente Ansprechperson … |
| 3 | E-Commerce Product Owner (Shopware) (m/w/d) | Aufgaben | In dieser Rolle verantwortest du die Weiterentwicklung und Performance unserer CLP-Webshops auf Basis von Shopware 6. · Dein Ziel: Umsatzstarke Shops mit klarer Struktur und hoher Conversion. · Zu Deinen Aufgaben zählen: · Weiterentwicklung unserer Shopware-6-Shops · Planung und Steuerung von Releases sowie Pflege &#x26; Priorisierung des Backlogs |
| 4 | Senior Product Designer | What you'll be doing | Turn ambiguity into clarity. You'll bring strong framing and product thinking to shape undefined problems into compelling design opportunities. · Bring ideas to life beautifully. You'll design intuitive interfaces and interactions that are both delightful and highly usable. · Prototype to inspire. Through prototyping, storytelling, and systems thinking, you'll align teams and build momentum—ensuring your work not onl… |
| 5 | Duales Studium Informationstechnik (m/w/d) Standort Dresden | Aufgaben | Warum dieses duale Studium mehr ist als nur Theorie · Bei uns sitzt du nicht am Rand und schaust zu. Du bist von Anfang an Teil des Teams und arbeitest an echten Projekten mit – an Software, die täglich von Landwirten genutzt wird. |
| 6 | IT Specialist (m/w/d) | Aufgaben | Du planst, konfigurierst und betreibst Firewall-Lösungen mit Schwerpunkt auf Sophos, OPNsense und SecurePoint. · Du verwaltest zentrale Sicherheitsrichtlinien der FW’s – inklusive Policy-Management, VPN-Konfiguration und Threat Prevention. · Du integrierst FW-Systeme in hybride und cloudbasierte Umgebungen. · Du übernimmst Troubleshooting, Updates, Back-up und Restore sowie regelmäßige Wartungen. · Du unterstützt bei… |
| 7 | Senior Frontend Developer & AI-Native (m/w/d), Düsseldorf – let’s talk early! | Deine Aufgaben | Deine Mission: Du entwickelst skalierbare, performante Frontends für komplexe Web-, DXP- und Commerce-Projekte im B2B-Umfeld – von Corporate Websites bis zu E-Commerce-Plattformen. · Dabei arbeitest du eng mit UX, Design und Consulting zusammen und übersetzt fachliche Anforderungen in durchdachte, modulare Frontend-Architekturen. |
| 8 | Founding Full-Stack Software Entwickler*in m/w/d (Vollzeit), München, Deutschland | Deine Aufgaben | Du verantwortest und entwickelst unsere Full-Stack Architektur weiter und setzt sie technisch handfest um, einschließlich App Entwicklung und Dateninfrastruktur · Du realisierst end-to-end Funktionen und Datenprozesse über dem gesamten Stack hinweg und stellst sicher, dass Gerätedaten zuverlässig in die Cloud gelangen, sauber validiert werden und in nutzerfreundlichen Anwendungen und Dashboards sinnvoll genutzt werde… |
| 9 | Practice Lead Data & AI – Director (m/w/d), Hamburg | Deine Aufgaben | Deine Mission: Nicht mit Beratungsfolien. Mit AI-Systemen, die Prozesse neu gestalten, Entscheidungen beschleunigen und Revenue skalieren – ohne proportionales Headcount-Wachstum. Wir haben eine starke Data &#x26; Analytics-Basis aufgebaut. Jetzt bauen wir darauf die nächste Schicht: AI Transformation als eigenständige Practice für Hidden Champions im DACH-Raum. · Dafür suchen wir jemanden, der drei Sprachen fließend… |
| 10 | IT-Administrator (m/w/d) | Aufgaben | Automatisierung von wiederkehrenden IT-Prozessen und Systemadministrationsaufgaben |

#### Remotive (simulado: heurística sobre el texto ya guardado, sin guardar nada)

| # | Título | Encabezado | Funciones (recorte) |
|---|---|---|---|
| 1 | Product Designer | what you'll do | participate in and shape every part of the product development process, from idea inception to production · work cross-functionally with engineering, growth, product, sales, operations, and leadership to create incredible user experiences · develop and maintain the design system and brand assets we’ll use across the company |
| 2 | Senior Front-End Developer | responsibilities | creating the structure, template or layouts of new projects using frameworks and libraries like bootstrap, angular, ember, react, vue, django, jquery and material design |
| 3 | Lead Systems Engineer | primary responsibilities | work closely with multiple departments in the organization, focusing on company-wide initiatives as well as being the sme on multiple b2b and b2c applications. oversee the creation, management, and execution of test plans and test cases or other relevant areas of expertise in quality. report to leadership on relevant statistics for area of expertise. lead and guide offshore resources. · oversee all aspects of area of… |
| 4 | Senior UX Engineer | what you’ll do | build pixel-perfect user interfaces with react and react native · simplify complex web3 interactions, and deliver a seamless experience across mobile and extension. · create intuitive, responsive, and accessible user experiences with smooth transitions and usability in mind. · develop high-fidelity, interactive prototypes to test and validate ideas for fast iteration. · collaborate closely with product designers and … |
| 5 | Senior Quality Assurance Automation Engineer | what you’ll do | lead the design and development of automated test plans, suites, and frameworks across multiple projects to ensure comprehensive test coverage and high-quality releases · mentor and guide junior qa engineers, helping them develop their automation skills and fostering a culture of quality and best practices · maintain and scale test automation infrastructure, ensuring it supports ci/cd pipelines, cross-platform valida… |
| 6 | Senior Development Engineer | your key responsibilities | the team consists of highly motivated, innovative, customer focused engineers and engineering leaders. we are optimizing our engineering for the cloud first with a faster cadence of releases to deliver innovation at an exciting pace. · our team works in an agile start-up like environment where we expect each team member to think out of the box to contribute and collaborate towards the mission of the team in a feature… |
| 7 | Senior Data Scientist | what you’ll do | blackpoint cyber is a provider of leading-edge cybersecurity threat hunting, detection, and response technology. blackpoint was founded by former national security agency (nsa) cyber operations experts that applied their expertise to bring nation/state grade technologies to commercial customers around the world. we are looking for an experienced data scientist who will operate in a technical lead role for the data sc… |
| 8 | DevOps Engineer | responsibilities | deliver devops assigned stories and tasks timely while ensuring quality and security of each release · build, configure and improve infrastructure · configure and maintain infrastructure elements using configuration tools such as ansible and terraform · work on maintaining and configuring containers · work closely with the lead dba to ensure maintenance and administration of our current mysql database · work closely … |
| 9 | Senior Infrastructure Engineer | responsibilities | support foundational it infrastructure improvements via design and implementation of interconnected systems · configure and maintain technology platforms including okta identity provider (idp), mobile device management (mdm), secure access service edge (sase), and endpoint detection and response (edr) · use automations, apis, integrations, and new processes to support business technology needs · design, configure and… |
| 10 | Business Data Scientist | what you will do | develop cutting edge expertise in kinaxis’ ai/ml capabilities to translate customer’s business needs into actionable insights that can drive business improvements. · support customer to define and implement value metrics and kpis that will demonstrate visible business success. · evaluate and measure models’ outputs to ensure client requirements are met and drive continuous value. · seamlessly collaborative with cross… |

#### Jobicy (simulado: heurística sobre el texto ya guardado, sin guardar nada)

| # | Título | Encabezado | Funciones (recorte) |
|---|---|---|---|
| 1 | Senior Security Analyst | What you’ll work on | Security Operations &amp; Incident Response · Lead end-to-end incident response, threat hunting, and root cause analysis across SIEM, EDR (SentinelOne), and cloud security tooling. · Develop and maintain incident response playbooks, runbooks, and tabletop exercises. · Vulnerability &amp; Risk Management · Own the vulnerability management lifecycle, partnering with IT and Engineering to remediate scan, pen test, and a… |
| 2 | Senior Information Security Engineer | Key Responsibilities | Identify, document, and assess security risks across Five9's environment, including production infrastructure, cloud services, corporate systems, and acquired platforms · Maintain the Security Risk Register in Jira, ensuring risks are accurately categorized, assigned to appropriate owners, and tracked through their lifecycle · Engage with service owners, engineering leads, and operations teams to establish risk owner… |
| 3 | Director, Information Security | In this role, you will | Lead Carrot's security strategy and roadmap, using a recognized maturity model (such as C2M2 or NIST CSF) to prioritize investments and report progress to executive leadership · Own the full security program across corporate security (GRC, incident management, security awareness, third-party risk) and product security (application security, cloud and infrastructure security, secure SDLC) · Partner with Engineering, e… |
| 4 | IAM Security Engineer | Key Responsibilities | Design and implement IAM solutions using Okta, including SSO, MFA, and lifecycle management. · Manage identity lifecycle processes (Joiner, Mover, Leaver) across enterprise systems. · Integrate Okta with cloud platforms (e.g., Azure AD, AWS IAM), directory services (e.g. Active Directory) and third-party applications. · Support audits, compliance initiatives (e.g., SOC2, ISO27001), and security assessments. · Monitor… |
| 5 | ServiceNow Developer | What you’ll be doing | Develop and configure ServiceNow: Build and maintain applications, catalog items, record producers, workflows, Business Rules, Client Scripts, UI Policies, Script Includes, UI Actions, and other platform components. · Build integrations: Design, develop, and troubleshoot integrations between ServiceNow and third-party systems using REST/SOAP APIs, OAuth, webhooks, Integration Hub, MCP, and iPaaS platforms such as Wor… |
| 6 | Cybersecurity Engineer | What You Will Do | Lead the process to build security into the Dscout SaaS environment. This includes applying security throughout the software development lifecycle. · Collaborate with Engineering to plan and implement cybersecurity controls to protect the SaaS environment. This includes applying leading practices to secure AWS resources (e.g., VPCs, EC2 instances, and containers). · Continually enhance security monitoring of the SaaS… |
| 7 | Senior Software Engineer, Backend | What You’ll Do | Design and build distributed systems in Go that help customers send timely, relevant messages at scale · Collaborate across teams to debug issues and deliver reliable solutions · Own problems end to end - from architecture and schema design to testing, deployment, and monitoring · Participate in an on-call rotation as required, supporting the reliability of the systems you build · Share knowledge and raise the bar th… |
| 8 | Senior Software Engineer, Product/AI | What You’ll Do | Build fullstack features in Go, React, and Ember that power key customer workflows · Collaborate with others to turn ideas into shipped customer value · Share knowledge and raise the bar through sharing your progress publicly with short videos, thoughtful writing, and mentorship · Participate in an on-call rotation as required, supporting the reliability of the systems you build · Help evolve our systems to scale wit… |
| 9 | Senior Security GRC Engineer | What you'll do | Risk Management · Perform risk assessments and process incoming risk questions and intake requests · Maintain the risk register, keeping entries accurate, current, and well documented · Track risk treatment plans and follow up with owners on progress · Manage the exceptions and issues tracking process, including intake, documentation, expiration follow-up, and reporting · Support third-party risk activities, such as … |
| 10 | Head of security | Key Responsibilities | Security Strategy &amp; Roadmap: Define and own a risk-based security strategy for a financial platform; prioritize investment by real threat and business impact, and report on posture to executive leadership and the board · Incident Response: Own detection, response, and recovery for security incidents; maintain runbooks, lead incidents and post-incident reviews, coordinate with forensics, legal, and communications,… |
