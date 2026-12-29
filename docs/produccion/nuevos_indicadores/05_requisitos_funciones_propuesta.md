# Requisitos y funciones: análisis y propuesta (fase 1, 2026-12-08)

## ESTADO ACTUAL Y PENDIENTES (2026-12-10): leer primero para continuar

Rama `observer`, todo con push. El detalle de cada paso está en §7. El análisis y la propuesta original (§1-6) se
mantienen como referencia: §5.2 lista los nombres de comando propuestos y los reales son los de abajo.

### Hecho (en local, base `observatorio_2`)

| Qué | Dónde | Resultado |
|---|---|---|
| Recolección de texto sin IA | `jobs:import-source`, `computrabajo:fill-details`, `computrabajo:search-ti`, `offers:backfill-text reed\|arbeitnow`, `OfferText` en los scrapers | 2026-s2: ofertas con texto completo 3 985 → 8 013; Perú > 300 car. 7 → 752 (§7.1-7.2) |
| Clasificación de lo nuevo | `ai:classify --source --since`, `roles:classify` (diario en `jobs:run-all`) | 0,27 + 0,055 USD |
| Fix | `TiTitles` usaba el staging solo si no había ninguna oferta "ti" | Commit cd79488 |
| Tablas | 3 migraciones `2026_12_09_00000{1,2,3}` (solo CREATE TABLE) | Corridas en local |
| Prompt | `database/data/ai_prompts/requisitos_v2.txt` + `RequirementExtractor::normalize()/refine()`; versión **v2.2** | 2 validaciones de 50 (§7.3-7.4), aprobada la segunda |
| Histórico | `requirements:extract --submit / --collect / --status` (Batch API) | **7 568 ofertas, 0 errores, 3,71 USD** (§7.7) |
| Precálculo | `RequirementFacts` → `requirement_indicator_period`; paso `requisitos` de `indicators:refresh-all` | 6 semestres en 30 s |
| Página | `/dashboard/indicators/requirements` (`RequirementFindingsController`, `pages/DashboardRequirements/Index.tsx`, menú) | Filtros, barra de muestra, avisos y 3 pestañas |
| Export / import entre entornos | `requirements:export-extractions` / `requirements:import-extractions` (cruce por url y fuente + external_id) | Probado en local (§7.5) |
| Fix del tope | `RequirementSample::cap()`: lo ya extraído cuenta primero para el tope de 200 | Evita re-extraer en prod |

**Costo total de IA del indicador hasta hoy:** ≈ 4,2 USD:

- validaciones: 0,047 + 0,092;
- histórico: 3,71;
- clasificación de lo nuevo: 0,32.

### Archivo para producción (no está en git)

`storage/app/requirements/extracciones_20261209_235501.jsonl.gz` (7 620 extracciones v2.2, 2,1 MB) está **solo en
la PC donde se generó**, porque `storage/` no se versiona. Para seguir desde otra PC hay dos caminos:

- copiar el archivo a mano;
- regenerarlo con `php artisan requirements:export-extractions --prompt-version=v2.2`, en una PC que tenga la base
  local con las extracciones.

La base `observatorio_2` de otra PC **no tiene** la recolección ni las extracciones: no correr ahí `--submit`
(volvería a gastar ≈ 4 USD).

### Pendientes

1. **Despliegue en producción (GLPI)**, en este orden:
   1. `git pull`;
   2. las 3 migraciones con `--path`;
   3. `npm run build` y `queue:restart`;
   4. `computrabajo:search-ti --country=pe` con nohup y log; después `ai:classify --since`, `roles:classify` y
      `job-offers:mark-duplicates`;
   5. `requirements:import-extractions archivo --dry-run` y luego sin `--dry-run`;
   6. `requirements:extract --dry-run`, `--submit` y `--collect` (lo que falte en prod: ≈ 0,5-1 USD);
   7. `indicators:refresh-all`.

   Sin `config:cache`, `route:cache` ni `optimize`. Opcional:
   - `jobs:import-source {fuente} --refresh --limit=1000` antes del import, para que crucen las 843 de las fuentes
     nuevas;
   - `offers:backfill-text reed --since=<hoy − 45 días> --limit=3000` (con nohup y log; ≈ 0,4 s por oferta), para
     traer el texto completo de los avisos de reed aún publicados. Desde el 2026-12-14 los scrapers de reed
     (`reed:languages|technologies|methodologies|certifications|competencies`) piden el detalle al crear **y al
     reencontrar** una oferta sin texto completo (`ReedDetail::refresh()`), así que el backfill solo cubre lo que
     no se vuelva a ver. Comparten la marca "sin detalle" (30 días): no se repiten peticiones a avisos retirados.
2. ~~**Extracción diaria de lo nuevo**~~ **Hecho (2026-12-14):** `requirements:extract --daily` en `jobs:run-all`
   (después de `mark-duplicates`, antes de `indicators:refresh-all`). Recoge los lotes terminados y envía lo nuevo
   (origen "diario") de los semestres de los últimos 60 días, con el tope de 200 por rol y semestre y como mucho
   `ai_classification.requirements_daily_max_offers` (300) ofertas por corrida. Si la IA está apagada, solo recoge.
   - Corrida real en local: 2 ofertas pendientes (el resto del semestre ya llegó al tope), lote de 16 s,
     **0,0011 USD** (0,00055 USD por oferta; el histórico salió a 0,00049).
   - Volumen esperado: en noviembre entraron 92 candidatas por día (máximo 483). Al inicio de un semestre, con los
     topes vacíos, ≈ 0,05 USD/día; con el tope de 300 por corrida, como mucho ≈ 0,17 USD/día. Cuando los roles
     llegan a 200, casi nada (solo Perú, LatAm y roles chicos).
3. ~~**Catálogo**~~ **Hecho (2026-12-15):** `requirements:catalog` (`RequirementCatalog`).
   - Tecnologías y certificaciones se vinculan primero a `market_entities` con el detector de los rankings
     (`EntityTextMatcher`), sin IA: 424 variantes en 232 entidades. Con las que sumó la agrupación, cubren el 48 % de
     las menciones de tecnología y el 34 % de las de certificación. "AWS Glue" o "React Native" no son la entidad.
   - El resto lo agrupa la IA por tipo, con control de parecido (`similar()`, `--revalidate`): 13 150 requisitos.
   - Funciones: 460 canónicas en 12 familias (30-43 por familia). 49 207 de 52 694 frases asignadas (93,4 %); el
     resto no encaja en ninguna. Formato `{"frase": código}`: 4 tokens de salida por frase. El formato anterior
     (código → lista de frases) repetía frases y costó 0,96 USD sin servir. Antes de un lote grande: `--muestra=500`.
   - I+D revisa por Excel (botón "Catálogo (I+D)"); `--dump` / `--load` lo llevan a otro entorno.
   - A diario, `--sync` solo asigna sin IA las frases iguales a otras conocidas. Las nuevas se agrupan a mano
     (`--estimate`, `--requisitos`, `--funciones`, `--collect`), por ejemplo una vez al mes.
   - Para I+D: en "otros requisitos" hay idiomas mal tipados en la extracción ("Deutsch", "Englisch"); y algún nombre
     aparece en dos tipos (SQL como tecnología y como conocimiento), que se cuentan por separado.
