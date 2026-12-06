# Auditoría responsive (fase 1)

Fecha: 2026-12-06 · rama `observer` · base local `observatorio_2` · Chrome con Playwright 1.57.

**Cómo se midió.** `scripts/responsive/audit.mjs` recorre las 38 páginas Inertia sin parámetros de `scripts/responsive/pages.mjs` en 390, 768, 1280 y 1920 px (390 y 768 con emulación táctil), con una sesión de administrador creada solo en local (`scripts/responsive/session-cookie.php`). Por página y ancho mide el scroll horizontal (contra el ancho configurado: con emulación de celular el navegador ensancha la página y la aleja, como un teléfono real), los elementos que se salen, las tablas y gráficos que no caben, los objetivos táctiles menores de 44 × 44 px y los errores de consola, y toma una captura de página completa (fuera del repositorio; el script las deja por defecto en `storage/app/responsive/audit`). Lo que no se ve sin interactuar (modales, tooltips, chat con teclado) sale de revisar el código y las capturas.

**Total: 79 problemas** (20 de prioridad alta, 53 media, 6 baja). Más de 40, así que la fase 2 espera confirmación.

**Resumen.**

- La causa principal es una sola: en **768 px** el menú lateral fijo se muestra junto al contenido y el `<main>` no se encoge; 26 de 38 páginas tienen scroll horizontal en ese ancho. Se resuelve en el layout (fase 2, punto 4), no página por página.
- En **390 px** el menú ya es un panel; fallan las tablas sin contenedor con scroll (Fuentes, Roles, Demanda Ciudad), las paginaciones largas (Demanda Ciudad, Entrenamiento IA), barras de botones que no envuelven (Sílabos, Exclusiones, Competencias) y los gráficos de Modalidad Laboral.
- En **1280 px** hay 4 páginas de administración con tablas anchas que empujan la página (Sílabos, Cursos, Empleos, Entrenamiento IA).
- En **1920 px** no hay desbordes; en 2560 px falta un ancho máximo.
- Login, perfil, contraseña y apariencia están bien salvo tamaños táctiles.
- Objetivos táctiles: casi todas las páginas tienen botones de 28–38 px de alto (selectores de semestre, paginación, íconos de acciones).

