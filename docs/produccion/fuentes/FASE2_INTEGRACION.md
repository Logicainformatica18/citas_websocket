# Fuentes nuevas de ofertas: integración (fase 2)

Fuentes aprobadas: **Lever, Ashby, SmartRecruiters, Workable, Hireline, Bundesagentur y Working Nomads**. InfoJobs y Findwork también, pero solo corren si tienen API key guardada; sin key se omiten sin error. El reporte de la fase 1 está en [reporte_fuentes.md](reporte_fuentes.md).

## Cómo funciona

Hay un comando por fuente: `php artisan jobs:import-source {fuente}`. Corre dentro de `jobs:run-all`, cada fuente en su propio proceso, de modo que si una falla las demás siguen. Va antes de las normalizaciones y de `ai:classify`.

**Flujo, igual que los scrapers actuales:**
1. **Descarga.** El adaptador (`app/Services/JobSources/Sources/*`) descarga y normaliza: User-Agent genérico, pausa entre peticiones y 2 reintentos ante 429/5xx. Si la fuente bloquea (401/403/429/Cloudflare), la corrida se detiene y se registra el fallo de conexión.
2. **Filtro TI por título.** Se aplica la lista negra de `JobFilterTrait`, y además el título debe tener una palabra TI explícita o el aviso debe mencionar una entidad del catálogo.
3. **Exclusión por palabras clave.** La aplica el modelo `JobOffer` al crear: si el título coincide con una exclusión activa, la oferta no se guarda.
4. **Clasificación TI con IA.** La hace `ai:classify` en `jobs:run-all`. Si el título ya tiene decisión, la oferta la hereda al crearse por `title_key`.
5. **Rol y nivel.** Se asignan por `title_key` (Hallazgos por rol), igual que para las demás fuentes.
6. **Entidades.** Se detectan lenguajes, tecnologías y certificaciones con `OfferEntityLinker`, sobre el texto completo del aviso.
7. **Textos guardados desde la creación:**
   - `description`: el texto completo, con párrafos y viñetas;
   - `requirements`: la sección de requisitos o, si no la hay, el texto completo;
   - `functions`: la sección de funciones de la fuente o la heurística `FunctionsSection`.
   Si la oferta ya existía sin descripción, se completa.

**Deduplicación:**
- misma fuente + `external_id`;
- misma URL (índice único);
- entre fuentes: misma empresa normalizada («Stripe, Inc.» = «Stripe») + mismo `title_key` + publicación a ±10 días.
  Las ofertas históricas no tienen `title_key`; para ellas se calcula a partir del título.

**Eficiencia.** Los avisos ya guardados con descripción se omiten antes de pedir su detalle. El límite de cada corrida cuenta solo ofertas nuevas.

## Configuración en administración (Comandos Fuentes, `/sources`)

Cada fuente tiene su fila, con el mismo nombre que `job_offers.source`; ahí se ve cuántas ofertas tiene. Al editar una fila aparece el bloque **Importación**:

| Fuente | Máx. por corrida | Qué más se edita |
|---|---|---|
| Lever | 100 | Empresas: despegar, kavak, fintual, tala, toku, toptal, palantir, spotify, zoox |
| Ashby | 100 | Empresas: truelogic, addi, toku, kueski, duna, felix, ramp, supabase, replit, linear, posthog, zapier |
| SmartRecruiters | 80 | Empresas: BoschGroup:pe,mx,co,cl,br · Experian:co,cl,br · Sutherland:co,mx · Endava:ar,co · Wise:br · Stefanini1 |
| Workable | 40 | Empresas: azumo, jobsity, toptal, huggingface |
| Hireline | 40 | — (lee robots.txt en cada corrida y respeta su Crawl-delay; pausa mínima de 1,5 s; 3 páginas) |
| Bundesagentur | 50 | Consultas: Softwareentwickler, Developer, Data Engineer, DevOps, IT-Administrator |
| Working Nomads | 50 | — |
| InfoJobs | 50 | Consultas y **API Key** = `clientId:clientSecret`. App gratuita en developer.infojobs.net |
| Findwork | 50 | Consultas y **API Key** = token de findwork.dev (perfil → API) |

**Empresas:** una por línea, `slug` o `slug:pe,mx,co` para traer solo esos países.
- En SmartRecruiters el slug distingue mayúsculas.
- En Workable conviene agregar solo slugs comprobados (el de `apply.workable.com/{slug}`): consultar cuentas inexistentes provoca un bloqueo temporal (429).

## Comandos

```
php artisan jobs:import-source lever --limit=5        # una fuente, límite pequeño
php artisan jobs:import-source --all --dry-run        # todas, sin escribir
php artisan jobs:import-source smartrecruiters --refresh --limit=20   # completa descripción/funciones de lo ya guardado
php artisan jobs:test-source lever --limit=20 --show=3               # medición sin escribir (fase 1)
```