4. ~~**Panel de detalle**~~ **Hecho (2026-12-14):** ámbito, portales, países, variantes y ofertas con el fragmento.
5. ~~**Excel del indicador**~~ **Hecho (2026-12-14):** `/dashboard/indicators/requirements/export`.
6. ~~**Variación entre semestres**~~ **Hecho (2026-12-14):** se oculta ("—" con el motivo) si los portales coinciden en
   menos del 70 % o los idiomas en menos del 80 %. Hoy 2026-s2 frente a s1: 56 % y 53 %.
7. **Pendientes menores:**
   - ~~revisar la página en el navegador~~ hecho: `docs/responsive/capturas/requisitos/`;
   - responsive del rol en hoja inferior;
   - ~~pestañas "Sin match ISIL", "Matriz de oportunidad" y "Perfil por nivel"~~ **hecho (2026-12-29):** `RequirementCoverage`
     (`requirements:coverage`, tabla `requirement_item_coverage`) y `RequirementLevels` (`requirement_level_period`). 1 042
     elementos, 0,6315 USD reales. La tabla registra menos (0,6001) porque no sumaba las peticiones fallidas ni las pruebas;
     ya corregido para las fallidas. Quedan 18 pendientes (≈ 0,011 USD). No hay evaluación diaria: `--estimate` y luego a mano,
     subiendo `--max-usd`. Reglas en `guard()`, `review()` y `anchor()`; `--recheck` las repasa sin IA;
   - duplicados de la misma fuente (decisión pendiente con I+D);
   - país mal guardado en Arbeitnow ("El Salvador" o "Latinoamérica" en avisos alemanes o remotos).

### Comandos útiles

```bash
php artisan requirements:extract --dry-run            # cuánto falta y costo (Batch API)
php artisan requirements:extract --status             # lotes
php artisan requirements:extract --excel-only         # Excel de revisión de la muestra vigente (sin IA)
php artisan indicators:refresh-all --only=requisitos  # precálculo
php artisan requirements:catalog                      # estado del catálogo (opciones en el comando)
php artisan requirements:catalog --muestra=500        # prueba de la clasificación de funciones, sin guardar
```

---

Solo análisis. No se cambió código de la app, no se escribió en la base y no se llamó a ninguna IA ni sitio externo.

- **Base consultada:** `observatorio_2` (MySQL local, la del `.env`), solo lectura. Último dato: `published_at`
  2026-12-06. Varias fuentes traen noviembre incompleto en esta copia.
- **Qué cuenta:**
  - ofertas TI según `TiTitles::isTi` (sin `no_ti` ni `dudosa`), sin `duplicate_of_id`;
  - con rol del catálogo según `RoleAssignments::match`: el mismo criterio y los mismos 93 roles de Hallazgos por
    rol;
  - semestre por `published_at` (`CareerRankingFacts::range`).
- **"Texto útil":** `description` o `requirements` con más de 300 caracteres, como pediste. Se separa además el
  **texto completo** (≥ 1 000 caracteres) del **extracto** (301-999). La diferencia cambia todo el indicador (§1.3).
- **Scripts de solo lectura** en el scratchpad de la sesión, no en el repositorio: `g1.php` (conteos), `g3.php`
  (idioma, tamaño y texto recuperable) y `g4.php` (roles).

---

## 1. Disponibilidad de texto

### 1.1 Por portal y semestre (ofertas TI con rol, sin duplicados)

| Portal | 2026-s1: con rol | > 300 car. | ≥ 1 000 car. | 2026-s2: con rol | > 300 car. | ≥ 1 000 car. | Funciones guardadas (s2) |
|---|---:|---:|---:|---:|---:|---:|---:|
| Adzuna | 43 297 | 9 056 | 0 | 37 055 | 14 316 | 2 | 0 |
| reed | 9 611 | 0 | 0 | 16 907 | 0 | 0 | 0 |
| Arbeitnow | 1 791 | 1 058 | 1 053 | 7 050 | 3 770 | 3 755 | 0 |
| Computrabajo | 5 258 | 0 | 0 | 3 319 | 0 | 0 | 0 |
| Get on Board | 1 736 | 1 | 1 | 1 305 | 415 | 161 | 0 |
| Jooble | 6 496 | 882 | 0 | — | — | — | — |
| Greenhouse | 194 | 0 | 0 | 205 | 0 | 0 | 0 |
| Remotive | 8 | 8 | 8 | — | — | — | — |
| Jobicy | 26 | 0 | 0 | 41 | 15 | 15 | 0 |
| RemoteOK, USAJOBS, Wantedly | 91 | 3 | 2 | 3 | 0 | 0 | 0 |
| **7 fuentes nuevas** (Lever 6, Ashby 1, SmartRecruiters 1, Workable 3, Hireline 5, Bundesagentur 19, Working Nomads 17) | — | — | — | 52 | 52 | 52 | 31 |
| **Total** | **68 508** | **11 008** (16 %) | **1 064** (1,6 %) | **65 937** | **18 568** (28 %) | **3 985** (6 %) | 31 |
| Vacantes únicas (`vacancy_key`) con > 300 car. | | 8 131 | | | 13 595 | | |
| **Perú: con rol / con texto** | 560 | **0** | 0 | 435 | **7** (todas de Get on Board) | | |

Para el costo del histórico: en 2025-s1 hay 3 714 ofertas con rol y 1 177 con más de 300 caracteres, todas
extractos. En 2025-s2 hay 59 624 con rol, 19 677 con más de 300 caracteres y 830 con texto completo (Remotive 626,
Arbeitnow 202).

**Fuentes nuevas.** En esta copia solo están las importaciones de prueba (≈ 20 ofertas por fuente). Todas traen
texto completo y el 60 % trae funciones. FASE_FUNCIONES.md proyecta entre 1 000 y 2 500 ofertas al mes, pero el
número se confirma 2 a 4 semanas después del despliegue.

**`computrabajo:fill-details`.** Aquí no avanzó:
- 0 ofertas de Computrabajo tienen descripción;
- el comando no se ha corrido en esta copia y el arreglo del detalle (`a60dee2`) sigue sin desplegar (GLPI
  consolidado, paso 16-bis);
- no tengo acceso a producción para ver su avance real.

Como un aviso de Computrabajo dura en línea 4 a 6 semanas, hoy solo se recuperaría lo publicado desde fines de
octubre. En esta copia son **484 ofertas TI con rol, 85 de Perú**. Cada semana sin desplegar se pierde otro tramo.

### 1.2 Por rol (93 roles)

Se cuentan vacantes únicas con texto por rol y semestre:

| Semestre | Roles con ≥ 30 (> 300 car.) | ≥ 100 | ≥ 200 | Roles con ≥ 30 **con texto completo** | ≥ 100 |
|---|---:|---:|---:|---:|---:|
| 2025-s2 | 69 | 39 | 19 | 10 | 0 |
| 2026-s1 | 44 | 14 | 7 | **8** | 1 |
| 2026-s2 | 55 | 29 | 16 | **40** | 8 |

**Muestra insuficiente en 2026-s2** (menos de 30 vacantes con más de 300 caracteres; 38 roles). Entre paréntesis,
vacantes únicas con texto y ofertas del rol:

- **Seguridad:**
  - Analista de Ciberseguridad (26 / 1 143);
  - Analista SOC (13 / 422);
  - Arquitecto de Seguridad (15 / 295);
  - Especialista IAM (14 / 249);
  - CISO (20 / 219);
  - Pentester (11 / 208);
  - Ingeniero de Seguridad de Redes (11 / 162);
  - GRC (16 / 149);
  - Seguridad Cloud (7 / 108);
  - Respuesta a Incidentes (3 / 85).