| # | Página | Problema | Tamaño donde falla | Prioridad |
|---|---|---|---|---|
| 1 | (layout) menú lateral | En 768 px el menú lateral fijo (256 px) se muestra junto al contenido: deja ~510 px útiles y provoca el scroll horizontal de 26 páginas. Debe ser panel con hamburguesa hasta tablet vertical | 768 | alta |
| 2 | `/admin/ai-trainings` | Scroll horizontal de página (+303 px); se sale: button.px-3.py-1.rounded.text-sm  «19» | 390 | alta |
| 3 | `/admin/ai-trainings` | Scroll horizontal de página (+108 px); el contenido no se encoge junto al menú lateral (tabla ancha empuja el <main>) | 1280 | alta |
| 4 | `/ai-classification` | Consola: pageerror: archivo is not defined (no es de diseño, pero rompe la consola) | todos | alta |
| 5 | `/competencies` | Scroll horizontal de página (+12 px); se sale: button.px-4.py-2.bg-[#1CBCE8].hover:bg-[#17A8D0]  «Nueva Competencia» | 390 | alta |
| 6 | `/courses` | Scroll horizontal de página (+72 px); el contenido no se encoge junto al menú lateral (tabla ancha empuja el <main>) | 1280 | alta |
| 7 | `/dashboard/indicadores/modalidad-laboral` | Scroll horizontal de página (+35 px); se sale: div.rounded-2xl.border.bg-white.p-6  «Distribución de vacantes por modalidad» | 390 | alta |
| 8 | `/dashboard/indicators/job-demand-geo` | Scroll horizontal de página (+212 px); se sale: div.flex.gap-1  « | 390 | alta |
| 9 | `/dashboard/indicators/job-demand-geo` | Paginación con 13 botones en una fila (se sale de la pantalla); tabla de ciudades sin scroll propio | 390 | alta |
| 10 | `/dashboard/ranking-certificaciones` | Scroll horizontal de página (+15 px); se sale: div.flex-1.space-y-6  «Observatorio Tecnológico ISIL Ranking de | 390 | alta |
| 11 | `/dashboard/ranking/languages, /technologies, /ranking-certificaciones` | Tarjetas del ranking: en celular se superponen "LABORAL 2,976 VACANTES" y "TENDENCIAS 97 REPORTES" (etiquetas montadas una sobre otra) | 390 | alta |
| 12 | `/dashboard/ranking/technologies` | Scroll horizontal de página (+15 px); se sale: div.flex-1.space-y-6  «Observatorio Tecnológico ISIL Ranking de | 390 | alta |
| 13 | `/job-offers` | Scroll horizontal de página (+189 px); el contenido no se encoge junto al menú lateral (tabla ancha empuja el <main>) | 1280 | alta |
| 14 | `/job-offers/title-exclusions` | Scroll horizontal de página (+30 px); se sale: div.ml-auto.flex.gap-2  «Agregar patrón Sugerir con IA Excluir de | 390 | alta |
| 15 | `/roles` | Scroll horizontal de página (+59 px); se sale: table.min-w-full.divide-y.divide-gray-200.bg-white  «ID Nombre Permisos Acciones 1 Asistente  | 390 | alta |
| 16 | `/roles` | Tabla de 4 columnas (ID / Nombre / Permisos) sin scroll propio: 417 px en 390 | 390 | alta |
| 17 | `/silabos` | Scroll horizontal de página (+119 px); se sale: div.flex.items-center.gap-3  «Subir Sílabos» | 390 | alta |
| 18 | `/silabos` | Scroll horizontal de página (+101 px); el contenido no se encoge junto al menú lateral (tabla ancha empuja el <main>) | 1280 | alta |
| 19 | `/sources` | Scroll horizontal de página (+498 px); se sale: table.min-w-full.text-sm  «Acciones Nombre URL Última ejecución Reg | 390 | alta |
| 20 | `/sources` | Tabla de 5 columnas (Acciones / Nombre / URL) sin scroll propio: 855 px en 390 | 390 | alta |
| 21 | (componentes) gráficos | Gráficos recharts (35 archivos): leyenda a la derecha y etiquetas del eje sin rotar/abreviar en celular | 390 | media |
| 22 | (componentes) modales | 53 modales propios (fixed inset-0) más 36 con Dialog: revisar uno por uno que en celular ocupen la pantalla, con cerrar visible y scroll interno (fase 2, revisión manual al abrirlos) | 390 | media |
| 23 | (componentes) tooltips | Tooltips solo con :hover (group-hover) en CareerFilter, PeAlignmentHeader, JobDemandGeoHeader, RankingHeader de certificaciones, SeniorityBarChart y app-header | 390, 768 | media |
| 24 | (componentes) tooltips ⓘ | HelpIcon / HelpTooltip y los JobMarketStatusModal usan Radix Tooltip, que no abre con toque | 390, 768 | media |
| 25 | (layout) menú lateral | Tablet horizontal (1024–1279): no existe el modo colapsado a íconos con tooltip; el menú ocupa 256 px | 1024 | media |
| 26 | (layout) menú lateral | Botón hamburguesa de 28 × 28 px | 390, 768 | media |
| 27 | (layout) pantalla grande | El contenido no tiene ancho máximo: en 2560 px tablas, tarjetas y filtros se estiran a todo el ancho | 2560 | media |
| 28 | `/admin/ai-trainings` | Tabla de 7 columnas con scroll interno pero sin primera columna fija ni vista de tarjetas (1066 px) | 390 | media |
| 29 | `/admin/ai-trainings` | 16 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Nuevo Entrenamiento 326×40; Buscar 83×40; Editar 16×16; Duplicar 16×16; Eliminar 16×16; 9 33×28; 10 39×28; 11 35×28; 12 37×28; 1) | 390 | media |
| 30 | `/careers` | Tabla de 9 columnas con scroll interno pero sin primera columna fija ni vista de tarjetas (946 px) | 390 | media |
| 31 | `/careers` | 4 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Sincronizar 94×20; Eliminar 74×20) | 390 | media |
| 32 | `/competencies` | 7 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Editar 58×20; Eliminar 73×20; 1 29×28; 2 32×28; 3 32×28; 8 32×28) | 390 | media |
| 33 | `/course-linking` | 1 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28) | 390 | media |
| 34 | `/courses` | Tabla de 9 columnas con scroll interno pero sin primera columna fija ni vista de tarjetas (1030 px) | 390 | media |
| 35 | `/courses` | 11 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Mantenimiento Cursos I 230×40; Todos los cursos Con c 152×38; Editar 59×20; Eliminar 74×20; Sin código 76×21; 1 29×28; 2 32×28; ) | 390 | media |
| 36 | `/dashboard` | 6 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Nuevo 100×38; Acciones 40×40; Enviar 40×40) | 390 | media |
| 37 | `/dashboard (VERA)` | Chat: verificar que el campo de texto siga visible con el teclado abierto (altura con 100vh en vez de dvh) | 390 | media |
| 38 | `/dashboard/indicadores/modalidad-laboral` | 8 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Dashboard 71×20; Indicadores 75×20; 2025 2026 120×36; Ene – Jun 110×36; Jul – Dic 102×36; Datos Generales 158×38) | 390 | media |
| 39 | `/dashboard/indicators/companies` | 24 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Dashboard 71×20; 2025 2026 100×36; Ene – Jun 102×36; Jul – Dic 94×36; Datos Generales ver de 223×38; Todas África Asia Euro 300×) | 390 | media |
| 40 | `/dashboard/indicators/course-alignment` | 2 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Dashboard 71×20) | 390 | media |
| 41 | `/dashboard/indicators/job-demand-geo` | 23 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Dashboard 71×20; 2024 2025 2026 120×36; Ene – Jun 110×36; Jul – Dic 102×36; Datos Generales 158×38; Actualizar alineación  316×3) | 390 | media |
| 42 | `/dashboard/indicators/macro-trends` | 12 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Dashboard 71×20; 2025 2026 88×38; Ene – Jun 102×36; Jul – Dic 94×36; Buscar tendencia, fuen 276×20; Ver análisis 74×20; ← 38×30;) | 390 | media |
| 43 | `/dashboard/indicators/pe-alignment` | 3 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Dashboard 71×20; Todas las carreras Arq 292×38) | 390 | media |
| 44 | `/dashboard/indicators/roles` | 7 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Dashboard 71×20; 2024 2025 2026 80×38; Ene – Jun 94×36; Jul – Dic 86×36; Sin rol asignado (2,42 257×38; Ver catálogo completo  2) | 390 | media |
| 45 | `/dashboard/indicators/seniority` | 7 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Dashboard 71×20; 2025 2026 100×36; Ene – Jun 102×36; Jul – Dic 94×36; Datos Generales 158×38; Recalcular seniority 316×38) | 390 | media |
| 46 | `/dashboard/ranking-carreras` | 15 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Dashboard 71×20; 2025 2026 120×36; Ene – Jun 110×36; Jul – Dic 126×36; Actualizar datos labor 225×36; Arquitectura de Datos 158×) | 390 | media |
| 47 | `/dashboard/ranking-certificaciones` | 17 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Dashboard 71×20; 2025 2026 100×36; Ene – Jun 102×36; Jul – Dic 94×36; Datos Generales 158×38; Recalcular ranking 172×38; Carrera) | 390 | media |
| 48 | `/dashboard/ranking/languages` | 12 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Dashboard 71×20; 2025 2026 100×36; Ene – Jun 102×36; Jul – Dic 94×36; Datos Generales ver de 223×38; Recalcular ranking 172×38; ) | 390 | media |
| 49 | `/dashboard/ranking/technologies` | 17 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Dashboard 71×20; 2025 2026 100×36; Ene – Jun 102×36; Jul – Dic 94×36; Datos Generales ver de 223×38; Recalcular ranking 172×38; ) | 390 | media |
| 50 | `/entity-trends` | Tabla de 7 columnas con scroll interno pero sin primera columna fija ni vista de tarjetas (745 px) | 390 | media |
| 51 | `/entity-trends` | 8 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Clasificación con IA 193×42; Editar 58×20; Eliminar 73×20; 1 29×28; 2 32×28; 6367 56×28; 6368 58×28) | 390 | media |
| 52 | `/forgot-password` | 3 elementos táctiles menores de 44 × 44 px (ej.: correo@ejemplo.com 310×36; Enviar enlace de recup 310×36; Iniciar sesión 85×18) | 390 | media |
| 53 | `/job-offers` | Tabla de 11 columnas con scroll interno pero sin primera columna fija ni vista de tarjetas (1147 px) | 390 | media |
| 54 | `/job-offers` | 23 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Seleccionar empresa 276×38; Seleccionar país 276×38; Seleccionar ciudad 276×38; Seleccionar fuente 276×38; Seleccionar modalidad) | 390 | media |
| 55 | `/job-offers/title-exclusions` | Tabla de 8 columnas con scroll interno pero sin primera columna fija ni vista de tarjetas (941 px) | 390 | media |
| 56 | `/job-offers/title-exclusions` | 8 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Ofertas de Empleo 120×20; ver ofertas excluidas 112×15; Buscar patrón o nota… 256×38; Todos los tipos Exclui 133×22; Todas las c) | 390 | media |
| 57 | `/languages` | 7 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Editar 58×20; Eliminar 73×20; 1 29×28; 2 32×28; 3 32×28) | 390 | media |
| 58 | `/market-entities` | 6 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Editar 58×20; Eliminar 73×20; 1 29×28; 2 32×28; 40 42×28) | 390 | media |
| 59 | `/methodologies` | 6 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Editar 58×20; Eliminar 73×20; 1 29×28; 2 32×28; 3 32×28) | 390 | media |
| 60 | `/roles` | 5 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Nuevo Rol 106×40; Editar 64×24; Eliminar 81×24; 1 29×28) | 390 | media |
| 61 | `/scrapings` | 7 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Nuevo Scraping 172×40; Editar 58×20; Eliminar 73×20; Campos 74×20; Backups 75×20; 1 29×28) | 390 | media |
| 62 | `/settings/appearance` | 7 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Perfil 358×32; Contraseña 358×32; Apariencia 358×32; Light 79×32; Dark 77×32; System 94×32) | 390 | media |
| 63 | `/settings/password` | 8 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Perfil 358×32; Contraseña 358×32; Apariencia 358×32; Contraseña actual 358×36; Nueva contraseña 358×36; Confirmar contraseña 358) | 390 | media |
| 64 | `/settings/profile` | 8 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Perfil 358×32; Contraseña 358×32; Apariencia 358×32; Nombre completo 358×36; correo@ejemplo.com 358×36; Guardar 85×36; Eliminar ) | 390 | media |
| 65 | `/silabos` | Tabla de 9 columnas con scroll interno pero sin primera columna fija ni vista de tarjetas (1059 px) | 390 | media |
| 66 | `/silabos` | 8 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Buscar curso... 208×38; Eliminar 74×20; Ver PDF 53×18; 1 29×28; 2 32×28; 54 40×28) | 390 | media |
| 67 | `/sources` | 5 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Buscar fuente... 208×38; 1 29×28; 2 32×28; 3 32×28) | 390 | media |
| 68 | `/tech-positions` | 9 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; ✏️ Editar 60×20; Eliminar 73×20; 1 29×28; 2 32×28; 3 32×28; 4 32×28; 5 32×28; 6 32×28) | 390 | media |
| 69 | `/technologies` | 7 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Editar 58×20; Eliminar 73×20; 1 29×28; 2 32×28; 3 32×28; 47 39×28) | 390 | media |
| 70 | `/topics-ia` | Tabla de 7 columnas con scroll interno pero sin primera columna fija ni vista de tarjetas (697 px) | 390 | media |
| 71 | `/topics-ia` | 10 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Nuevo Topic IA 142×40; Ejecutar 73×20; Editar 58×20; Eliminar 73×20; 1 29×28; 2 32×28; 3 32×28; 4 32×28; 5 32×28) | 390 | media |
| 72 | `/users` | Tabla de 7 columnas con scroll interno pero sin primera columna fija ni vista de tarjetas (720 px) | 390 | media |
| 73 | `/users` | 8 elementos táctiles menores de 44 × 44 px (ej.: Toggle Sidebar 28×28; Nuevo Usuario 138×40; Editar 58×20; Eliminar 73×20; Roles 55×20; 1 29×28; 2 32×28; 3 32×28) | 390 | media |
| 74 | (layout) encabezado | Breadcrumb sin truncado: títulos largos ("Demanda laboral (Geo + Carrera)") pueden partir en dos líneas o empujar el encabezado | 360–390 | baja |
| 75 | (layout) menú lateral | Al elegir una opción en el panel móvil, el panel debe cerrarse explícitamente (hoy depende de que la página se vuelva a montar) | 390 | baja |
| 76 | `/dashboard/indicators/macro-trends` | Consola: Encountered two children with the same key, `%s`. Keys should be unique so that components | todos | baja |
| 77 | `/settings/appearance` | Consola: Each child in a list should have a unique "key" prop.%s%s See https://react.dev/link/warni | todos | baja |
| 78 | `/silabos` | Consola: WebSocket a localhost:8080 rechazado (Reverb no corre en local; no es de diseño) | todos | baja |
| 79 | Metodologías | No hay página de ranking de metodologías (solo el catálogo /methodologies); se trata como catálogo | — | baja |

