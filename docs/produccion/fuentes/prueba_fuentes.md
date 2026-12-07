# Prueba de fuentes de ofertas laborales

Generado por `php artisan jobs:test-sources` el 2026-12-06 19:33 (hora del servidor). No escribe en la base.

Consulta «developer», país —, hasta 20 ofertas por fuente. «TI» = título que pasa el filtro de palabras clave actual (lista negra de `JobFilterTrait` + exclusiones por título activas), sin IA; entre paréntesis, los que además tienen una palabra TI explícita. «Completa» = el texto completo del aviso (no un extracto; se entra al detalle si hace falta). «Funciones» y «Requisitos» = la descripción tiene un encabezado de esa sección (o la fuente las trae en un campo propio); entre paréntesis, funciones con la heurística estricta que usa hoy el importador (`FunctionsSection`).

| Fuente | Región | Acceso | HTTP / bloqueo | Ofertas | TI | Desc. completa | Largo prom. | Funciones | Requisitos | Ambas | Key |
|---|---|---|---|---|---|---|---|---|---|---|---|
| Bumeran | Perú (y AR, EC, PA, MX con otros dominios) | Scraping | 200 · Cloudflare · 561 ms | 0 | 0 (0) | 0 % | 0 | 0 % (0 %) | 0 % | 0 % | No |
| Trabajando.com | Chile (trabajando.pe redirige) | Scraping | 200 · 634 ms | 0 | 0 (0) | 0 % | 0 | 0 % (0 %) | 0 % | 0 % | No |
| Torre | LatAm y remoto global | API con key | 401 · 401 sin credenciales · 539 ms | 0 | 0 (0) | 0 % | 0 | 0 % (0 %) | 0 % | 0 % | Sí / ver detalle |
| Hireline | México (y Colombia: /co/empleos) | Scraping | 200 · 1288 ms | 20 | 20 (16) | 100 % | 2,248 | 95 % (70 %) | 100 % | 95 % | No |
| Empleos Perú (MTPE) | Perú | Scraping | 200 · 146 ms | 0 | 0 (0) | 0 % | 0 | 0 % (0 %) | 0 % | 0 % | No |
| Talento Perú (SERVIR) | Perú (sector público) | Scraping | 200 · 2665 ms | 10 | 5 (0) | 0 % | 0 | 0 % (0 %) | 0 % | 0 % | No |
| Laborum | Chile | Scraping | 200 · Cloudflare · 728 ms | 0 | 0 (0) | 0 % | 0 | 0 % (0 %) | 0 % | 0 % | No |
| Lever | Global (empresas con sede o equipos en LatAm) | API libre | 200 · 1498 ms | 20 | 19 (19) | 100 % | 7,522 | 100 % (100 %) | 100 % | 100 % | No |
| Ashby | Global (empresas con contratación en LatAm / remota) | API libre | 200 · 380 ms | 20 | 20 (20) | 100 % | 5,813 | 100 % (100 %) | 95 % | 95 % | No |
| SmartRecruiters | Global; filtro por país (q=, country=) | API libre | 200 · 543 ms | 20 | 20 (20) | 100 % | 4,465 | 100 % (100 %) | 100 % | 100 % | No |
| Workable | Global (consultoras con equipos en LatAm) | API libre | 200 · 439 ms | 20 | 20 (20) | 100 % | 6,580 | 100 % (0 %) | 100 % | 100 % | No |
| Personio | Europa (empresas con equipos remotos) | API libre (feed XML) | 200 · 478 ms | 0 | 0 (0) | 0 % | 0 | 0 % (0 %) | 0 % | 0 % | No |
| Himalayas | Remoto global (restricciones por país en cada aviso) | API libre | 200 · 281 ms | 20 | 18 (8) | 100 % | 5,332 | 60 % (40 %) | 75 % | 60 % | No |
| We Work Remotely | Remoto global | RSS | 200 · 571 ms | 20 | 17 (11) | 100 % | 5,722 | 90 % (60 %) | 85 % | 75 % | No |
| Working Nomads | Remoto global (incluye LATAM) | API libre | 200 · 666 ms | 20 | 20 (19) | 100 % | 3,975 | 100 % (75 %) | 55 % | 55 % | No |
| The Muse | EE. UU. principalmente; algunos remotos / flexibles | API libre | 403 · Cloudflare · 228 ms | 0 | 0 (0) | 0 % | 0 | 0 % (0 %) | 0 % | 0 % | Sí / ver detalle |
| Findwork | Global / remoto (tecnología) | API con key | 401 · 401 sin credenciales · 898 ms | 0 | 0 (0) | 0 % | 0 | 0 % (0 %) | 0 % | 0 % | Sí / ver detalle |
| Bundesagentur für Arbeit | Alemania | API libre | 200 · 961 ms | 20 | 20 (20) | 100 % | 2,978 | 40 % (20 %) | 50 % | 20 % | Sí / ver detalle |
| HN Who is hiring | Global (EE. UU. y Europa sobre todo; muchos remotos) | API libre | 200 · 632 ms | 20 | 20 (11) | 100 % | 1,212 | 0 % (0 %) | 0 % | 0 % | No |
| InfoJobs | España | API con key | 401 · 401 sin credenciales · 805 ms | 0 | 0 (0) | 0 % | 0 | 0 % (0 %) | 0 % | 0 % | Sí / ver detalle |
| Careerjet | Global (incluye Perú, es_PE) | API con key | 403 · 403 prohibido · 402 ms | 0 | 0 (0) | 0 % | 0 | 0 % (0 %) | 0 % | 0 % | Sí / ver detalle |

