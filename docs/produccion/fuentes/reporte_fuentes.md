# Fuentes nuevas de ofertas: reporte de la fase 1 y recomendación

Medición del 2026-12-06 con `php artisan jobs:test-sources --all` (consulta «developer», 20 ofertas por fuente, sin escribir en la base). La tabla con todos los campos está en [prueba_fuentes.md](prueba_fuentes.md).

**Fuentes que ya existen y no se volvieron a medir:** Adzuna, Reed, Arbeitnow, Jooble, Computrabajo, GetOnBoard, Greenhouse, Remotive, RemoteOK, USAJOBS, Wantedly, BuiltIn, LinkedIn, Selecta, Jobicy y JobsDataFeeds.

**Leyenda:**
- **TI:** ofertas que pasan el filtro de palabras clave actual, de 20 pedidas.
- **Funciones y Requisitos:** % de avisos con esa sección.
- **Volumen/día:** estimación de avisos TI nuevos por día con la lista de empresas o páginas de la prueba.

## Recomendadas para integrar

| Fuente | Región | Acceso | TI | Desc. completa | Largo prom. | Funciones | Requisitos | Riesgo de bloqueo | Volumen/día | Recomendación |
|---|---|---|---|---|---|---|---|---|---|---|
| Lever | Global / LatAm (Kavak, Yuno…) | API pública, sin key | 19 | 100 % | 7.522 | 100 % | 100 % | Bajo: API documentada | 5–15 (sube con más empresas) | **Integrar** |
| Ashby | Global / remoto (Belvo, Deel…) | API pública, sin key | 20 | 100 % | 5.813 | 100 % | 95 % | Bajo: API documentada | 10–20 | **Integrar** |
| SmartRecruiters | Global / LatAm (Globant, Encora, NTT Data…) | API pública, sin key | 20 | 100 % | 4.465 | 100 % | 100 % | Bajo: API documentada | 20–40 | **Integrar** |
| Workable | Global / LatAm (Azumo, Jobsity…) | Widget público, sin key | 20 | 100 % | 6.580 | 100 % | 100 % | Bajo: no documentado, robots lo permite | 5–10 | **Integrar** |
| Hireline | México (y Colombia) | Scraping de fichas con JSON-LD | 20 | 100 % | 2.248 | 95 % | 100 % | Medio: sin API; robots permite listado y fichas, pausa de 1,5 s | 20–30 | **Integrar** (es la única LatAm que funciona) |
| Bundesagentur für Arbeit | Alemania | API con clave pública fija | 20 | 100 % | 2.978 | 40 % | 50 % | Medio: interfaz no oficial | 100+ (tope por corrida) | **Integrar** (texto en alemán) |
| Working Nomads | Remoto global | JSON público, sin key | 20 | 100 % | 3.975 | 100 % | 55 % | Bajo: sin paginación, ~37 avisos recientes | 10–20 | **Integrar** |
| InfoJobs | España | API oficial con key gratuita | — (falta key) | sí (ficha con `minRequirements`) | — | campo propio | campo propio | Bajo: API oficial | cientos | **Integrar al tener key** |
| Findwork.dev | Global / remoto TI | API con token gratuito | — (falta token) | por medir | — | — | — | Bajo | ~20 | **Integrar al tener token** (medir antes) |

## Condicionadas: necesitan permiso o cuidado con los términos

| Fuente | Región | Acceso | TI | Desc. completa | Largo prom. | Funciones | Requisitos | Riesgo / condición | Volumen/día | Recomendación |
|---|---|---|---|---|---|---|---|---|---|---|
| Himalayas | Remoto global | API pública (key gratuita opcional) | 18 | 100 % | 5.332 | 60 % | 75 % | Los términos piden atribución y prohíben la recolección masiva (cláusula 30A) y pasar datos a terceros | 50+ | **Solo con permiso escrito** |
| We Work Remotely | Remoto global | RSS | 17 | 100 % | 5.722 | 90 % | 85 % | El RSS se puede usar con atribución, pero los términos de la API prohíben guardar los datos | 10–20 | **Solo con permiso escrito** |
| HN «Who is hiring» | Global / remoto | API pública de HN (Algolia o la API oficial de Firebase) | 20 | 100 % | 1.212 | 0 % | 0 % | Los términos de YC prohíben el scraping. El texto es libre, sin secciones | ~500 al mes (1 hilo) | **No para este indicador**: sirve para habilidades, no para funciones y requisitos |

## No integrar

| Fuente | Motivo |
|---|---|
| Bumeran / Laborum | La página es una SPA y su API interna está detrás de Cloudflare (403 con desafío). No hay API para terceros; solo convenio comercial con Jobint |
| Trabajando.com | SPA sin avisos en el HTML; sus términos prohíben robots |
| Empleos Perú (MTPE) | SPA. Como alternativa existe el CSV abierto «Vacantes de la Bolsa de Trabajo – MTPE» en datosabiertos.gob.pe (sin descripción; última actualización agosto 2025) |
| Talento Perú (SERVIR) | Solo el listado (título, entidad, sueldo), la mayoría no TI. Para ver la ficha hay que hacer un postback JSF; no hay API ni dataset |
| Torre | API oficial con key personal, pero sin búsqueda por palabra y con resultados personalizados según el dueño de la key. Los endpoints antiguos ya no responden y robots prohíbe `/api/` |
| The Muse | API retirada (403 Cloudflare) |
| Careerjet | Exige afiliado, IP fija y Referer; solo da extractos y sus términos no permiten uso para investigación |
| Personio | Feed XML correcto y por secciones, pero de 12 empresas probadas solo 2 lo tienen abierto, sin avisos TI reales (el de Personio está lleno de avisos de prueba) |

## Keys y registro

No hace falta ninguna variable en `.env`: las keys se guardan en **Fuentes de scraping** (`scraping_sources.api_key`), que se edita desde administración.

| Fuente | Cómo obtenerla | Qué guardar |
|---|---|---|
| InfoJobs | Crear una aplicación en developer.infojobs.net (cuenta gratuita) | `clientId:clientSecret`, nombre «InfoJobs» |
| Findwork.dev | Crear una cuenta en findwork.dev; el token aparece en el perfil | El token, nombre «Findwork» |
| Himalayas (si se aprueba) | Pedir permiso por escrito y una key gratuita (60 req/min, 10 000/día) | La key, nombre «Himalayas» |
| Torre (no recomendado) | torre.ai/developer/api-keys | La key, nombre «Torre» |

## Notas para la fase 2

- **Workable:** los requisitos vienen en un campo propio. La heurística estricta del importador (`FunctionsSection`) no detecta las funciones porque el encabezado es «What you will build»; se ampliará o se usará el campo propio.
- **Lever y Personio:** traen las secciones como listas con título. Se guardarán directamente en `functions` y `requirements`.
- **Bundesagentur:** cerca de la mitad de los avisos no tienen encabezados reconocibles en alemán. Conviene ampliar los encabezados en alemán de `FunctionsSection` o dejar que `ai:classify` los extraiga.
- **Empresas de las ATS:** la lista es configurable. Cuantas más empresas con equipos en Perú y LatAm se agreguen, más volumen habrá.