## Páginas y componentes compartidos

- **Layout:** `layouts/app-layout.tsx` → `layouts/app/app-sidebar-layout.tsx` (`AppShell`, `AppSidebar`, `AppContent`/`SidebarInset`, `AppSidebarHeader` con `Breadcrumbs`). Autenticación: `layouts/auth-layout.tsx` (`auth-simple-layout`). Ajustes: `layouts/settings/layout.tsx`.
- **Menú:** `components/app-sidebar.tsx` sobre `components/ui/sidebar.tsx` (shadcn; panel móvil con `Sheet` por debajo de 768 px, `hooks/use-mobile.tsx`).
- **Compartidos:** `components/ui/*` (dialog, sheet, select, tooltip, HelpIcon, HelpTooltip), `components/ChatWidget.tsx`, `components/ranking/*`, y por página Header / Filters / KPIs / Table / Charts / Modals.
- **Páginas auditadas** (ruta → grupo):

  - `/dashboard` (dashboard)
  - `/dashboard/ranking/languages` (rankings)
  - `/dashboard/ranking/technologies` (rankings)
  - `/dashboard/ranking-certificaciones` (rankings)
  - `/dashboard/ranking-carreras` (rankings)
  - `/dashboard/indicators/macro-trends` (tendencias)
  - `/entity-trends` (tendencias)
  - `/dashboard/indicators/seniority` (indicadores)
  - `/dashboard/indicators/companies` (indicadores)
  - `/dashboard/indicators/job-demand-geo` (indicadores)
  - `/dashboard/indicadores/modalidad-laboral` (indicadores)
  - `/dashboard/indicators/pe-alignment` (indicadores)
  - `/dashboard/indicators/course-alignment` (indicadores)
  - `/dashboard/indicators/roles` (roles)
  - `/sources` (admin)
  - `/silabos` (admin)
  - `/careers` (admin)
  - `/courses` (admin)
  - `/course-linking` (admin)
  - `/languages` (admin)
  - `/technologies` (admin)
  - `/methodologies` (admin)
  - `/competencies` (admin)
  - `/tech-positions` (admin)
  - `/market-entities` (admin)
  - `/job-offers` (admin)
  - `/job-offers/title-exclusions` (admin)
  - `/ai-classification` (admin)
  - `/topics-ia` (admin)
  - `/admin/ai-trainings` (admin)
  - `/scrapings` (admin)
  - `/users` (admin)
  - `/roles` (admin)
  - `/settings/profile` (cuenta)
  - `/settings/password` (cuenta)
  - `/settings/appearance` (cuenta)
  - `/login` (cuenta)
  - `/forgot-password` (cuenta)