- **Redes e infraestructura:**
  - Administrador / Analista de Redes (4 / 581);
  - Técnico de Campo (4 / 128);
  - Arquitecto de Redes (22 / 119);
  - Operador de Centro de Datos (6 / 65);
  - Analista NOC (1 / 55);
  - Telecomunicaciones (6 / 44).
- **Arquitectura y nube:**
  - Arquitecto Cloud (21 / 570);
  - Arquitecto de IA (26 / 214);
  - Arquitecto Empresarial (18 / 175);
  - Administrador de Plataformas Empresariales (17 / 125).
- **Gestión y procesos:**
  - Scrum Master / Agile Coach (5 / 116);
  - Gestor ITSM (10 / 115);
  - Consultor CRM (18 / 88);
  - Especialista de Implementación (12 / 54);
  - Analista de Negocio TI (11 / 49);
  - Transformación Digital (9 / 36);
  - Analista Funcional (6 / 14);
  - Analista de Procesos (5 / 10).
- **Otros:**
  - MLOps (19 / 146);
  - Instructor de TI (28 / 93);
  - Gobierno de Datos (24 / 93);
  - Entrenador de Modelos de IA (10 / 52);
  - Analista GIS (15 / 34);
  - Computación Cuántica (12 / 22);
  - Investigador UX (7 / 17);
  - Bioinformático (8 / 11);
  - Ingeniero IoT (2 / 11);
  - Redactor Técnico (4 / 9).

En 2026-s1 son 49 roles, casi los mismos más los de SRE, Kubernetes y Ciberseguridad (Arbeitnow aún tenía poco
volumen).

**Lectura:** los roles de seguridad y redes tienen muchas ofertas, pero vienen de reed (sin texto) y de Adzuna
(extracto). Son justo los que más ganarían con el detalle de reed (§2).

### 1.3 El problema de fondo: casi todo el "texto útil" es extracto

Según la muestra de §3.3 (tope de 200 por rol y semestre):

| Semestre | Con texto completo | Con extracto | Idioma del texto completo | Idioma del extracto |
|---|---:|---:|---|---|
| 2025-s2 | 799 (Remotive, Arbeitnow) | 7 900 (Adzuna, Jooble) | inglés 82 %, alemán 17 % | inglés 86 %, español 5 % |
| 2026-s1 | 848 (Arbeitnow) | 3 685 | alemán 70 %, inglés 30 % | inglés 82 %, francés 7 %, español 4 % |
| 2026-s2 | 2 860 (Arbeitnow 97 %) | 3 860 | inglés 69 %, alemán 21 %, francés 5 %, español 4 % | inglés 77 %, francés 9 %, español 7 % |

**Un extracto de Adzuna** son 500 caracteres cortados a mitad de frase. En el piloto (ANALISIS.md §7.2) dio:
- 2,1 requisitos por oferta, casi todos técnicos, que los pivotes ya capturan sin costo;
- 1,4 funciones por oferta;
- casi nada de habilidades blandas, formación ni idioma.

Si el porcentaje se calcula sobre todas las ofertas con más de 300 caracteres, los extractos lo hunden. Por ejemplo,
"trabajo en equipo" daba un 40 % con texto completo y un 3 % con extracto.

**Recomendación (como la decisión 4 del 2026-12-01):**
- funciones, habilidades blandas, formación e idiomas, **solo con texto completo**;
- años de experiencia y requisitos técnicos, también de los extractos, pero **sin IA**:
  - años de experiencia, con una expresión regular;
  - requisitos técnicos, con los pivotes de entidades ya existentes.
- El denominador siempre visible y separado.

Con ese criterio, el indicador hoy es **Europa (Alemania) y remoto en inglés**. Perú y LatAm aparecerán cuando entre
Computrabajo con descripción.

---

## 2. Descripciones pendientes: ¿qué está implementado?

| Pieza | Estado en `observer` | Texto que se ganaría | ¿Antes del indicador? |
|---|---|---|---|
| Ayudante común `OfferText::fill()`: llenar `description` al crear **y al reencontrar** una oferta en los scrapers antiguos | **No implementado**. Solo `jobs:import-source` (fuentes nuevas) completa ofertas existentes sin descripción | Arbeitnow guarda texto en el 50-60 % de sus ofertas TI (2026-11: 2 544 de 4 981). El resto lo crea `ArbeitnowByMethodologies`, que no guarda texto. Con el ayudante: **≈ +2 000 a 2 500 textos completos al mes** (Europa). En Adzuna: ≈ +5 000 extractos al mes (aportan poco) | **Sí.** Es barato (un ayudante y una línea por scraper) y casi duplica el texto completo |
| reed: descripción completa por `GET /api/1.0/jobs/{id}` | **No implementado.** Los comandos de reed solo usan `/api/1.0/search`, y en esta copia 0 ofertas de reed tienen texto | **≈ 7 000 a 8 000 textos completos al mes** (Reino Unido, inglés). Cubre seguridad, redes y soporte, los roles con muestra insuficiente | **Conviene, pero después del ayudante.** Es una llamada más por oferta nueva: primero hay que confirmar el límite y los términos de la API con `jobs:test-source` (≈ 10 peticiones; te pido aprobación) |
| Recuperación retroactiva (`offers:backfill-text`) | **No implementado** | Solo los avisos vigentes (4-6 semanas). En esta copia, desde 2026-10-25: reed **2 574**, Arbeitnow **967**, Computrabajo **484** (85 de Perú, por `computrabajo:fill-details`, que ya existe), Adzuna 6 888, que solo dan extracto | **Solo Computrabajo, ya** (paso 16-bis del GLPI). reed y Arbeitnow, opcional: suben poco el histórico y es texto extranjero |
| Computrabajo, detalle en ofertas nuevas | Desarrollado (`a60dee2`), **sin desplegar** | ≈ 760 ofertas TI al mes con descripción, ≈ 90 de Perú (FASE_FUNCIONES.md §2) | **Sí, lo primero.** Es la única fuente de texto de Perú |

**Resumen:** antes del indicador conviene desplegar Computrabajo y correr `fill-details` (lo único peruano) y hacer
`OfferText::fill()` (barato, duplica Arbeitnow). El detalle de reed llena los roles de seguridad y redes; puede ir
en paralelo con la extracción, después de medir su límite.

**Nada de esto vuelve peruano el indicador:**
- Perú, sin Computrabajo, tiene 435 ofertas TI con rol por semestre;
- con Computrabajo desplegado, unas 90 al mes con texto.

**Propuesta:** mostrar el ámbito (Perú / LatAm / otros) en la página y no mezclarlo sin aviso.

---

## 3. Extracción con IA (propuesta; no se ejecuta sin tu aprobación)

### 3.1 Flujo

Es el mismo patrón del Bloque 11 y de `roles:classify-history`:

1. `requirements:extract-history --dry-run` cuenta lo pendiente, la muestra por rol y el costo. No llama a la IA.
2. `--submit` envía a la Batch API (gpt-4.1-mini, −50 %) en modo staging. El resultado crudo queda en
   `job_offer_extractions`.
3. `--collect` recoge los lotes terminados y guarda el JSON validado. No toca el indicador.
4. `requirements:apply` pasa el JSON a `job_offer_requirements` (frases en español) y une con el catálogo los alias
   ya conocidos.