## Detalle por fuente

### Bumeran (`bumeran`)

- Acceso: Scraping · key: No hay API pública
- Límites: La página es una aplicación React sin avisos en el HTML; su API interna está detrás de Cloudflare (403 con desafío). Sin API pública ni feed para terceros
- Paginación: —
- Documentación: https://www.bumeran.com.pe/robots.txt
- Descripción: no disponible
- Peticiones: 2 en 1.2 s, códigos {"200":1,"403":1}
- Página de búsqueda: HTTP 200, 63,242 bytes, sin JSON-LD JobPosting
- API de la propia web: HTTP 403 (Cloudflare)
- La página es una aplicación React sin avisos en el HTML; su API interna está detrás de Cloudflare (403 con desafío). Sin API pública ni feed para terceros

### Trabajando.com (`trabajando`)

- Acceso: Scraping · key: No hay API pública
- Límites: Aplicación Nuxt: el listado se carga desde una API interna (internalbastionapiecs.trabajando.com:8080) no expuesta ni documentada; el HTML no trae avisos ni JSON-LD
- Paginación: —
- Documentación: https://www.trabajando.cl/robots.txt
- Descripción: no disponible
- Peticiones: 1 en 0.6 s, códigos {"200":1}
- Página de búsqueda: HTTP 200, 401,164 bytes, sin JSON-LD JobPosting
- Aplicación Nuxt: el listado se carga desde una API interna (internalbastionapiecs.trabajando.com:8080) no expuesta ni documentada; el HTML no trae avisos ni JSON-LD

### Torre (`torre`)

- Acceso: API con key · key: Sí: key personal en torre.ai/developer/api-keys (la guía pide no usar keys de terceros en integraciones institucionales). Guardar en Fuentes de scraping, nombre "Torre"
- Límites: 429 con Retry-After; máx. 20 avisos por página; sin búsqueda por palabra (resultados personalizados al perfil de la key)
- Paginación: cursor (next_cursor / has_more)
- Documentación: https://api.torre.ai/docs/workflows/find-jobs
- Descripción: requiere entrar al detalle (la prueba ya lo hace)
- Peticiones: 1 en 0.5 s, códigos {"401":1}
- Sin key guardada: llamada anónima a la API oficial para ver la respuesta

### Hireline (`hireline`)