## Errores de consola encontrados

- `/ai-classification`: `archivo is not defined` (error de JavaScript al cargar la página).
- `/dashboard/indicators/macro-trends`: claves repetidas en una lista de React.
- `/settings/appearance`: lista sin `key`.
- `/silabos`: WebSocket a `localhost:8080` (Reverb apagado en local; en producción depende de que Reverb esté activo).

## Estado tras la fase 2 (2026-12-06)

Nueva corrida de `audit.mjs` (38 páginas × 390, 768, 1280 y 1920 px): **0 páginas con scroll horizontal** en
ningún ancho y un solo error de consola (WebSocket de Sílabos a `localhost:8080`, solo local: no aplica).

| Categoría | Antes | Resueltos | Quedan | Notas |
|---|---|---|---|---|
| Scroll horizontal de página | 14 | 14 | 0 | Menú en panel hasta 1023 px, `min-w-0` en el contenido, tablas y paginación |
| Tablas sin scroll propio | 3 | 3 | 0 | Fuentes (Acciones fija), Roles, Demanda por ciudad (ciudad fija) |
| Tablas de 7+ columnas sin primera columna fija ni tarjetas | 9 | 0 | 9 | Ya hacen scroll dentro de su contenedor; fase 3 decide columna fija o tarjetas por tabla |
| Objetivos táctiles < 44 px | 36 | 20 | 16 | Botones, pestañas, selects y menú a 44 px con puntero táctil. Quedan enlaces con forma de botón (32–42 px), casillas nativas de 13 px y paginaciones con `min-w` de 36–38 px. Los ⓘ que aún mide el script son falsos positivos: el área táctil crece con `::after` |
| Consola | 4 | 3 | 0 | `archivo is not defined` y keys de React corregidos; el WebSocket local no aplica |
| Layout y componentes (revisión manual) | 13 | 11 | 2 | Quedan: etiquetas superpuestas en las tarjetas de los rankings (alta) y gráficos página por página (parcial: ejes de 3 gráficos ya ajustados). Metodologías no aplica |
| **Total** | **79** | **50** | **27** | 2 no aplican |