5. Se corre en la copia local. A QA y producción se lleva con `requirements:export` / `requirements:import`
   (`.jsonl.gz`, por `job_offer_id` + `text_hash`), igual que `roles:export-assignments`.

### 3.2 Salida por oferta (JSON con esquema estricto, `response_format: json_schema`)

```json
{
  "idioma_original": "de",
  "texto_suficiente": true,
  "funciones": ["Diseñar y mantener APIs REST", "Automatizar despliegues con CI/CD"],
  "requisitos": [
    {"texto": "Python", "tipo": "tecnico", "obligatorio": true},
    {"texto": "Kubernetes", "tipo": "tecnico", "obligatorio": false},
    {"texto": "Certificación AWS Solutions Architect", "tipo": "certificacion", "obligatorio": false}
  ],
  "experiencia": {"anios_min": 3, "anios_max": 5, "obligatorio": true},
  "formacion": {"nivel": "universitario_completo", "area": "Computación o afín", "obligatorio": true},
  "idiomas": [{"idioma": "Inglés", "nivel": "B2", "obligatorio": true}],
  "habilidades_blandas": [{"texto": "Trabajo en equipo", "obligatorio": true}]
}
```

**Reglas del prompt:**
- **Todo en español**, aunque el aviso esté en inglés, alemán, francés o portugués.
- **Funciones:** verbo en infinitivo + objeto, de 3 a 8 palabras, hasta 10, sin nombres de empresa ni de producto
  interno.
- **Requisitos:** un elemento por habilidad. "Java, Spring Boot, Kafka" son tres; en el piloto venían agrupados.
- **Obligatorio o deseable:**
  - deseable = `false` cuando el texto dice "deseable", "plus", "nice to have", "preferred", "bonus", "von Vorteil",
    "wünschenswert", "idealmente" o "valorable";
  - si no lo dice, `true`.
- **Formación:** nivel cerrado (`secundaria`, `tecnico`, `universitario_en_curso`, `universitario_completo`,
  `maestria`, `doctorado`, `null`).
- **Idioma:** nivel MCER o `basico` / `intermedio` / `avanzado` / `nativo`.
- **Se ignora:**
  - presentación de la empresa;
  - beneficios y salario;
  - instrucciones de postulación;
  - texto legal o de igualdad de oportunidades;
  - datos de contacto.
- **No inventar:** si el texto no lo dice, el campo va en `null` o vacío. `texto_suficiente: false` cuando el texto es
  un extracto cortado.
- Texto enviado: `description` + `requirements` + `functions`, sin repetir, hasta 6 000 caracteres. El corte en
  2 500 del piloto dejó ofertas incompletas.
- 5 ofertas por petición. Las instrucciones van primero y son idénticas en todas las peticiones, para aprovechar la
  caché.
- **Reutilización:** antes de enviar se busca el `text_hash` (texto normalizado). La misma descripción en otra región
  o fuente toma la extracción ya hecha sin costo.

### 3.3 Muestra por rol y semestre

**Tope de 200 vacantes por rol y semestre**, en este orden:
1. una vacante por `vacancy_key` (si no hay, por oferta);
2. primero Perú, después LatAm (México, Chile, Colombia, Argentina, Brasil…) y después el resto;
3. dentro de cada grupo, primero el texto completo y luego al azar con semilla fija (reproducible).

El tope casi no recorta el texto completo, porque solo 8 roles pasan de 100. Sí recorta los extractos y, a futuro,
reed. Con 200 ofertas, el margen de un porcentaje es de ±7 puntos (95 %). Con 30 es de ±18: de ahí el umbral de
§4.

**Con texto completo:**

| Semestre | Vacantes enviadas | Fuentes |
|---|---:|---|
| 2025-s2 | 799 | Remotive 624, Arbeitnow 173 |
| 2026-s1 | 848 | Arbeitnow 840 |
| 2026-s2 | 2 860 | Arbeitnow 2 782, Get on Board 30, fuentes nuevas 33 |
| **Total** | **4 507** | |

**Con extractos (solo si decides incluirlos):** 16 354 (2025-s1 909, 2025-s2 7 900, 2026-s1 3 685, 2026-s2 3 860).

Sumando texto completo y extractos, la muestra tiene en Perú 0, 0 y 6 vacantes (2025-s2, 2026-s1, 2026-s2) y en
LatAm 578, 576 y 666. Casi todas las de LatAm son extractos de Adzuna de Brasil y México.

### 3.4 Agrupar funciones y requisitos parecidos

| Opción | Cómo | A favor | En contra |
|---|---|---|---|
| A. Catálogo por rol **antes** de extraer | La IA propone de 20 a 30 funciones por rol y la extracción elige de esa lista | Salida cerrada, porcentajes directos | Hay que revisar 93 listas antes de ver datos. Sesga: lo que no está en la lista se pierde. Roles sin muestra = catálogo inventado |
| **B. Agrupación posterior (recomendada)** | 1) Extracción libre en español normalizado. 2) Requisitos técnicos → entidad del Observatorio (matcher existente, gratis). 3) Con IA, las frases distintas se agrupan en elementos canónicos de `requirement_items` (clase `funcion` o `requisito`, como ya decidiste): requisitos en un catálogo global, funciones por familia de roles (12 familias) con alias. 4) I+D revisa en Excel (descarga y carga desde el módulo, como el catálogo de roles) | El catálogo sale de lo que el mercado pide. Se revisa una vez y lo nuevo se une por alias. Sirve para "Sin match ISIL" y para el vínculo con competencias | Una pasada extra de IA (barata). Mientras I+D no revise, los nombres son provisionales (aviso en la página) |

Recomiendo la **B**. Las funciones van por familia y no por rol: un "Diseñar APIs REST" sirve a Backend, Full Stack
e Integración, y 12 listas se revisan mejor que 93. La página filtra por rol igual, porque cada oferta tiene su rol.

### 3.5 Costo estimado

**Base de cálculo:**
- gpt-4.1-mini Batch: 0,20 USD por millón de tokens de entrada y 0,80 USD por millón de salida.
- 3,6 caracteres por token.
- 300 tokens de instrucciones por oferta.
- Salida: 450 tokens por oferta con texto completo y 150 con extracto.
- En las fases anteriores, la estimación por esta vía coincidió con lo real (3,28 frente a 3,3 USD).

| Parte | Ofertas | Tokens (entrada / salida) | Costo |
|---|---:|---:|---:|
| Validación: 50 ofertas, llamadas directas (sin descuento) | 50 | 0,09 M / 0,02 M | **≈ 0,10 USD** |
| **Histórico 2025-2026, texto completo, tope 200** | 4 507 | 6,7 M / 2,0 M | **≈ 3,0 USD** |
| Ídem sin tope | ≈ 5 400 | 8 M / 2,4 M | ≈ 3,6 USD |
| Extractos con tope 200 (opcional, no recomendado) | 16 354 | 4,6 M / 2,5 M | + ≈ 2,9 USD |
| Extractos sin tope | ≈ 30 000 | | + ≈ 5,3 USD |
| Agrupación del catálogo (frases distintas → elementos, por familia) | ≈ 30 000 frases | ≈ 1,5 M / 0,5 M | ≈ 0,5-1 USD |
| **Total único recomendado** (validación + histórico con texto completo + catálogo) | | | **≈ 3,6-4,1 USD** |

