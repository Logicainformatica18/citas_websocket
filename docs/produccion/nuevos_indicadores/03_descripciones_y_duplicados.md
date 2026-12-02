# Texto de las ofertas y avisos repetidos (diagnóstico, 2026-12-02)

Solo reporte: no se cambió ningún scraper ni dato.

## 1. Texto de las ofertas

**No hubo un cambio en julio de 2026.** `job_offers.description` está vacía para Adzuna, reed, Arbeitnow,
Computrabajo y Jooble en todos los meses y en las tres copias de producción (`observatorio_2`, `_3` y `_4`): esos
scrapers nunca la llenaron. Solo GetOnBoard (desde 2026-10), Jobicy, RemoteOK, Selecta y Wantedly escriben
`description`.

El texto de la API se guarda, cuando se guarda, en **`requirements`** (`OfferEntityLinker::plain(...)`):

| Portal | Qué da la API | Dónde queda | Ofertas con texto (2026) |
|---|---|---|---|
| Arbeitnow | descripción completa (HTML) | `requirements` (≈ 3 000-6 000 caracteres) | 38-100 % según el mes (≈ 50 %) |
| Adzuna | extracto de ≈ 500 caracteres (la API no da más) | `requirements` | 7-55 % según el mes |
| reed | extracto `jobDescription` (≈ 450 caracteres) en la búsqueda; completa en `/api/1.0/jobs/{id}` | `requirements` desde el commit `83c841c`/`bd41c7d` (2026-11-16), aún no en las copias | 0 % |
| Computrabajo | la lista no trae descripción; está en la página de la oferta | descripción y funciones desde `a60dee2` (2026-12-01), sin desplegar | 0 % |
| Jooble | extracto | `requirements` | ≈ 100 % (hasta 2026-05) |

Por qué falta en la mitad de Arbeitnow/Adzuna: solo algunos scrapers guardan el texto (`*ByLanguages`,
`*ByTechnologies`, `*ByCertifications` sí; `ArbeitnowByMethodologies`, `ReedByMethodologies`,
`ReedByCertifications`, `Computrabajo*` no), la oferta la crea el primero que la encuentra y, cuando otro scraper la
vuelve a encontrar, no completa el texto vacío.

No hay otra tabla con el texto (`job_offer_deletion_backups` solo guarda ofertas borradas). Lo que no se guardó se perdió.

### Corrección propuesta

1. Un ayudante común (`OfferText::fill($offer, $apiText)`) que todos los scrapers llamen al crear **y al reencontrar**
   una oferta: guarda el texto en `description` si está vacía (y mantiene `requirements` para no romper nada).
2. reed: pedir `GET https://www.reed.co.uk/api/1.0/jobs/{jobId}` para las ofertas nuevas (una llamada más por oferta
   nueva; ≈ 7 000 al mes) y guardar `jobDescription` completa.
3. Computrabajo: desplegar `a60dee2` (ya guarda descripción y funciones de las ofertas nuevas).
4. Adzuna: la API solo da el extracto; el texto completo exigiría leer la página del aviso (no recomendado).

### Recuperación retroactiva (comando propuesto `offers:backfill-text --source= --dry-run`)

| Portal | Cómo | Qué se puede recuperar |
|---|---|---|
| reed | `/api/1.0/jobs/{id}` con el número de `external_id` (`reed-57430983`) | solo avisos vigentes (≈ 4-6 semanas): en la copia, ≈ 7 400 ofertas desde 2026-10-15; en producción, las de las últimas semanas |
| Arbeitnow | la API lista solo los avisos vigentes (sin consulta por id): recorrer el listado y cruzar por `external_id` (slug) | las vigentes sin texto (≈ 4 600 desde 2026-10-15 en la copia) |
| Computrabajo | leer la página de la oferta (`url`) con el ayudante de `a60dee2` | solo avisos vigentes |
| Adzuna | — | nada más que el extracto |

Lo anterior a esas semanas no se puede recuperar.

## 2. Avisos repetidos (mismo título + empresa)

Ofertas TI 2025-07 a 2026-12 (`observatorio_4`, TI según el staging, sin dudosas):

| Portal | Ofertas TI | Avisos únicos (título + empresa) | Únicos por mes | Únicos por ciudad | Ofertas / únicos por mes |
|---|---|---|---|---|---|
| Adzuna | 122 893 | 77 771 | 87 100 | 96 409 | 1,41× (29 % repeticiones) |
| reed | 32 366 | 15 391 | 19 830 | 17 251 | 1,63× (39 %) |
| Jooble | 20 754 | 18 152 | 18 638 | 19 308 | 1,11× (10 %) |
| Computrabajo | 12 488 | 9 221 | 10 892 | 10 108 | 1,15× (13 %) |
| Arbeitnow | 9 980 | 8 125 | 8 845 | 8 723 | 1,13× (11 %) |
| GetOnBoard | 4 370 | 2 743 | 3 732 | 3 095 | 1,17× (15 %) |
| Otros (Remotive, Greenhouse, Jobicy, usajobs, RemoteOK, Wantedly) | 1 587 | 1 472 | 1 515 | 1 534 | ≈ 1,05× |
| **Total** | **204 438** | **132 875** | **150 552** | **156 428** | **1,36× (26 %)** |

Por semestre (únicos por mes): 2025-s2 25 % de repeticiones, 2026-s1 27 %, 2026-s2 27 %.

Los más repetidos son de reclutadores británicos en reed, varios con avisos de formación ("Trainee", "No experience
needed"), no de empleo: "Noir" ".NET Developer" 1 882; Qualify Nation "Trainee DevOps Engineer | No experience
needed" 679; ITOL Recruit "Trainee Cyber Security" 576, "Trainee AI Engineer" 488, "Web Developer Trainee" 448,
"Trainee Software Developer" 409, "Cyber Security Trainee" 373…

### Cómo contarlas (propuesta)

- **Aviso único = título normalizado (`title_key`) + empresa + mes**, por portal. Es el que mejor separa la
  republicación diaria de una vacante real repetida en otro mes; reduce los conteos en ≈ 26 % parejo entre semestres,
  así que las tendencias casi no cambian, pero los rankings por rol o empresa dejan de inflarse por un solo aviso.
- Mantener "ofertas" como cifra de volumen y añadir "avisos únicos" en los indicadores donde importa (roles, empresas,
  nivel). Hallazgos por rol ya usa avisos distintos (título + empresa) para el nivel más pedido.
- Aparte, revisar los avisos de formación ("No experience needed", "Trainee … Programme") con la exclusión por título.