## Estado tras la fase 3 (2026-12-06)

| Categoría | Tras la fase 2 | Resueltos en la fase 3 | Quedan | Qué se hizo |
|---|---|---|---|---|
| Etiquetas superpuestas en tarjetas de ranking | 1 | 1 | 0 | Lenguajes, Tecnologías y Certificaciones: en celular el bloque Laboral / Tendencias pasa debajo, en fila, con separador; el sello "Actualizado" envuelve |
| Tablas de 7+ columnas | 9 | 9 | 0 | Ver la tabla de abajo (tarjetas en las páginas de la usuaria, primera columna fija en administración) |
| Objetivos táctiles < 44 px | 16 | 15 | 1 | Área de toque ampliada solo con puntero táctil (sin cambio en escritorio); paginación compacta en celular. Queda el crédito «Leaflet» del mapa (texto del proveedor del mapa, no se toca) |
| Gráficos página por página | 1 | 1 | 0 | Nivel Profesional, VERA, Modalidad, Alineación y Cursos revisados (ver abajo) |
| Modales | — | 1 | 0 | Revisión a 390 y 768 px abriendo 41 modales en 25 páginas (crear, editar, detalle, evolución, datos generales) con captura de cada uno; solo el de "Ver evolución" de los rankings desbordaba |
| **Total (de los 79)** | **27** | **26** | **1** | 2 no aplican (WebSocket local y Metodologías) |