**Costo diario de lo nuevo.** Va por la Batch API también: se envía en una corrida de `jobs:run-all` y se recoge en
la siguiente, y un día de demora no afecta a un indicador semestral. Cada oferta con texto completo cuesta ≈ 0,00065
USD.

| Escenario | Ofertas con texto completo al mes (tras tope y `text_hash`) | Al mes | Al día |
|---|---:|---:|---:|
| Hoy (Arbeitnow y Get on Board) | ≈ 1 500 | ≈ 1 USD | ≈ 0,03 USD |
| + Computrabajo y fuentes nuevas (GLPI) | ≈ 2 500-3 500 | ≈ 1,6-2,3 USD | ≈ 0,05-0,08 USD |
| + `OfferText::fill()` + detalle de reed | hasta ≈ 6 000 (el tope de 200 frena los roles grandes) | ≈ 3-4 USD | ≈ 0,1-0,13 USD |

Todo nuevo de Perú y LatAm se procesa siempre, sin tope. Hay además un tope por corrida (`--max-offers`, valor por
defecto en el comando, sin variable nueva en `.env`) y se respeta el interruptor de la IA de `AiSettings`.

### 3.6 Validación antes de procesar todo

`requirements:extract --sample=50 --direct` hace llamadas directas por ≈ 0,10 USD y escribe solo en staging.

**Muestra estratificada:**
- 15 en español: Get on Board, Hireline y Computrabajo si ya hay;
- 15 en inglés: Arbeitnow, Working Nomads y Lever;
- 10 en alemán: Arbeitnow y Bundesagentur;
- 5 en francés o portugués;
- 5 extractos de Adzuna, para que veas cuánto dan;
- al menos 12 roles distintos.

**Qué entrego:** un Excel `muestra_requisitos_50.xlsx` con el texto original (sin correos, URLs ni teléfonos), el JSON
extraído y columnas para que marques "correcto / incorrecto / falta" en:
- funciones;
- requisitos;
- obligatorio o deseable;
- años de experiencia;
- formación;
- idiomas.

**Para pasar al histórico:**
- ≥ 90 % de los elementos correctos;
- ≥ 85 % de acierto en obligatorio o deseable;
- 0 elementos tomados de beneficios o de la presentación de la empresa.

Si no se cumple, se ajusta el prompt y se repite con otras 50 ofertas (otros 0,10 USD).

---

## 4. Diseño de la página

Sigue los mockups 02 y 03 y el estilo de Hallazgos por rol (`DashboardRoles/Index`): `IndicatorHeader`, chips de
tipo, tooltips ⓘ con toque en celular y patrones responsive de la fase 3.

**Dónde y cómo se filtra:**
- Ruta `/dashboard/indicators/requirements`, en Indicadores → Roles y Competencias → "Requisitos y funciones".
- Encabezado: "Roles y competencias · NUEVO", título, descripción y fecha del precálculo.
- **Filtros en la URL:**
  - año y semestre (por defecto, el actual en hora de Perú);
  - carrera ISIL ("Todas las carreras ISIL" o una de las 9; filtra los roles por carrera principal, y opcionalmente
    la secundaria);
  - **rol**: lista con búsqueda, agrupada por familia, con el número de ofertas con texto al lado; "Todos los roles
    de la carrera" suma los roles;
  - **ámbito**: Todos / Perú / LatAm / Resto del mundo. Por defecto "Todos", con el aviso de qué parte es Perú.
- **Barra de muestra**, siempre visible: "Calculado sobre **N ofertas con texto completo** de M ofertas del rol
  (x %) · Perú a · LatAm b · otros c · idiomas: inglés 69 %, alemán 21 %…". Su ⓘ explica qué es texto completo y por
  qué no se usan los extractos.
- **Avisos según la muestra:**
  - **amarillo, "Muestra insuficiente"** con menos de 30 ofertas con texto completo en el rol y semestre: los
    porcentajes se ven atenuados, sin ranking ni variación;
  - **gris, "Muestra pequeña"** de 30 a 99: porcentajes visibles con el margen en el ⓘ;
  - **aviso de catálogo:** "Nombres provisionales: catálogo en revisión por I+D", mientras `requirement_items` no
    esté aprobado.

**Pestañas:**

1. **Requisitos.** Chips: Todos · Técnico · Blando · Formación · Experiencia · Idioma · Certificación.
   - Cada fila: puesto, nombre, chip de tipo y **una barra en dos tonos**:
     - obligatorio, oscuro;
     - deseable, claro.
   - Al lado, el % total y debajo "obligatorio x % · deseable y %".
   - Variación frente al semestre anterior solo si hay ≥ 50 ofertas con texto en ambos; si no, "—" con ⓘ.
   - ⓘ de la fila: "Lo piden X de N ofertas con texto completo del rol: A como obligatorio, B como deseable".
   - Los requisitos técnicos ligados a una entidad muestran también "en todas las ofertas del rol: z %" (de los
     pivotes, con extractos).
2. **Experiencia y formación.** Son bloques pequeños, no rankings:
   - años mínimos en tramos (0-1, 2-3, 4-5, 6+, no indica);
   - nivel de formación;
   - idiomas con su nivel.
   - Los años se calculan también con los extractos, por expresión regular y con su propio N.
3. **Funciones.** Ranking de funciones (elementos de clase `funcion`) con el %. Más adelante, el chip de competencia
   ("Funciones → competencias" del mockup) cuando exista el vínculo revisado.
4. "Sin match ISIL", "Matriz de oportunidad" y "Perfil por nivel": pestañas visibles pero deshabilitadas, con "Próximamente".
   Dependen del vínculo con las competencias.

**Panel de detalle.** Se abre con clic en un requisito o función, como el panel de rol (`?item=`, se puede compartir).
Muestra:
- el nombre canónico y sus variantes (alias) con su frecuencia;
- obligatorio o deseable;
- ámbito y portal;
- **ejemplos de ofertas**: título, empresa, portal, país, fecha y la frase original resaltada, con un enlace a
  "Detalle de oferta". Sin datos personales.
- Páginas de 25 en el servidor, con recargas parciales de Inertia.

**Excel.** `/dashboard/indicators/requirements/export?year=&period=&career=&role=&scope=` descarga:
- una hoja de requisitos (tipo, obligatorio, deseable, %, N);
- una de funciones;
- una de experiencia, formación e idiomas;
- una de la muestra (N por rol y por ámbito).

**Responsive.**
- **Filtros:** en celular se apilan; el rol pasa a una hoja inferior con búsqueda.
- **Ranking:** las filas pasan a tarjetas.
- **Panel lateral:** a pantalla completa.
- **Tooltips:** con toque, como en la fase 3.

---

## 5. Tablas, comandos e integración

### 5.1 Migraciones (idempotentes: `Schema::hasTable` / `hasColumn`; no tocan `job_offers`)