- Acceso: Scraping · key: No
- Límites: Sin API; robots.txt permite /mx/empleos?page=N y las fichas; prohíbe ?k= y /api/v1/*. Pausa de 1,5 s
- Paginación: page=N (~30 páginas en /mx/empleos)
- Documentación: https://hireline.io/robots.txt
- Descripción: requiere entrar al detalle (la prueba ya lo hace)
- Peticiones: 22 en 48.6 s, códigos {"200":22}
- Campos llenos: Título 100 % · Empresa 100 % · Ubicación / país 100 % · Fecha 100 % · URL 100 % · Modalidad 0 % · Salario 90 % · Seniority 0 % · Descripción 100 %

> **Ejemplo 1:** Technology & Cyber Risk Manager · Banbajío · México  
> ¡Desarrolla tu talento en un entorno colaborativo, humano y lleno de oportunidades! Responsabilidades y funciones: - Diseñar e implementar metodología de evaluación de riesgo tecnológico y cibernético (framework cuantitativo/cualitativo). - Construir y mantener el marco de KRIs con umbrales y SLAs por zona de red y criticidad de activo. - Administrar el registro de riesgos tecnológicos, vinculado …

> **Ejemplo 2:** Especialista en Riesgo Operacional TI (Presencial León Guanajuato) · Banbajío · México  
> ¡Desarrolla tu talento en un entorno colaborativo, humano y lleno de oportunidades! Responsabilidades y funciones: - Diseñar e implementar metodología de evaluación de riesgo tecnológico y cibernético (framework cuantitativo/cualitativo). - Construir y mantener el marco de KRIs con umbrales y SLAs por zona de red y criticidad de activo. - Administrar el registro de riesgos tecnológicos, vinculado …

> **Ejemplo 3:** IBM Cloud Pak / CP4I Administrator · Capital Empresarial Horizonte · México  
> Capital Empresarial Horizonte Empresa Mexicana especialista en Recursos Humanos y Tecnologías de la Información solicita: IBM Cloud Pak / CP4I Administrator Para laborar en Guadalajara Esquema Hibrido (3 días presencial y 2 en home office) - Inglés conversacional requerido - Requisitos indispensables - Experiencia en administración de IBM Cloud Pak (CP4 / CP4I). - Experiencia práctica administrand…

### Empleos Perú (MTPE) (`empleosperu`)

- Acceso: Scraping · key: No hay API pública
- Límites: Dos aplicaciones Angular (portal-mtpe y mtpe-candidatos) sin avisos en el HTML; el endpoint de búsqueda se configura en tiempo de ejecución y no está documentado; el portal usa reCAPTCHA y parte de las ofertas son solo para usuarios registrados
- Paginación: —
- Documentación: https://www.empleosperu.gob.pe/portal-mtpe/
- Descripción: no disponible
- Peticiones: 1 en 0.1 s, códigos {"200":1}
- Página de búsqueda: HTTP 200, 8,779 bytes, sin JSON-LD JobPosting
- Dos aplicaciones Angular (portal-mtpe y mtpe-candidatos) sin avisos en el HTML; el endpoint de búsqueda se configura en tiempo de ejecución y no está documentado; el portal usa reCAPTCHA y parte de las ofertas son solo para usuarios registrados

### Talento Perú (SERVIR) (`servir`)

- Acceso: Scraping · key: No
- Límites: Sin API ni robots.txt; datos públicos del Estado. Paginación y ficha por postback JSF (ViewState): pausas de 1,5 s
- Paginación: Postback JSF (≈266 páginas de 10 convocatorias, todos los rubros)
- Documentación: https://app.servir.gob.pe/DifusionOfertasExterno/faces/consultas/ofertas_laborales.xhtml
- Descripción: requiere entrar al detalle (la prueba ya lo hace)
- Peticiones: 1 en 2.7 s, códigos {"200":1}
- Campos llenos: Título 100 % · Empresa 100 % · Ubicación / país 100 % · Fecha 100 % · URL 100 % · Modalidad 0 % · Salario 100 % · Seniority 0 % · Descripción 0 %
- Listado completo: 266 páginas de 10 convocatorias (todos los rubros; la página 1 son las más recientes)
- Sin descripción en el listado: perfil y funciones están en la ficha (postback JSF) y en el Word de bases

> **Ejemplo 1:** ENFERMERA/O · DIRECCION DE RED DE SALUD HUAYLAS SUR · Perú  
> _(sin descripción)_

> **Ejemplo 2:** OBSTETRA · DIRECCION DE RED DE SALUD HUAYLAS SUR · Perú  
> _(sin descripción)_

> **Ejemplo 3:** TRABAJADOR/A SOCIAL · DIRECCION DE RED DE SALUD HUAYLAS SUR · Perú  
> _(sin descripción)_

### Laborum (`laborum`)

- Acceso: Scraping · key: No hay API pública
- Límites: Misma plataforma que Bumeran (Jobint/Navent): HTML sin avisos y API interna detrás de Cloudflare
- Paginación: —
- Documentación: https://www.laborum.cl/robots.txt
- Descripción: no disponible
- Peticiones: 2 en 1.4 s, códigos {"200":1,"403":1}
- Página de búsqueda: HTTP 200, 63,603 bytes, sin JSON-LD JobPosting
- API de la propia web: HTTP 403 (Cloudflare)
- Misma plataforma que Bumeran (Jobint/Navent): HTML sin avisos y API interna detrás de Cloudflare

### Lever (`lever`)

- Acceso: API libre · key: No
- Límites: Sin límite publicado; uso razonable (una llamada por empresa)
- Paginación: skip / limit; sin límite devuelve todos los avisos de la empresa
- Documentación: https://github.com/lever/postings-api
- Descripción: completa en el listado
- Peticiones: 3 en 16.7 s, códigos {"200":3}
- Campos llenos: Título 100 % · Empresa 100 % · Ubicación / país 100 % · Fecha 100 % · URL 100 % · Modalidad 100 % · Salario 0 % · Seniority 0 % · Descripción 100 %
- Empresas sin avisos TI que coincidan (o slug inexistente): yuno

> **Ejemplo 1:** Senior Software Engineer · Kavak · AR  
> Sobre Kavak Como el primer unicornio mexicano, con presencia en varios países y un modelo de negocio AI-first, en Kavak estamos redefiniendo el mercado de autos usados y la experiencia de millones de usuarios en LatAm. Hemos sido una de las compañías mejor valoradas de la región y recientemente cerramos una ronda de inversión de USD $300M liderada por Andreessen Horowitz, una de las mayores invers…

> **Ejemplo 2:** Senior Software Engineer · Kavak · AR  
> Sobre Kavak Como el primer unicornio mexicano, con presencia en varios países y un modelo de negocio AI-first, en Kavak estamos redefiniendo el mercado de autos usados y la experiencia de millones de usuarios en LatAm. Hemos sido una de las compañías mejor valoradas de la región y recientemente cerramos una ronda de inversión de USD $300M liderada por Andreessen Horowitz, una de las mayores invers…

> **Ejemplo 3:** Senior/Staff Software Engineer · Kavak · MX  
> Sobre Kavak Como el primer unicornio mexicano, con presencia en varios países y un modelo de negocio AI‑first, en Kavak estamos redefiniendo el mercado de autos usados y la experiencia de millones de usuarios en LatAm. Hemos sido una de las compañías mejor valoradas de la región y recientemente cerramos una ronda de inversión de USD $300M liderada por Andreessen Horowitz, una de las mayores invers…

### Ashby (`ashby`)

- Acceso: API libre · key: No
- Límites: Sin límite publicado; una llamada por empresa
- Paginación: No pagina: devuelve todos los avisos publicados de la empresa
- Documentación: https://developers.ashbyhq.com/docs/public-job-posting-api
- Descripción: completa en el listado
- Peticiones: 3 en 2.5 s, códigos {"200":3}
- Campos llenos: Título 100 % · Empresa 100 % · Ubicación / país 100 % · Fecha 100 % · URL 100 % · Modalidad 100 % · Salario 100 % · Seniority 0 % · Descripción 100 %
- Empresas sin avisos TI que coincidan (o slug inexistente): belvo, deel

> **Ejemplo 1:** Software Engineer, Security, Cloud · Ramp · USA  
> About Ramp Ramp is building the smart infrastructure for finance teams, embedded in the transaction flow of every dollar a business spends. We automate how over $275B in annualized spend flows in and out of 85,000+ companies: authorizing payments, flagging risk, categorizing spend, and closing books. The problems are high-stakes, data-dense, and unforgiving. We hire people with high agency and hig…

> **Ejemplo 2:** Software Engineer, Android · Ramp · USA  
> About Ramp Ramp is building the smart infrastructure for finance teams, embedded in the transaction flow of every dollar a business spends. We automate how over $275B in annualized spend flows in and out of 85,000+ companies: authorizing payments, flagging risk, categorizing spend, and closing books. The problems are high-stakes, data-dense, and unforgiving. We hire people with high agency and hig…

> **Ejemplo 3:** Software Engineer, iOS · Ramp · USA  
> About Ramp Ramp is building the smart infrastructure for finance teams, embedded in the transaction flow of every dollar a business spends. We automate how over $275B in annualized spend flows in and out of 85,000+ companies: authorizing payments, flagging risk, categorizing spend, and closing books. The problems are high-stakes, data-dense, and unforgiving. We hire people with high agency and hig…

### SmartRecruiters (`smartrecruiters`)

- Acceso: API libre · key: No
- Límites: Sin límite publicado; 1 llamada de listado + 1 por aviso (detalle)
- Paginación: offset / limit (máx. 100 por página)
- Documentación: https://developers.smartrecruiters.com/docs/posting-api
- Descripción: requiere entrar al detalle (la prueba ya lo hace)
- Peticiones: 23 en 23.2 s, códigos {"200":23}
- Campos llenos: Título 100 % · Empresa 100 % · Ubicación / país 100 % · Fecha 100 % · URL 100 % · Modalidad 100 % · Salario 0 % · Seniority 100 % · Descripción 100 %
- Empresas sin avisos TI que coincidan (o slug inexistente): Globant, Encora

> **Ejemplo 1:** Senior Java Developer · Endava · RO  
> Company Description Technology is our how. And people are our why. For over two decades, we have been harnessing technology to drive meaningful change. By combining world-class engineering, industry expertise and a people-centric mindset, we consult and partner with leading brands from various industries to create dynamic platforms and intelligent digital experiences that drive innovation and tran…

> **Ejemplo 2:** IAM DevOps Engineer - Ping Identity Engineer / PingFederate · Endava · US  
> Company Description Technology is our how. And people are our why. For over two decades, we have been harnessing technology to drive meaningful change. By combining world-class engineering, industry expertise and a people-centric mindset, we consult and partner with leading brands from various industries to create dynamic platforms and intelligent digital experiences that drive innovation and tran…

> **Ejemplo 3:** Senior AI Engineer · Endava · RO  
> Company Description Technology is our how. And people are our why. For over two decades, we have been harnessing technology to drive meaningful change. By combining world-class engineering, industry expertise and a people-centric mindset, we consult and partner with leading brands from various industries to create dynamic platforms and intelligent digital experiences that drive innovation and tran…

### Workable (`workable`)

- Acceso: API libre · key: No (widget público por cuenta)
- Límites: Sin límite publicado; 1 llamada por cuenta + 1 por aviso (detalle v2 con requisitos y beneficios)
- Paginación: No pagina: todos los avisos de la cuenta
- Documentación: https://help.workable.com/hc/en-us/articles/115012771647 (widget de empleos)
- Descripción: requiere entrar al detalle (la prueba ya lo hace)
- Peticiones: 24 en 21.4 s, códigos {"200":24}
- Campos llenos: Título 100 % · Empresa 100 % · Ubicación / país 100 % · Fecha 100 % · URL 100 % · Modalidad 100 % · Salario 0 % · Seniority 75 % · Descripción 100 %
- Empresas sin avisos TI que coincidan (o slug inexistente): bairesdev, truelogic, howdy

> **Ejemplo 1:** AI Engineer - Generative AI and Agents · Azumo · AR  
> Azumo builds and operates production AI systems for companies ranging from seed-stage startups to Meta. We are hiring an AI Engineer to own what those systems do once they are live: retrieval pipelines, tool-using agents, evaluation harnesses, and the guardrails that keep them dependable in front of real users. The role is fully remote across Latin America, aligned to your client's working day. Yo…

> **Ejemplo 2:** AI Engineer - Generative AI and Agents · Azumo · DO  
> Azumo builds and operates production AI systems for companies ranging from seed-stage startups to Meta. We are hiring an AI Engineer to own what those systems do once they are live: retrieval pipelines, tool-using agents, evaluation harnesses, and the guardrails that keep them dependable in front of real users. The role is fully remote across Latin America, aligned to your client's working day. Yo…

> **Ejemplo 3:** AI Engineer - Generative AI and Agents · Azumo · MX  
> Azumo builds and operates production AI systems for companies ranging from seed-stage startups to Meta. We are hiring an AI Engineer to own what those systems do once they are live: retrieval pipelines, tool-using agents, evaluation harnesses, and the guardrails that keep them dependable in front of real users. The role is fully remote across Latin America, aligned to your client's working day. Yo…

### Personio (`personio`)

- Acceso: API libre (feed XML) · key: No (feed público por cuenta)
- Límites: Sin límite publicado; 1 llamada por cuenta. Pocas cuentas tienen el feed abierto (de 12 slugs probados, 2 responden)
- Paginación: No pagina: todos los avisos de la cuenta
- Documentación: https://developer.personio.de/docs/retrieving-open-job-positions
- Descripción: completa en el listado
- Peticiones: 2 en 1.4 s, códigos {"200":2}
- Empresas sin avisos TI que coincidan (o slug inexistente): personio, pleo

### Himalayas (`himalayas`)

- Acceso: API libre · key: No
- Límites: Máx. 20 avisos por llamada; uso razonable; atribución con enlace al aviso
- Paginación: cursor (nextCursor) — offset obsoleto
- Documentación: https://himalayas.app/api
- Descripción: completa en el listado
- Peticiones: 5 en 3.1 s, códigos {"200":5}
- Campos llenos: Título 100 % · Empresa 100 % · Ubicación / país 100 % · Fecha 100 % · URL 100 % · Modalidad 100 % · Salario 35 % · Seniority 100 % · Descripción 100 %

> **Ejemplo 1:** Legal Engineer- Workflows Specialist · RELX · United States  
> About LexisNexis We are a data and analytics company with 11,900 colleagues serving customers in more than 150 countries. Part of RELX, LexisNexis Legal & Professional brings together authoritative content, data, analytics, and technology across legal, business intelligence, and data solutions. We’re building AI-powered tools and workflows on that same foundation, combining trusted information and…

> **Ejemplo 2:** Senior Bid Manager - Ultrapure Water & Microelectronics · Veolia · Anguilla  
> The position can be remote. This individual can work anywhere in North America. Note: This is a mechanical/chemical process engineering role within industrial water treatment. Candidates must have direct experience in high-purity water, UPW systems, or semiconductor water infrastructure. You will be responsible for guiding and driving a bid team to create a winning and executable solution, in part…

> **Ejemplo 3:** Director / Sr. Principal Architect Silicon Photonics · VIAVI Solutions · Canada  
> Summary: VIAVI (NASDAQ: VIAV) is a global provider of network test, monitoring and assurance solutions for telecommunications, cloud, enterprises, first responders, military, aerospace, and railway. VIAVI is also a leader in light management technologies for 3D sensing, anti-counterfeiting, consumer electronics, industrial, automotive, government and aerospace applications. We are the people behin…

### We Work Remotely (`weworkremotely`)

- Acceso: RSS · key: No
- Límites: Feed estático; actualizar 1–2 veces al día; enlazar al aviso original
- Paginación: No: cada feed trae los avisos vigentes de la categoría
- Documentación: https://weworkremotely.com/remote-job-rss-feed
- Descripción: completa en el listado
- Peticiones: 1 en 0.6 s, códigos {"200":1}
- Campos llenos: Título 100 % · Empresa 100 % · Ubicación / país 100 % · Fecha 100 % · URL 100 % · Modalidad 100 % · Salario 0 % · Seniority 0 % · Descripción 100 %

> **Ejemplo 1:** AI Creative Engineer (Social Media) · Elvoro · Anywhere in the World  
> Headquarters: Elvoro URL: https://elvoro.com/ Python AI Creative Engineer (Social Media) – Elvoro Ltd Engagement: Project-based contract with planned expansion to Full-time Location: Remote, Worldwide Compensation: To be agreed About & Mission Elvoro is a founder-led AI social media marketing and advertising company. We are on an important mission to deliver the world’s best AI-native marketing so…

> **Ejemplo 2:** Code Reviewer - C++/C# (LATAM) · Careerflow.ai · Latin America Only  
> Headquarters: United States URL: https://www.careerflow.ai About the Role: We are looking for experienced software engineers (tech lead level) who are familiar with high-quality public GitHub repositories and can contribute to this project. This role involves hands-on software engineering work, including development environment automation, issue triaging, and evaluating test coverage and quality W…

> **Ejemplo 3:** Code Reviewer - Golang · Careerflow.ai · Latin America Only  
> Headquarters: United States URL: https://www.careerflow.ai About the Role: We are looking for experienced software engineers (tech lead level) who are familiar with high-quality public GitHub repositories and can contribute to this project. This role involves hands-on software engineering work, including development environment automation, issue triaging, and evaluating test coverage and quality W…

### Working Nomads (`workingnomads`)

- Acceso: API libre · key: No
- Límites: Feed único (~1 MB); una llamada por corrida basta
- Paginación: No: devuelve los avisos vigentes
- Documentación: https://www.workingnomads.com/api/exposed_jobs/ (sin documentación formal)
- Descripción: completa en el listado
- Peticiones: 1 en 0.7 s, códigos {"200":1}
- Campos llenos: Título 100 % · Empresa 100 % · Ubicación / país 100 % · Fecha 100 % · URL 100 % · Modalidad 100 % · Salario 0 % · Seniority 0 % · Descripción 100 %

> **Ejemplo 1:** Senior Blockchain Developer · Lemon.io · Europe, LATAM, APAC, the U.S., Canada  
> Lemon.io helps companies in the US and Europe hire experienced engineers, from funded startups to teams like Klarna, Retool, and Pinterest. We’ve been doing this since 2015, and more than 1,500 companies have hired engineers through us. New roles for Senior Blockchain Engineers come in all the time, and several are open right now. Two ways to work with clients - Contract: most roles are contract-b…

> **Ejemplo 2:** Senior Back-end Developer · Lemon.io · EU, India, Singapore, US, Canada, Mexico, Australia, Norway, Switzerland, Iceland, Monaco, UK  
> Lemon.io helps companies in the US and Europe hire experienced engineers, from funded startups to teams like Klarna, Retool, and Pinterest. We’ve been doing this since 2015, and more than 1,500 companies have hired engineers through us. Currently, we have a few open positions with an AI infrastructure company building platforms for large-scale model training and inference. Check the project descri…

> **Ejemplo 3:** Senior Analytics Engineer / BI Developer (dbt, SQL & Power BI) · Talmatic · Europe, Latin America, Canada  
> About the Role We are looking for an experienced, hands-on Senior Analytics Engineer / BI Developer with strong dbt, SQL, and BI development skills to join a project focused on migrating enterprise clients from legacy reporting systems to a modern cloud-based Business Intelligence (BI) platform. The role combines analytics engineering and BI development, with a strong focus on transforming raw dat…

### The Muse (`themuse`)

- Acceso: API libre · key: Opcional (sube el límite de 500 a 3 600 peticiones/hora)
- Límites: 500 peticiones/hora sin key
- Paginación: page (20 avisos por página)
- Documentación: https://www.themuse.com/developers/api/v2
- Descripción: completa en el listado
- Peticiones: 1 en 0.2 s, códigos {"403":1}

### Findwork (`findwork`)

- Acceso: API con key · key: Sí: token gratuito (cuenta en findwork.dev → API). Guardar en Fuentes de scraping, nombre "Findwork", campo API key
- Límites: Según el plan del token (uso no comercial gratuito)
- Paginación: page (next / previous)
- Documentación: https://findwork.dev/developers/
- Descripción: completa en el listado
- Peticiones: 1 en 0.9 s, códigos {"401":1}
- Sin token guardado: llamada anónima para ver la respuesta

### Bundesagentur für Arbeit (`arbeitsagentur`)

- Acceso: API libre · key: Clave pública fija documentada (X-API-Key: jobboerse-jobsuche)
- Límites: Sin límite ni términos publicados; 1 listado + 1 ficha por aviso
- Paginación: page / size (máx. 100)
- Documentación: https://github.com/bundesAPI/jobsuche-api (no oficial)
- Descripción: requiere entrar al detalle (la prueba ya lo hace)
- Peticiones: 21 en 20.6 s, códigos {"200":21}
- Campos llenos: Título 100 % · Empresa 100 % · Ubicación / país 100 % · Fecha 100 % · URL 100 % · Modalidad 40 % · Salario 0 % · Seniority 0 % · Descripción 100 %
- Interfaz documentada por la comunidad (bundesAPI); la BA no publica una API oficial. Algunos avisos solo enlazan a otra bolsa (externeUrl) y no traen texto

> **Ejemplo 1:** Developer (m/w/d) · Strategic IT · Deutschland  
> Was uns als Arbeitgeber so besonders macht - Tauche ein in eine inspirierende Atmosphäre, in der unser Team täglich seine Leidenschaft für IT lebt. - Von Anfang an übernimmst du verantwortungsvolle und vielfältige Aufgaben, die deine Kreativität und Fachkenntnisse fordern. - Erlebe einen Arbeitsplatz, der mit modernster Technologie ausgestattet ist und Raum für Innovation bietet. - Gestalte deinen…

> **Ejemplo 2:** Developer (m/w/d) · Guldberg GmbH · Deutschland  
> Für den Standort Frankfurt am Main suchen wir: # Developer (m/w/d) ## Aufgaben: - Umsetzung fachlicher und technischer Anforderungen in leistungsfähige, wartbare und skalierbare Backend-Komponenten auf Basis der definierten Zielarchitektur - Entwicklung und Weiterentwicklung von Backend-Services unter Verwendung von Java 21, Spring Boot undreaktiven Architekturen (WebFlux) - Implementierung von RE…

> **Ejemplo 3:** Backend Developer (m/w/d) · Loxone Electronics GmbH · Deutschland  
> Du hast ein Händchen für sauberen Code, denkst gerne in Datenbankstrukturen und liebst es, komplexe Logik elegant umzusetzen? Dann bist du bei uns genau richtig! Als Backend Developer bei Loxone entwickelst du leistungsfähige, stabile und skalierbare Backend-Systeme, die die Basis für unsere innovativen Webapplikationen bilden. Dabei arbeitest du eng mit Frontend-, Infrastruktur- und Produktteams …

### HN Who is hiring (`hackernews`)

- Acceso: API libre · key: No
- Límites: Algolia HN: ~10 000 peticiones/hora por IP; 1 hilo al mes (~400–600 avisos)
- Paginación: Un hilo por mes; /items/{id} trae todos los comentarios
- Documentación: https://hn.algolia.com/api
- Descripción: completa en el listado
- Peticiones: 2 en 2 s, códigos {"200":2}
- Campos llenos: Título 100 % · Empresa 100 % · Ubicación / país 100 % · Fecha 100 % · URL 100 % · Modalidad 95 % · Salario 35 % · Seniority 0 % · Descripción 100 %
- Hilo: Ask HN: Who is hiring? (December 2026) (id 50716606)

> **Ejemplo 1:** Founding engineer, as an owner · Tasig · Founding engineer, as an owner  
> Tasig / Founding engineer, as an owner / REMOTE (US; East Coast time preferred) / Starting when our first funding closes, likely 2027 AI agent launching in small-business financing. One founder (me), a working proof of concept, pre-revenue and pre-funding. I'm looking for two engineers to build it with me as owners: cash pay below market, the gap driving your ownership, under a formula-based owner…

> **Ejemplo 2:** Agentic QA Engineer · We The Flywheel · Agentic QA Engineer  
> We The Flywheel / Agentic QA Engineer / REMOTE (worldwide) / Contract, hourly, 10-20 h/week We run a portfolio of 500+ sites and products, built and maintained with a team of AI agents. We need someone to check that what the agents ship actually works and feels right. You'll write the prompts that drive agent-run tests, run end-to-end checks of real user journeys (sign-up, sign-in, forms, checkout…

> **Ejemplo 3:** Canada · Qualcomm · Remote(Canada)  
> Qualcomm / Canada / Full Time / Engineer / Remote(Canada)/ QEMU My team is looking to hire an ~entry-level software developer to help us design and extend QEMU support [1] for the Hexagon DSP [2]. We're looking for candidates who have experience coding in C, C++ or Rust* and who aren't afraid of rolling up their sleeves and poring over disassembled code. This particular architecture is a bit more …

### InfoJobs (`infojobs`)

- Acceso: API con key · key: Sí: registrar una aplicación en developer.infojobs.net (client id + secret). Guardar "clientId:clientSecret" en Fuentes de scraping, nombre "InfoJobs"
- Límites: Según condiciones de la aplicación registrada
- Paginación: page / maxResults (máx. 50)
- Documentación: https://developer.infojobs.net/documentation/operation/offer-list-9.xhtml
- Descripción: requiere entrar al detalle (la prueba ya lo hace)
- Peticiones: 1 en 0.8 s, códigos {"401":1}
- Sin credenciales guardadas: llamada anónima para ver la respuesta

### Careerjet (`careerjet`)

- Acceso: API con key · key: Sí: alta como afiliado en careerjet.com/partners (affid) y dominio de origen declarado. Guardar el affid en Fuentes de scraping, nombre "Careerjet"
- Límites: Según acuerdo de afiliado; exige user_ip, user_agent y Referer del sitio que muestra los avisos
- Paginación: page / pagesize (máx. 99)
- Documentación: https://www.careerjet.com/partners/api/
- Descripción: solo extracto
- Peticiones: 1 en 0.4 s, códigos {"403":1}
- Sin affid de afiliado: llamada anónima para ver la respuesta
- Respuesta: {"error":"Undeclared referrer. Please add a Referer header so we know who is calling this API and from which page.","type":"ERROR"}