**Tablas de 7+ columnas: qué se usó en cada una.**

| Página | Tabla | Solución |
|---|---|---|
| Alineación de Cursos (usuaria) | Cursos de la carrera | Vista de tarjetas en celular (< 768 px): nombre, botón IA, insignias y n.º de competencias; tabla desde 768 px |
| Tendencias Macro (usuaria) | Tendencias | Ya tenía tarjetas en celular; sin cambios |
| Rankings y Hallazgos por rol (usuaria) | — | Ya son tarjetas; no tienen tablas de 7+ columnas |
| Demanda por ciudad (usuaria, 4 columnas) | Ciudades | Scroll interno con la columna Ciudad fija (fase 2) |
| Tendencias de entidades | Tendencias | Primera columna fija (Acciones) con scroll interno |
| Sílabos | Sílabos | Primera columna fija (casilla de selección) con scroll interno |
| Carreras | Carreras | Primera columna fija (casilla) con scroll interno |
| Cursos ISIL | Cursos | Primera columna fija (casilla) con scroll interno |
| Empleos | Ofertas | Primera columna fija (casilla) con scroll interno |
| Exclusión por título | Patrones | Primera columna fija (Patrón) con scroll interno |
| Topics IA | Topics | Primera columna fija (Acciones) con scroll interno |
| Entrenamiento IA | Entrenamientos | Primera columna fija (Acciones) con scroll interno |
| Usuarios | Usuarios | Primera columna fija (Acciones) con scroll interno |
| Clasificación con IA | Detalles técnicos (corridas, lotes, pruebas) | Cada tabla con su propio scroll dentro del apartado plegable; sin columna fija (la primera es el id, no orienta) |