| Migración | Tablas |
|---|---|
| `2026_12_09_000001_create_requirement_catalog_tables.php` | **`requirement_items`**: id, slug, nombre en español, `class` (`requisito`/`funcion`), `type` (técnico, blando, formación, experiencia, idioma, certificación, otro), `family` (familia de roles; solo funciones), `entity_type` y `entity_id` (si es una tecnología, lenguaje o certificación del Observatorio), `status` (propuesto/aprobado/descartado), `review_note`, `reviewed_by`, `reviewed_at`. **`requirement_item_aliases`**: `alias_hash` (único), frase normalizada, `item_id`, `origin` (ia/manual/regla). **`requirement_item_competency`**: se crea vacía, para la pestaña Funciones → competencias |
| `2026_12_09_000002_create_job_offer_extraction_tables.php` | **`job_offer_extractions`**: `job_offer_id` (PK), `text_hash`, `role_id` del momento, `lang`, `text_kind` (completo/extracto), `years_min`, `years_max`, `years_required`, `education_level`, `education_required`, `payload` (JSON validado), `status` (staging/aplicado/error), `ai_batch_id`, `prompt_version_id`, `model`. **`job_offer_requirements`**: `job_offer_id`, `item_id` (nullable hasta agrupar), `class`, `type`, `required` (1 obligatorio / 0 deseable), `level` (idiomas), `alias_hash`, `origin` (ia/pivote/regla) |
| `2026_12_09_000003_create_requirement_indicator_period.php` | **`requirement_indicator_period`**: año, semestre, `role_id`, `scope` (todos/pe/latam/resto), `item_id`, `class`, `type`, `n_required`, `n_desirable`, `n_base` (ofertas con texto del rol y ámbito), `calculated_at`. Índice (year, period, role_id, scope). Los tramos de experiencia, formación e idiomas van en la misma tabla, como elementos de tipo fijo |

**Se reutilizan:**
- `ai_batches` / `ai_batch_requests` / `ai_prompts` / `ai_prompt_versions`, con `kind = 'requisitos'`;
- `BatchRunner`;
- el cálculo de costo de `Cost`;
- `IndicatorFacts` para el registro de refrescos;
- `vacancy_key` y `TitleKey`.

`indicator_facts` no se usa para el detalle: hace falta `item_id` y la separación obligatorio/deseable, y una tabla
propia deja índices simples.

**Comandos para el despliegue:**
```bash
php artisan migrate --path=database/migrations/2026_12_09_000001_create_requirement_catalog_tables.php --force
php artisan migrate --path=database/migrations/2026_12_09_000002_create_job_offer_extraction_tables.php --force
php artisan migrate --path=database/migrations/2026_12_09_000003_create_requirement_indicator_period.php --force
```

Las tres son `CREATE TABLE`, así que no bloquean `job_offers` ni obligan a detener los scrapers.

### 5.2 Comandos de consola (sin Jobs ni colas nuevas; los que van a `jobs:run-all` corren en la cola default)

| Comando | Para qué |
|---|---|
| `requirements:extract --sample=50 --direct` | Validación (§3.6). Escribe en staging y genera el Excel de revisión |
| `requirements:extract-history --dry-run \| --submit \| --collect [--since=2025-01-01] [--cap=200] [--scope-first=pe,latam] [--include-extracts]` | Histórico por la Batch API. Respeta el interruptor de la IA y se niega si la validación no está aprobada (marca en `ai_prompt_versions`) |
| `requirements:apply [--dry-run]` | JSON → `job_offer_requirements`. Une alias, liga técnicos con entidades (matcher) y agrega los años por expresión regular para los extractos (sin IA) |
| `requirements:catalog --propose \| --export \| --import=archivo.xlsx` | Agrupación con IA (§3.4) y revisión de I+D por Excel, también desde el módulo "Clasificación con IA" |
| `requirements:export` / `requirements:import ruta [--dry-run] [--refresh]` | Llevar extracciones, catálogo y alias de la copia local a QA o producción |
| `requirements:daily` | Lo nuevo de cada día: recoge el lote de ayer y envía las ofertas nuevas con texto completo, con el tope por rol y semestre y `--max-offers` |

### 5.3 Integración

**`jobs:run-all`**, después de `job-offers:mark-duplicates` y antes de `indicators:refresh-all`:

```php
// Requisitos y funciones: recoge el lote de ayer y envía las ofertas nuevas con texto completo (Batch API).
'requirements:daily',
```

**`indicators:refresh-all`** suma `'requisitos' => RequirementFacts::refresh($year, $period)` en
`IndicatorRefresher::INDICATORS`:
- recalcula el semestre en curso y el anterior;
- reemplaza en una transacción, así la página nunca se ve vacía;
- se puede correr solo con `--only=requisitos`;
- la página lee solo `requirement_indicator_period`.

**Dependencia: el rol de las ofertas nuevas.**
- **`roles:classify` diario no existe todavía** (ANALISIS.md §8.2). Hoy una oferta nueva tiene rol solo si su título
  ya estaba asignado.
- Los títulos nuevos (≈ 4 % de las ofertas TI por semestre) quedan fuera de este indicador y de Hallazgos por rol.
- Propongo hacerlo junto con `requirements:daily`: unos 0,4 USD al mes, ya estimados en fase 1.

---

## 6. Plan y decisiones

| Paso | Qué | Costo |
|---|---|---|
| 0 | Desplegar GLPI (detalle de Computrabajo) y correr `computrabajo:fill-details` | — |
| 1 | `OfferText::fill()` en los scrapers antiguos. Medir el detalle de reed con `jobs:test-source` (con tu aprobación) | — |
| 2 | Migraciones, `requirements:extract --sample=50` y tu revisión del Excel | ≈ 0,10 USD |
| 3 | Histórico con texto completo, `apply` y catálogo propuesto | ≈ 3,5-4 USD |
| 4 | Revisión del catálogo por I+D (Excel) | — |
| 5 | Página, Excel y precálculo; `requirements:daily` y `roles:classify` en `jobs:run-all` | ≈ 1-4 USD al mes |

**Decisiones que necesito:**

1. **Denominador:**
   - **Recomendado:** funciones, blandas, formación e idiomas solo con texto completo (≥ 1 000 caracteres);
     experiencia y técnicos, también de extractos, sin IA.
   - Alternativa: tu regla de más de 300 caracteres para todo; los porcentajes se hunden (§1.3).
2. **Extractos por la IA:**
   - **Recomendado:** no.
   - Incluirlos costaría ≈ 2,9 USD más con tope.
3. **Agrupación:**
   - **Recomendado:** la posterior (B), con catálogo de requisitos global y funciones por familia, revisado por I+D.
4. **Tope:** 200 vacantes por rol y semestre, con Perú y LatAm siempre completos. ¿Lo apruebas?
5. **Umbrales:** menos de 30 = muestra insuficiente; de 30 a 99 = muestra pequeña; variación solo con ≥ 50 en ambos
   semestres.
6. **Antes del indicador:** ¿hago `OfferText::fill()` y la prueba del detalle de reed (≈ 10 peticiones, sin IA)?
7. **Validación:** ¿apruebas gastar ≈ 0,10 USD en la muestra de 50? Es lo primero que costaría dinero.
8. **`roles:classify` diario** junto con este trabajo (≈ 0,4 USD al mes).

---

## 7. Recolección de texto en local y validación (2026-12-08/09)

Todo se hizo en `observatorio_2` (local), sin producción. Respuestas aplicadas: solo texto completo, sin extractos,
agrupación posterior revisable por I+D, tope de 200 por rol y semestre con Perú y LatAm completos, umbrales
30 / 30-99 / 50.

### 7.1 Qué se corrió