La columna fija usa la clase compartida `stickyFirstCol` (`resources/js/lib/responsive.ts`): fondo opaco, sombra de 1 px y
resaltado de fila al pasar el mouse.

**Gráficos.** Nivel Profesional: en celular el nombre de la carrera va sobre la barra (antes la barra quedaba en 0 px) y los
totales usan tipografía menor; torta con radio menor. VERA: título que no pisa el botón ⚙️, etiquetas del eje X abreviadas a
12 caracteres y rotadas, leyenda completa debajo y, en celular, tarjetas apiladas con su alto natural (la grilla con arrastre
queda para tablet y escritorio). Modalidad Laboral, Alineación de Competencias y Alineación de Cursos ya estaban bien tras la
fase 2. Los tooltips de recharts abren con toque.

**Verificación final.** `node scripts/responsive/audit.mjs --check --widths=360,390,430,768,1024,1280,1440,1920,2560 --shots=no`: **342 combinaciones página × ancho sin scroll horizontal ni errores de consola** (código de salida 0). Objetivos táctiles por debajo de 1280 px: solo el crédito «Leaflet» del mapa. Único mensaje de consola: el WebSocket de Sílabos a `localhost:8080` (Reverb apagado en local; el modo `--check` lo ignora). Capturas: `docs/responsive/capturas/antes/` y `docs/responsive/capturas/despues/` (5 páginas principales a 390, 768 y 1440 px). `npm run build` sin errores (solo el aviso habitual de bloques de más de 500 kB).

**Pase a producción:** `git pull origin observer` y `npm run build`. Sin migraciones, sin variables nuevas en `.env`, sin comandos de caché y sin cambios de backend.

**Observado, fuera de alcance:** el modal de una tendencia macro muestra el título vacío (usa `trend.name`, que llega vacío);
pasa en todos los tamaños y es de datos, no de diseño.