| Paso | Resultado |
|---|---|
| `jobs:import-source {fuente} --refresh --limit=1000` (7 fuentes) | 1 330 nuevas, todas con descripción: Bundesagentur 722, Lever 291, SmartRecruiters 168, Ashby 135, Hireline 11, Working Nomads 3, Workable 0. Las ATS solo traen las empresas configuradas |
| `computrabajo:fill-details` (reanudable; Perú desde 2026-10-01, resto desde 2026-10-15) | 439 completadas (Perú 61, México 158, Colombia 97, Chile 87, Argentina 36), 193 con funciones; 491 ya retiradas |
| `computrabajo:search-ti --country=pe` (nuevo: categoría Informática / Telecomunicaciones + 9 búsquedas) | ≈ 2 870 nuevas de Perú con detalle; 571 descartadas por título no TI. Se cortó dos veces sin error y se reanudó |
| `OfferText` en los scrapers antiguos (Adzuna, Arbeitnow, reed, Jooble, USAJOBS) | description al crear y al reencontrar; reed pide el detalle completo de cada oferta nueva |
| `offers:backfill-text reed` | 3 943 ofertas de reed con descripción completa (avisos vigentes desde 2026-10-15) |
| `offers:backfill-text arbeitnow` | 28 completadas: el listado vigente (5 182 avisos) casi no coincide con lo guardado en la copia |
| `ai:classify --kind=offers --since=2026-12-08` (nuevo filtro) | 3 913 ofertas, **0,27 USD reales** (0,2154 + 0,056) |
| `roles:classify` (nuevo, diario en `jobs:run-all`) | 1 060 títulos nuevos, **0,0549 USD reales** |
| `job-offers:mark-duplicates` | 2 filas más (2 943 en total) |

Corrección encontrada en el camino: `TiTitles` apagaba el staging local en cuanto existía una oferta "ti" (lo
que escribe `ai:classify` en lo nuevo) y Hallazgos por rol veía 2 059 ofertas TI en vez de 226 865. Ahora el
staging se usa mientras el histórico siga sin aplicar.

### 7.2 Texto disponible antes → después (TI con rol, sin duplicados)

| Semestre | Con rol | > 300 car. | ≥ 1 000 car. | Perú con rol | Perú > 300 | Roles con ≥ 30 con texto completo |
|---|---:|---:|---:|---:|---:|---:|
| 2025-s2 | 59 624 → 59 675 | 19 677 → 19 718 | 830 → 870 | 613 | 0 | 10 → 10 |
| 2026-s1 | 68 508 → 68 632 | 11 008 → 11 124 | 1 064 → 1 180 | 560 | 0 | 8 → 11 |
| 2026-s2 | 65 937 → **67 606** | 18 568 → **22 778** | 3 985 → **8 013** | 435 → **1 139** | 7 → **752** | 40 → **56** (51 en vacantes únicas) |

2026-s2 por portal (≥ 1 000 car.): Arbeitnow 3 763, reed 0 → 2 164, Computrabajo 0 → 908, Bundesagentur 19 → 649,
Lever 6 → 126, SmartRecruiters 1 → 107, Ashby 1 → 77, Get on Board 161. Lo recuperado es del semestre en curso:
los avisos anteriores ya no están publicados.

### 7.3 Validación con 50 ofertas

`requirements:extract --sample=50 --direct`: 50 ofertas, 31 roles, 15 en español (6 de Perú), 15 en inglés, 12 en
alemán, 8 en portugués; **0,0467 USD reales**. Excel de revisión: `storage/app/requirements/muestra_requisitos_50.xlsx`
(no se versiona: tiene el texto de las ofertas).

Promedio por oferta: 7,4 funciones, 9,9 requisitos (1,9 deseables), 3,3 habilidades blandas, 0,6 idiomas; años de
experiencia en 28 de 50, formación en 27 de 50; ninguna marcada como texto insuficiente.

Lo que se ve en una primera lectura (para revisar en el Excel):

- Cuando el aviso lista tareas como "conocimientos", la IA repite las funciones como requisitos (p. ej. "Monitoreo de
  eventos", "Escalamiento de incidentes").
- Algunas conductas quedan como requisito "otro" ("Mentoring") en vez de función o habilidad blanda.
- Formación a veces vaga ("Carrera Profesional"); idiomas sin nivel cuando el texto no lo dice.
- Datos de origen: Arbeitnow guarda país "El Salvador" o "Latinoamérica" para avisos alemanes o remotos (no es de
  la extracción).

El histórico (≈ 5 300-6 500 ofertas con texto completo, ≈ 3,5-4 USD por la Batch API) **no se procesa** hasta tu
revisión.

### 7.4 Segunda validación (prompt v2, 2026-12-09)

Ajustes pedidos tras la primera validación:

1. Tareas listadas como "conocimientos" van solo en funciones.
2. Conductas en habilidades blandas o funciones, nunca en requisitos "otro".
3. Tipo de requisito: tecnología/herramienta, conocimiento técnico, certificación, dominio (sector), otro;
   se mantiene obligatorio/deseable.
4. Formación normalizada: nivel (técnico, universitario, posgrado) y área (sistemas, computación, ingeniería,
   afines, no_indica).
5. Idiomas con nivel o "sin_nivel".

Implementación: `database/data/ai_prompts/requisitos_v2.txt` (con un ejemplo concreto de salida) y
`RequirementExtractor::normalize()` + `refine()` (limpieza determinista: conducta en "q" → blandas; requisito que
repite una función o un conocimiento con forma de tarea cuyas palabras están en una función → se quita; idioma en
"q" → idiomas; formación en "q" → se quita). Versión del prompt `v2.2`; las extracciones de versiones anteriores se
archivan en `storage/app/requirements/reemplazadas.jsonl` antes de reemplazarse.

Recorrido:

- v2: la IA copió la plantilla (`"t":"requisito"`) y dejó los requisitos sin nombre (49 de 50 ofertas). Se
  corrigió el prompt.
- v2.1: 50 ofertas nuevas (20 Perú, 15 LatAm, 15 resto; 5 en alemán) más los casos 1 y 2 de la primera validación.
- v2.2: `refine()` aplicado a esas 52 sin IA.

Costo de esta segunda validación: 0,0463 (v2 fallida) + 0,0443 + 0,0017 = **0,0923 USD**.

Resultado v2.2 (52 ofertas): 7,6 funciones, 8,0 requisitos (60 deseables en total), 2,7 blandas por oferta.
Requisitos por tipo: tecnología 268, conocimiento 134, otro 9 (licencias, disponibilidad para viajar,
residencia, clearance), dominio 3, certificación 0. Formación en 36: universitario 20 y técnico 16 (con
"técnico o universitario" se toma el mínimo); área afines 22, sistemas 5, no_indica 4, computación 3,
ingeniería 2. Idiomas 14: intermedio 7, sin_nivel 3, avanzado 2, B2 1, nativo 1.

Excel de revisión: `storage/app/requirements/muestra_requisitos_v2.2_52.xlsx`. Se regenera sin IA con
`requirements:extract --excel-only`.

### 7.5 Llevar las extracciones a producción (export/import)

`roles:export-assignments` / `roles:import-assignments` cruzan por `title_key` (un dato del título, igual en
todos los entornos). Las extracciones son **por oferta** y los ids difieren entre entornos, así que se agregaron:

- `requirements:export-extractions [--prompt-version=v2.2] [--origin=historico] [--file=…]`: JSON por líneas
  (gzip). Cada línea lleva:
  - la clave de la oferta, `{source, external_id, url}`;
  - el rol por slug;
  - `text_hash`, el payload, el modelo y la versión del prompt.

  Las frases no viajan: se reconstruyen del payload, igual que al extraer.
- `requirements:import-extractions archivo [--dry-run] [--same-text]`: cruza primero por **url** (única en
  `job_offers`, con índice; todas las filas la tienen) y, si no, por **fuente + external_id** (todas las fuentes
  lo tienen salvo Computrabajo).
  - Idempotente. Nunca reemplaza una extracción de versión igual o más nueva.
  - Informa las ofertas que no existen en el entorno (por fuente) y las que tienen un texto distinto: por
    ejemplo reed, que en producción solo tiene el extracto de la API.
  - Por defecto las importa igual, porque es la misma vacante y la extracción salió del texto más completo. Con
    `--same-text` solo importa las de texto idéntico.

Probado en local: 148/148 por url; con las url alteradas, 85 por id externo, 1 inexistente y 1 texto distinto;
la inserción real reproduce la extracción con sus 15 frases.

Requisitos en producción: desplegar `observer` y correr las 3 migraciones `2026_12_09_00000{1,2,3}` con `--path`.

### 7.6 Qué parte del histórico local existe en producción y costo

La copia local llega hasta el id 762705 (2026-11-24). Todo lo creado después es de la recolección local del
2026-12-08/09.

Conjunto que procesaría el histórico: TI con rol, sin duplicados, texto ≥ 1 000, una por vacante, tope 200 por
rol y semestre, Perú y LatAm completos. Son **7 616 ofertas**.

| Grupo | Ofertas | De ellas 2026-s2 | Perú | ¿Existe en prod? |
|---|---:|---:|---:|---|
| A. Ya estaban en la copia, mismo texto (Arbeitnow, Remotive, GetOnBoard…) | 4 753 | 2 999 | 4 | Sí: cruzan por url |
| D. Ya estaban en la copia, texto recuperado en local: reed | 1 130 | 1 130 | 0 | Sí. En prod solo tienen el extracto (< 1 000 car.) |
| D. Ya estaban en la copia, texto recuperado en local: Computrabajo (fill-details) | 291 | 291 | 48 | Sí, pero sin el texto completo |
| B. Nuevas en local: 7 fuentes (Bundesagentur, Lever, SmartRecruiters, Ashby…) | 843 | 676 | 0 | Solo si prod corre `jobs:import-source` |
| C. Nuevas en local: búsqueda TI de Perú en Computrabajo | 599 | 599 | 599 | Solo si prod corre `computrabajo:search-ti` (o si su scraper vio la misma url) |

Los grupos A y D (**6 174, el 81 %**) existen en producción con certeza. Los de D se importan aunque el texto de
producción sea más corto.

Los grupos B y C (**1 442, el 19 %**) solo existirán si producción corre el código de `observer` (import-source,
search-ti), que no está en `master`. En ese caso, lo que siga publicado se cruzará por url o id externo. Las
ofertas de ATS duran semanas: las de Bundesagentur con 50 por corrida, y las demás de 40 a 100.

**Perú:** 599 de las 651 ofertas peruanas del conjunto vienen de la búsqueda nueva (C) y otras 48 de
fill-details (D). Para que Perú llegue a producción hay que correr allí `computrabajo:search-ti` o importar
también las ofertas, no solo las extracciones.

Costo (gpt-4.1-mini, prompt v2.2; ≈ 3 750 caracteres de texto promedio por oferta):

| Alcance | Ofertas | Batch API | Directo |
|---|---:|---:|---:|
| Todo el histórico (2025-s1 a 2026-s2) | 7 616 | **4,90 USD** | 9,80 USD |
| Solo 2026-s2 | 5 695 | **3,66 USD** | 7,33 USD |
| 2025-s1 a 2026-s1 | 1 921 | 1,23 USD | 2,47 USD |
| Solo lo que existe en prod (A + D) | 6 174 | 4,03 USD | 8,05 USD |

La estimación subió frente a la de antes de la recolección (5 332 ofertas, 3,4 USD) por el texto nuevo y porque el
prompt v2 es más largo.

### 7.7 Histórico procesado (2026-12-09)

`requirements:extract --submit` (Batch API, prompt v2.2): 5 lotes (uno de prueba con 10 ofertas y 4 de hasta
400 peticiones), **7 568 ofertas, 7 568 guardadas, 0 peticiones con error, 3,71 USD reales** (estimado 4,86).
81 marcadas por la IA como texto insuficiente (no cuentan en el indicador). Tardó unos 10 minutos.

Precálculo `indicators:refresh-all --only=requisitos`: 6 semestres en 29,7 s (paso más largo 8 s, 2026-s2).

| Semestre | Ofertas con texto | Roles con ≥ 30 |
|---|---:|---:|
| 2025-s2 | 837 | 9 de 64 |
| 2026-s1 | 1 055 | 8 de 81 |
| 2026-s2 | 5 621 (Perú 651, LatAm 458) | 52 de 93 (16 con ≥ 100) |

Lo que se ve (2026-s2, todos los roles):

- **Requisitos:** comunicación 65 %, trabajo en equipo 50 %, inglés 32 %, Python 28 %, SQL 13 %, AWS 12 %.
- **Experiencia:** el 56 % no indica años.
- **Formación:** universitario 33 %, técnico 10,5 %.

En Perú (651 ofertas):

- **Requisitos:** comunicación 28 %, inglés 19 %, SQL 14 %, Power BI 13 %, Python 12 %, Excel 11 %.
- **Experiencia:** 0-1 años 35 %, 2-3 años 40 %.
- **Formación:** técnico 55 %, universitario 42 %.

Límites conocidos (antes del catálogo de I+D):

- **Funciones** sin agrupar: casi cada frase es única (la primera llega a 1,7 %). El ranking de funciones solo sirve
  después de la agrupación (`requirement_items`).
- Variantes del mismo requisito por separado: "APIs REST" / "REST APIs", "Go" / "Golang".
- **Variación** 2026-s2 frente a 2026-s1:
  - 2026-s1 está dominado por Arbeitnow (avisos alemanes) y 2026-s2 tiene reed, Computrabajo y las fuentes nuevas;
  - "Alemán −34 pp" es un cambio de fuentes, no del mercado;
  - la variación se muestra con ≥ 50 ofertas en ambos semestres, pero conviene leerla con cuidado hasta que la mezcla
    de fuentes se estabilice.

Página: `/dashboard/indicators/requirements` (menú Roles y Competencias → "Requisitos y funciones").

- **Filtros:** semestre, carrera ISIL, rol con búsqueda (con las ofertas con texto de cada rol) y ámbito.
- **Barra de muestra** y avisos: insuficiente < 30, pequeña 30-99, catálogo provisional.
- **Pestañas:**
  - Requisitos: chips por tipo; barra obligatorio / deseable; variación en pp;
  - Experiencia y formación;
  - Funciones;
  - Sin match ISIL, Matriz y Perfil por nivel: deshabilitadas.

Pendiente: el panel de detalle con ejemplos, el Excel, el catálogo (agrupación y revisión de I+D) y la extracción
diaria de lo nuevo (`requirements:extract --submit --origin=diario` en `jobs:run-all`).

Corrección: el tope de 200 por rol y semestre ahora cuenta las ofertas ya extraídas (primero). Antes se aplicaba
después de quitarlas y en producción, tras importar, habría vuelto a llenar 200 por rol.

Exportado: `storage/app/requirements/extracciones_20261209_235501.jsonl.gz` (7 620 extracciones v2.2, 2,1 MB).
