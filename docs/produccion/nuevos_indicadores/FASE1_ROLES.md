# Fase 1 — Hallazgos por rol: catálogo de roles (listo para revisión)

Fecha: 2026-12-01. Contexto y decisiones: `ANALISIS.md` (sección 11) y `PLAN_RANKINGS.md` (Bloque 12).

**Estado:** el catálogo está creado y listo para que lo revise el área usuaria. **Todavía no se asignó ningún rol a las
ofertas del histórico**: esa asignación con IA (≈ 3,8 USD) espera la revisión del catálogo y la confirmación del costo.

**Actualización 2026-12-02:** la página "Hallazgos por rol" ya existe (menú Indicadores → Roles y Competencias) con
**datos preliminares**: los ≈ 1 000 títulos de la validación. La asignación del histórico quedó lista, sin ejecutar
(sección 7).

---

## 1. Qué se hizo

| Pieza | Dónde |
|---|---|
| Tablas `job_roles` (catálogo) y `job_role_changes` (historial de la revisión) | Migración `2026_12_01_000001_create_job_roles_tables.php` (idempotente, `--path`). Carga la propuesta solo si el catálogo está vacío |
| Propuesta inicial: 93 roles en español, con carrera principal, secundaria, qué hace, títulos de ejemplo y por qué esa carrera | `database/data/job_roles/catalogo_v1.json` |
| Revisión en Excel (descargar → revisar → cargar → ver cambios → aplicar) | Módulo "Clasificación con IA" → pestaña **"Catálogo de roles"** |
| Comando de consola: resumen, Excel, costo estimado | `php artisan roles:catalog [--export= | --import= [--apply] | --estimate]` |
| Borrador del prompt de asignación (título → rol + nivel) | `database/data/ai_prompts/roles_v1.txt` (en la fase siguiente pasa a `ai_prompts` con versiones) |

Los 54 roles de `tech_positions` se usaron solo como punto de partida (cada rol nuevo guarda de qué `tech_positions`
salió). `tech_positions` y sus tablas no se tocaron.

## 2. Catálogo propuesto

**93 roles:** 81 con carrera ISIL, 9 de "Oportunidad emergente" y 3 transversales.

Tipos:

- **Con carrera ISIL:** tiene carrera principal y, si corresponde, una secundaria.
- **Oportunidad emergente:** ninguna carrera ISIL lo cubre. Lleva solo una carrera "afín", que sirve para medir cuánto
  se superpone con las carreras actuales.
- **Transversal:** lo ejerce cualquier perfil TI (instructor, practicante sin especialidad, redactor técnico). No
  cuenta como emergente.

| Carrera principal | Roles | Rol (carrera secundaria o afín) |
|---|---:|---|
| Desarrollo de Software | 15 | Desarrollador Backend (Sistemas de Información) · Desarrollador Frontend (Tecnologías de Información) · Desarrollador Full Stack (Sistemas de Información) · Desarrollador Móvil (Sistemas de Información) · Desarrollador Web (Sistemas de Información) · Ingeniero / Desarrollador de Software (Ingeniería de Sistemas) · Analista Programador (Sistemas de Información) · Arquitecto de Software (Ingeniería de Sistemas) · Líder Técnico (Tech Lead) (Tecnologías de Información) · Gerente / Jefe de Desarrollo de Software (Ingeniería de Sistemas) · Desarrollador RPA y Low-code (Sistemas de Información) · Ingeniero de Integración y APIs (Arquitectura de Datos) · Desarrollador de Sistemas Legados (Sistemas de Información) · Analista de QA y Pruebas (Computación en la Nube) · Ingeniero de Automatización de Pruebas (QA Automation) (Computación en la Nube) |
| Arquitectura de Datos | 7 | Desarrollador de Base de Datos (SQL / PL-SQL) (Sistemas de Información) · Analista / Desarrollador de BI (Tecnologías de Información) · Ingeniero de Datos (Ciencia de Datos e IA) · Analytics Engineer (Ciencia de Datos e IA) · Arquitecto de Datos (Computación en la Nube) · Administrador de Bases de Datos (DBA) (Sistemas de Información) · Analista de Gobierno y Calidad de Datos (Ciencia de Datos e IA) |
| Ciencia de Datos e IA | 7 | Analista de Datos (Arquitectura de Datos) · Científico de Datos (Arquitectura de Datos) · Ingeniero de Machine Learning (Desarrollo de Software) · Ingeniero de IA Aplicada (IA generativa y agentes) (Desarrollo de Software) · Arquitecto de IA (Ingeniería de Sistemas) · Ingeniero de MLOps (Computación en la Nube) · Investigador en IA |
| Computación en la Nube | 6 | Ingeniero DevOps (Desarrollo de Software) · Ingeniero de Confiabilidad (SRE) (Desarrollo de Software) · Ingeniero de Plataforma (Kubernetes) (Desarrollo de Software) · Ingeniero Cloud (Ingeniería de Sistemas) · Arquitecto Cloud (Ingeniería de Sistemas) · Ingeniero de Infraestructura TI (Redes y Comunicaciones) |
| Ciberseguridad | 12 | Ingeniero DevSecOps / Seguridad de Aplicaciones (Computación en la Nube) · Ingeniero de Seguridad de Redes (Redes y Comunicaciones) · Analista SOC (Redes y Comunicaciones) · Analista de Ciberseguridad (Ingeniería de Sistemas) · Ingeniero de Ciberseguridad (Computación en la Nube) · Pentester / Hacker Ético · Especialista en Respuesta a Incidentes y Forense · Arquitecto de Seguridad (Ingeniería de Sistemas) · Especialista en Identidades y Accesos (IAM) (Ingeniería de Sistemas) · Analista de Riesgos, Cumplimiento y Auditoría TI (GRC) (Ingeniería de Sistemas) · Ingeniero de Seguridad Cloud (Computación en la Nube) · Gerente / Jefe de Seguridad de la Información (CISO) (Ingeniería de Sistemas) |
| Redes y Comunicaciones | 7 | Administrador de Sistemas (Linux / Windows) (Computación en la Nube) · Ingeniero de Redes (Computación en la Nube) · Administrador / Analista de Redes (Ingeniería de Sistemas) · Analista NOC (monitoreo de red) (Ingeniería de Sistemas) · Arquitecto de Redes (Computación en la Nube) · Ingeniero de Telecomunicaciones (RF, fibra, 5G) · Técnico de Campo y Cableado (Redes y TI) (Ingeniería de Sistemas) |
| Sistemas de Información | 10 | Desarrollador ERP / CRM (Desarrollo de Software) · Analista de Sistemas (Ingeniería de Sistemas) · Analista Funcional (Desarrollo de Software) · Analista de Negocio TI (Ingeniería de Sistemas) · Consultor ERP (Ingeniería de Sistemas) · Consultor / Administrador CRM (Desarrollo de Software) · Consultor de TI (Ingeniería de Sistemas) · Analista de Procesos (BPM) (Ingeniería de Sistemas) · Jefe de Proyectos TI (Ingeniería de Sistemas) · Especialista de Implementación de Software (Desarrollo de Software) |
| Ingeniería de Sistemas | 11 | Operador de Sistemas / Centro de Datos (Redes y Comunicaciones) · Técnico de Soporte / Mesa de Ayuda (Tecnologías de Información) · Ingeniero de Soporte TI (2.º y 3.er nivel) (Sistemas de Información) · Gestor de Servicios TI (ITSM) (Sistemas de Información) · Administrador de Plataformas Empresariales (Sistemas de Información) · Gerente / Jefe de TI (CIO, CTO) (Sistemas de Información) · Arquitecto Empresarial (Arquitectura de Datos) · Arquitecto de Soluciones (Computación en la Nube) · Ingeniero de Soluciones (Solutions Engineer) (Sistemas de Información) · Ingeniero de Sistemas (generalista) (Tecnologías de Información) · Especialista en Transformación Digital (Sistemas de Información) |
| Tecnologías de Información | 6 | Product Owner (Sistemas de Información) · Product Manager Técnico / Digital (Sistemas de Información) · Scrum Master / Agile Coach (Desarrollo de Software) · Diseñador UX/UI y de Producto Digital (Desarrollo de Software) · Investigador UX · Ingeniero IoT (Desarrollo de Software) |
| Oportunidad emergente | 9 | Desarrollador de Videojuegos y Realidad Extendida (Desarrollo de Software) · Desarrollador Blockchain (Desarrollo de Software) · Ingeniero de Software Embebido y Firmware (Desarrollo de Software) · Ingeniero de Automatización Industrial, Control y Robótica (Desarrollo de Software) · Ingeniero de Hardware y Diseño Electrónico (Redes y Comunicaciones) · Ingeniero de Computación Cuántica (Ciencia de Datos e IA) · Entrenador / Evaluador de Modelos de IA (Ciencia de Datos e IA) · Analista / Desarrollador GIS (Arquitectura de Datos) · Bioinformático / Datos de Salud (Ciencia de Datos e IA) |
| Transversal | 3 | Redactor Técnico / Documentación (Desarrollo de Software) · Instructor / Docente de TI · Practicante / Trainee TI (sin especialidad) |

### Criterios del mapeo (para la revisión)

- **Ingeniería de Sistemas** (competencias IS1 arquitecturas y plataformas TI, IS3 gestión de servicios TI, IS4
  gobierno TI, IS6 tecnologías emergentes) queda como carrera principal de:
  - los roles de **gestión, arquitectura y servicios TI**: gerente de TI, arquitecto empresarial, arquitecto de
    soluciones, ingeniero de soluciones, transformación digital;
  - **soporte**: mesa de ayuda, soporte de 2.º y 3.er nivel, ITSM, operación de centro de datos;
  - **plataformas empresariales**;
  - el **ingeniero de sistemas generalista**.
- **Tecnologías de Información** (TI2 Business Intelligence, TI3 investigación de usuarios, TI5 desarrollo centrado en
  el usuario, TI7 integración Cloud/IA/IoT, TI8 liderazgo ágil) queda como principal de los roles de **producto,
  agilidad y experiencia de usuario**: Product Owner, Product Manager técnico, Scrum Master, UX/UI, investigación UX,
  y de **IoT**.
  - Por eso UX/UI **no** es emergente, aunque el piloto lo había dejado sin carrera.
- **Cambios respecto de `tech_positions`:**

  | Rol | Antes | Ahora | Motivo |
  |---|---|---|---|
  | Solutions Architect, Enterprise Architect | Arquitectura de Datos | Ingeniería de Sistemas | IS1 |
  | Infrastructure Engineer | Tecnologías de Información | Computación en la Nube | CN2 |
  | Systems Administrator | Tecnologías de Información | Redes y Comunicaciones | R4 |
  | IT Support | Tecnologías de Información | Ingeniería de Sistemas | IS3; Tecnologías de Información no tiene una competencia de soporte |

- **Roles emergentes propuestos:**
  - videojuegos y realidad extendida;
  - blockchain;
  - software embebido y firmware;
  - automatización industrial, control y robótica;
  - hardware y diseño electrónico;
  - computación cuántica;
  - entrenador o evaluador de modelos de IA;
  - GIS;
  - bioinformática y datos de salud.
- **Roles nuevos que conviene vigilar** (tienen carrera, pero las mallas los cubren solo en parte): Ingeniero de IA
  Aplicada (IA generativa y agentes) y Arquitecto de IA.
- Los títulos **genéricos dudosos** (Business Analyst, Product Manager sin contexto TI) no entran al indicador hasta
  que se revisen (decisión 8). El catálogo tiene "Analista de Negocio TI" y "Product Manager Técnico" solo para los
  casos en que el título o la oferta indican tecnología.

## 3. Cómo revisarlo (área usuaria)

1. Módulo **Datos → Clasificación con IA → "Catálogo de roles"** → **"Descargar Excel para revisar"**.
2. En la hoja "Roles":
   - cambia la carrera principal o la secundaria, el tipo, el nombre, la descripción o los ejemplos;
   - marca el **Estado** como "Aprobado" o "Rechazado";
   - deja un **Comentario**.
   - Tipo, carreras y estado tienen listas desplegables. Las columnas grises son solo de lectura.
   - Para agregar un rol, escribe una fila al final con el ID vacío.
   - Un rol rechazado **no se borra**: queda inactivo.
   - La hoja "Carreras y competencias" sirve de referencia.
3. **"Cargar Excel revisado"**: muestra los roles modificados, los nuevos y las filas con errores (por ejemplo, un rol
   "Con carrera ISIL" sin carrera principal, o una carrera que no existe). No se guarda nada hasta presionar
   **"Aplicar cambios"**.
4. Cada cambio queda en `job_role_changes` con el usuario, la fecha y el valor anterior.

Por consola: `php artisan roles:catalog --export=roles.xlsx` y `--import=roles.xlsx` (compara) o con `--apply`
(guarda).

**Pruebas del Excel:**

- descargar y volver a cargar sin tocar nada da 93 sin cambios;
- una revisión simulada detectó 2 cambios, 1 rol nuevo y 2 errores;
- con errores, no deja aplicar (422);
- al aplicar quedan el historial y el usuario. La aplicación se probó dentro de una transacción que se revirtió: el
  catálogo sigue con la propuesta original.

## 4. Validación del catálogo con IA (no es la asignación del histórico)

Se pidió a la IA asignar un rol a 1 000 títulos TI: los 500 con más ofertas y 500 al azar de la cola. Se hizo dos
veces, con el catálogo y el prompt ajustados entre una y otra. Los resultados quedaron en archivos, **no en la base**.
Costo: **0,10 USD**.

| | 1.ª corrida (91 roles) | 2.ª corrida (93 roles, prompt ajustado) |
|---|---:|---:|
| Títulos sin rol del catálogo, entre los 500 principales | 3 % | **2 %** |
| Títulos sin rol del catálogo, en la cola | 6 % | **4 %** |
| Roles del catálogo usados | 79 | 83 |
| Nivel "sin dato" (el título no lo dice) | 55 % | 57 % |

- **Calidad:** revisión manual de 60 asignaciones al azar: **56 correctas (≈ 93 %)**.
  - Errores de la 1.ª corrida: "Data Science Manager" → Product Manager; "Software Developer Trainee" → practicante
    genérico; "Strategic Program Manager, Information Security" → ingeniero de software.
  - Errores de nivel: "Staff" → líder; "Interim" → practicante.
  - El prompt se ajustó para esos casos.
- **Estabilidad:** entre las dos corridas coincide el **88 %**, igual que la clasificación TI. La IA no es determinista
  en los casos límite. Las diferencias se dan sobre todo entre roles vecinos:
  - Desarrollador Backend ↔ Ingeniero de Software;
  - Analista ↔ Científico de Datos;
  - Arquitecto de Soluciones ↔ Arquitecto de Software.

  El indicador debería poder agruparse también por **familia**.
- **Sin rol:** títulos vacíos, ofertas que no son de TI (científico de bacteriología, comisionamiento de sitio) y
  casos raros (EDI, HRIS, JBoss).
- La validación agregó dos roles al catálogo: **Ingeniero de Soluciones** y **Arquitecto de IA**.

## 5. Costo estimado de la asignación con IA

`php artisan roles:catalog --estimate`:

- No llama a la IA. Usa el prompt real con los 93 roles.
- Ofertas TI según el histórico clasificado en staging: **224 754**, con **89 925 títulos distintos**.

| | Volumen | Costo |
|---|---|---:|
| **Histórico** (Batch API, −50 %) | 1 799 peticiones de 50 títulos; 12,1 M tokens de entrada y 1,7 M de salida | **≈ 3,8 USD** |
| **Cada mes** (lo nuevo, en `jobs:run-all`) | ≈ 6 300 títulos nuevos (promedio de sep-nov 2026) | **≈ 0,5 USD** |

- Es una estimación conservadora: cuenta los tokens del prompt con 3,5 caracteres por token. Lo medido en la
  validación fue un 20-25 % menor, así que el real debería rondar los 3 USD.
- Los títulos genéricos con descripción ("Senior Engineer") necesitarán además una pasada por oferta. Es poco
  volumen y se medirá en la siguiente fase.

**Siguiente paso, después de la revisión del catálogo y con la confirmación del costo** (los puntos 1, 2, 5 y 6 se
hicieron el 2026-12-02: sección 7):

1. ~~Tabla de asignación por título~~ (hecha). La pasada por oferta de los títulos genéricos y el prompt en `ai_prompts`
   (tipo "rol") quedan para después.
2. ~~`roles:classify-history` (`--dry-run` / `--submit` / `--collect`), en la copia local~~ (listo, sin ejecutar).
3. Exportar e importar en producción, como en el Bloque 11.
4. `roles:classify` dentro de `jobs:run-all` para lo nuevo.
5. ~~Precálculo en `indicators:refresh-all`~~ (hecho).
6. ~~Página "Hallazgos por rol"~~ (hecha, con datos preliminares).

## 6. Computrabajo: descripción y funciones (prioridad)

**Por qué no se guardaba nada.** En la copia de producción, el 100 % de las ofertas de Computrabajo no tienen
descripción; en la base de desarrollo, 0 de 1 067 desde octubre. Había tres causas:

1. **El detalle de la oferta respondía 403.** `ComputrabajoHelper::fetchDescription` y el método propio del comando de
   lenguajes pedían la página con el User-Agent corto `Mozilla/5.0`, que el sitio rechaza. El listado sí responde con
   un User-Agent completo.
2. **La estructura de la página cambió.** El selector `.description_offer .t_word_wrap` ya no existe. Ahora la
   descripción está en `div[div-link="oferta"] p.mbB` y los requisitos, en la lista que sigue a "Requerimientos"
   (`ul.disc`: educación mínima, años de experiencia, idiomas, conocimientos).
3. **El detalle solo se pedía cuando el título no bastaba** para confirmar la tecnología o el lenguaje buscado. Casi
   todas las ofertas se confirman por el título, así que casi nunca se descargaba. Además, las funciones nunca se
   extraían para Computrabajo.

**Corrección (desarrollada, probada y pendiente de desplegar):**

- **`ComputrabajoHelper::fetchDetail()` / `parseDetail()`.**
  - Usa cabeceras de navegador.
  - Lee la estructura nueva y conserva los saltos de línea del texto (Computrabajo usa `white-space: pre-line`).
  - Devuelve la descripción, los requerimientos (`requirements`), la educación (`education_level`), la experiencia
    (`experience_level`), los conocimientos (`skills`) y las funciones (con `JobFunctions::fromDescription`, la misma
    heurística estricta del resto de fuentes).
  - Si la página vuelve a la estructura antigua, también la lee.
- **Los cuatro comandos diarios** (`computrabajo:technologies`, `:languages`, `:certifications` y `:methodologies`)
  **descargan el detalle de toda oferta nueva** y guardan esas columnas. Las ofertas que ya existen no se vuelven a
  descargar.
  - Costo: una petición más por oferta nueva, con una pausa de 0,3 a 0,8 s.
  - `computrabajo:competencies` no está en `jobs:run-all` y no se cambió.
- **Prueba en vivo:** 6 ofertas actuales de Perú. Las 6 con descripción y requerimientos; 5 con funciones.
- **Prueba unitaria:** `tests/Unit/ComputrabajoDetailTest.php`, con un fragmento real de la página.
- **`computrabajo:fill-details`** (nuevo, fuera de `jobs:run-all`):
  - completa las ofertas ya guardadas sin descripción;
  - solo llena columnas vacías;
  - ofrece `--dry-run`, `--country`, `--since`, `--until` y `--limit`.
- **Hallazgo:** una oferta de Computrabajo sigue en línea unas **4 a 6 semanas**. En seco sobre ofertas de Perú:

  | Ofertas publicadas | Con detalle |
  |---|---|
  | hasta junio de 2026 | 0 de 8 |
  | hasta septiembre de 2026 | 0 de 6 |
  | hasta octubre de 2026 | 2 de 6 |
  | hasta el 15-11-2026 | 5 de 6 |
  | más recientes | 6 de 8 |

  **El detalle del histórico se perdió**: solo se recupera lo publicado en el último mes y medio. Por eso conviene
  desplegar pronto y correr el paso 16-bis del GLPI consolidado.

**Qué está desarrollado y pendiente de desplegar** (rama `observer`, GLPI consolidado):

- Columnas `functions` / `functions_headline` / `functions_origin` (migraciones `2026_11_17_*`) y su llenado en
  Get on Board, Greenhouse, Jobicy, RemoteOK, Wantedly y USAJOBS.
- La descarga del detalle de Computrabajo: la versión anterior, que no funcionaba, y la corrección de hoy.
- El contenido de Greenhouse (`content=true`) y la descripción completa de Get on Board.
- `computrabajo:fill-details` (paso 16-bis del GLPI).

**Qué falta (fuera de esta fase):**

- reed: el detalle completo por su API (por verificar).
- Adzuna: solo entrega un extracto por API; no hay una vía permitida para el texto completo.
- Medir en producción, después del despliegue, cuántas ofertas nuevas de Computrabajo traen funciones. En la prueba
  fueron 5 de 6; otras ofertas no tienen una sección "Funciones" reconocible. Para esas, la extracción de funciones
  con IA de la fase 3 usará la descripción.

## 7. Página "Hallazgos por rol" (preliminar) y asignación del histórico lista (2026-12-02)

**Dónde está:** menú lateral → **Indicadores** → grupo nuevo **"Roles y Competencias"** (entre "Mercado y Demanda" y
"Tendencias") → **"Hallazgos por rol"**. Ruta `/dashboard/indicators/roles`. Sigue el mockup
`mockups/01_hallazgos_por_rol.png`:

- Encabezado "Roles y competencias · NUEVO" con año y semestre (por defecto el semestre actual en hora de Perú) y la
  fecha de la última actualización del precálculo.
- **Aviso amarillo** mientras el catálogo no esté aprobado: "Datos preliminares: muestra de validación, el catálogo de
  roles está en revisión". Dice cuántos títulos se usan, qué parte de las ofertas TI del semestre cubren y cuántos roles
  están aprobados.
- Tres tarjetas: roles analizados (con al menos una oferta), con carrera ISIL y oportunidad emergente. Esta última se
  puede pulsar y filtra los roles emergentes.
- Filtro de carrera (en la URL, `?career=`). Al elegir una carrera se ven sus roles y, aparte, los roles donde es la
  carrera secundaria.
- Por carrera, tarjetas de rol: ofertas, nivel más pedido, carrera secundaria, las 3 habilidades más pedidas
  (tecnologías, lenguajes y metodologías activas de las ofertas del rol) y la variación frente al semestre anterior.
- **Variación:** compara la *participación* del rol (sus ofertas entre las ofertas con rol) con la del semestre anterior,
  así no la afecta un semestre en curso ni el cambio de volumen de las fuentes (decisión 5). Solo para roles con 20
  ofertas o más en ambos semestres. Con la muestra preliminar es orientativa: un título grande mueve mucho al rol.

**Datos preliminares.** `job_role_title_assignments` guarda el rol y el nivel por clave de título. La migración carga
los 988 títulos distintos de la 2.ª corrida de la validación (`database/data/job_roles/validacion_v2.json`, origen
`validacion`; 25 sin rol del catálogo). En `observatorio_4` cubren entre el 21 % y el 32 % de las ofertas TI de cada
semestre (2026 Jul – Dic: 19 767 de 68 913, 72 roles con ofertas). Cuando el catálogo esté aprobado **y** el
histórico asignado (origen `ia`), la página usa todo y el aviso desaparece. Si el catálogo se aprueba antes de la
asignación, el aviso cambia a "falta asignar el rol a todo el histórico".

**Qué es TI:** `job_offers.ti_status = ti`; en la copia local, el staging de la clasificación (Bloque 11). Las dudosas
no cuentan (decisión 8). Mismo criterio en la página, el costo y la asignación (`App\Services\JobRoles\TiTitles`).

**Precálculo:** indicador `roles` de `indicators:refresh-all` (`App\Services\Indicators\Facts\RoleFacts`), un paso
por semestre desde 2024-s1. Filas de `indicator_facts` con la columna nueva `role_id`: rol × nivel × país, las 8
habilidades más pedidas por rol y el total del semestre (ofertas TI y ofertas con rol). En la copia: 6 semestres en
54 s, el paso más largo 19 s. Si un semestre no está calculado, la página lo calcula en vivo.

**Asignación del histórico, lista y sin ejecutar** (`php artisan roles:classify-history`, sin Jobs ni colas):

| Opción | Qué hace |
|---|---|
| `--dry-run` | Cuenta lo pendiente y estima el costo. No llama a la IA |
| `--submit` | Envía lo pendiente a la Batch API (50 títulos por petición, hasta 500 peticiones por lote, 4 lotes en curso). **Se niega si el catálogo no está aprobado** o si el interruptor de la IA está apagado |
| `--collect` | Recoge los lotes terminados, guarda rol y nivel (origen `ia`, reemplaza la fila de validación del mismo título) y recalcula el indicador |

- Cada lote guarda el número → rol del prompt con el que se envió (`job_role_batches.role_numbers`): un cambio
  posterior del catálogo no desordena los resultados.
- Los títulos genéricos ("Senior Engineer"; 386 claves) no se envían: su rol depende de la descripción y van en la
  pasada por oferta, después.
- `--dry-run` en `observatorio_4`: 224 753 ofertas TI, **89 538 títulos a enviar, 1 791 peticiones, ≈ 3,77 USD**
  (igual a la estimación de la sección 5).
- Prueba `tests/Unit/RoleAssignmentTest.php`: carga de la muestra, guardado de un archivo de salida de la Batch API
  (rol 0, nivel inválido, línea con error) y el candado del catálogo, sin llamar a la IA.

**Orden para pasar a datos completos:**

1. El área usuaria revisa y aprueba el catálogo (Excel del módulo).
2. Confirmación del costo (≈ 3,8 USD).
3. En la copia local: `roles:classify-history --dry-run`, luego `--submit` y, cuando terminen los lotes (< 24 h),
   `--collect`.
4. Exportar `job_role_title_assignments` a producción (o correr la asignación en producción, que ya tiene `ti_status`).
5. `indicators:refresh-all --only=roles`.

**Requisitos y funciones** e **Indicios para una nueva carrera** siguen sin desarrollo: solo el análisis
(`ANALISIS.md`) y sus mockups. Ninguno tiene página.

## 8. Correcciones de datos y mejoras de la página (2026-12-02, tarde)

Revisión del área usuaria de la página con 2026 Jul – Dic. Sin migraciones ni variables nuevas. Recalcular con
`php artisan indicators:refresh-all --only=roles` (6 semestres en ≈ 80 s).

**Rol del título: variantes con paréntesis.** La clave del título (`TitleKey`) quita el texto entre paréntesis, así que
"Software Engineer" y "Software Engineer (MATLAB/Simulink) (CPT Centurion)" comparten clave. La validación clasificó
la segunda (Automatización industrial) y el rol se aplicaba a las 637 ofertas de "Software Engineer" y "Senior
Software Engineer". Ahora (`RoleAssignments::map()/match()/variant()`) un título clasificado con paréntesis de
contenido vale solo para esa variante; los paréntesis de puro ruido (modalidad, género, nivel, porcentaje, código:
"100% Remote, Worldwide", "m/w/d", "4093") no cuentan. 138 de las 963 asignaciones quedan solo para su variante. La
asignación del histórico (`roles:classify-history`) envía el título SIN paréntesis, así el rol vale para toda la clave.

**Nivel más pedido.** Era la moda por ofertas: "Trainee DevOps Engineer | No experience needed (Ref: 7501)" de
Qualify Nation Recruitment (reed) está 679 veces (16 ciudades, 42 días; es un programa de formación) y ponía
"Practicante" a Ingeniero DevOps. Ahora es la moda entre **avisos distintos** (título + empresa; filas `nivel` del
precálculo), sin "sin dato", y solo con al menos 5 avisos que indiquen el nivel (si no, "sin dato" con la explicación
en el ⓘ). El predominio de "Senior" viene de los títulos: en el rol más grande (Ingeniero / Desarrollador de Software) solo el 35 % de los avisos indica nivel y, entre esos, los
avisos en inglés marcan "Senior/Sr/Principal" mucho más que "Junior".

**Habilidades.** Frecuencia: % de ofertas del rol que mencionan la entidad, mínimo 5 ofertas, hasta 5 por tipo
(lenguajes, tecnologías, metodologías, certificaciones; antes no había certificaciones). Solo entidades activas y sin
las exclusiones de `entity_association_exclusions`. Las **metodologías** se confirman además con `EntityTextMatcher`
en el texto de la oferta: los scrapers "ByMethodologies" asocian cada resultado de la búsqueda sin mirar el texto
(Arbeitnow devuelve las mismas ofertas para cualquier búsqueda y les asocia las 19 metodologías: 18 por oferta), y
`entities:exclude-associations` nunca las había revisado. Muestras de 1 500 asociaciones: el texto nombra la
metodología en el 0 % (Metodología startup), 0,4 % (Customer development), 0,1 % (Hybrid Agile), 0,1 % (Lean
Startup) y 0,7 % (Design Thinking). Limitación: desde 2026-07 Adzuna, reed, Arbeitnow y Computrabajo no tienen
descripción en la base, así que muchas tarjetas quedan "Sin habilidades con suficientes menciones".

**Propuesta, sin aplicar:** `php artisan entities:exclude-associations --type=methodologies` (nuevo tipo; no entra en
`all`, sin fecha de confianza) marca sin borrar las asociaciones de metodologías que el texto no confirma. `--dry-run`:
295 734 evaluadas, 9 469 confirmadas, **286 265 excluidas (96,8 %)**; 143 s. Afecta a todos los indicadores que usan
metodologías (por eso no se ejecutó). Después: `indicators:refresh-all`. A futuro, los scrapers de metodologías
deberían confirmar con el matcher antes de asociar, como los de tecnologías.

**Variación.** Mientras los datos sean preliminares (catálogo sin aprobar, histórico sin asignar o cobertura del
semestre < 90 %) la tarjeta muestra "—" con el aviso "La variación se mostrará cuando todas las ofertas tengan rol
asignado".

**Página.** Habilidades agrupadas por tipo con su color de chip y etiqueta, leyenda arriba de las tarjetas, filtro
"Habilidades" junto al de carrera (`?skill=`; con un tipo, hasta 5 elementos), tooltip en cada chip ("Aparece en X % de
las ofertas de este rol (N ofertas)") y ⓘ en las tres tarjetas de resumen, el nivel más pedido, "También:"/"Afín:" y la
variación.

**Tipos de entidad a revisar (no se cambiaron):** metodologías que no lo son: ISO 27001 (estándar/certificación),
CompTIA y SANS (certificaciones/formación), Cisco Systems (fabricante); lenguajes que son formatos: JSON, XML (y HTML,
CSS como marcado); duplicados por tipo con la otra versión inactiva: DevOps (metodología / tecnología), LeSS y SAFe
(metodología / tecnología), CompTIA A+ (certificación / tecnología).

## 9. Asignación del histórico enviada y pasos para producción (2026-12-02, noche)

**Enviada con el catálogo en revisión**, por autorización expresa del área usuaria (costo < 5 USD):
`php artisan roles:classify-history --submit --catalogo-en-revision`. 89 538 títulos TI (sin los 386 genéricos), 1 791
peticiones en 4 lotes de la Batch API (`job_role_batches` 1-4). Costo estimado 3,77 USD (fórmula del comando); con el
consumo real de la validación (995 títulos, 0,051 USD sin descuento de lote) ≈ 3,3 USD. Los títulos se envían **sin el
texto entre paréntesis** (sección 8), así el rol vale para toda la clave.

~~Mientras el catálogo no esté aprobado, la página sigue con la muestra de validación.~~ Cambiado el 2026-12-03 (sección
10): la página usa todo el histórico en cuanto hay filas `ia`, con un aviso de catálogo en revisión.

**Recoger (local), cuando terminen los lotes (< 24 h):**

```bash
php artisan roles:classify-history --collect     # guarda rol y nivel (origen "ia") y recalcula el indicador
php artisan roles:classify-history --collect     # repetir hasta que no queden lotes "enviado"
```

**Llevar a QA y producción** (por `title_key`, rol por slug; upsert en bloques con reintento ante deadlock 1213 o
espera de bloqueo 1205; "ia" reemplaza a "validacion", nunca al revés; no borra):

```bash
# local
php artisan roles:export-assignments --source=ia          # storage/app/role_batches/asignaciones_<fecha>.jsonl.gz
# QA / producción (migración 2026_12_02_000001 ya aplicada)
php artisan roles:import-assignments /ruta/asignaciones_<fecha>.jsonl.gz --dry-run
php artisan roles:import-assignments /ruta/asignaciones_<fecha>.jsonl.gz --refresh   # --refresh = indicators:refresh-all --only=roles
```

## 10. Resultados del histórico y página con todo el histórico (2026-12-03)

**Recogido** (`roles:classify-history --collect`, lotes terminados el 2026-12-03 09:58): 89 516 de 89 538 títulos
guardados (22 que el modelo omitió quedan pendientes: un nuevo `--submit` los toma), 0 peticiones con error,
**3,28 USD reales** (9,6 M tokens de entrada, 1,7 M de salida, con descuento de lote). 4 120 títulos (4,6 %) sin
rol del catálogo (el modelo propone otro: "Desarrollador Cuantitativo", "Instructor Python", "Especialista Splunk"…);
confianza media 87; 3 079 títulos con confianza < 60.

**Cambio:** al recoger, las filas `ia` reemplazan a las de la muestra (queda 1 de validación), así que esperar la
aprobación del catálogo dejaba la página sin datos. `RoleAssignments::scope()` ahora es "todo" en cuanto hay filas
`ia`; la aprobación del catálogo se muestra como aviso aparte ("Catálogo de roles en revisión"). La variación se
muestra si la cobertura de ambos semestres es ≥ 90 %.

| Semestre | Ofertas TI | Con rol | Cobertura | Roles con variación |
|---|---|---|---|---|
| 2025-s1 | 3 869 | 3 721 | 96,2 % | 14 |
| 2025-s2 | 63 461 | 60 896 | 96,0 % | 45 |
| 2026-s1 | 71 517 | 69 101 | 96,6 % | 87 |
| 2026-s2 | 68 913 | 66 486 | 96,5 % | 86 |

Toda la serie (2024-s1 a 2026-s2): 217 794 ofertas TI, 209 522 con rol (96,2 %): 201 187 en roles con carrera ISIL,
5 885 en "Oportunidad emergente" (9 roles) y 2 450 en transversales.

**Exportar / importar** ahora por líneas (`.jsonl.gz`, 3,7 MB para 89 515 títulos), en bloques: no depende del
límite de memoria (con 128 MB el formato anterior se quedaba sin memoria). La importación acepta también el formato
anterior. En local: importación completa en 4,6 s, sin reintentos ("escritas" cuenta filas que cambian; 0 si ya
estaban iguales).

## 11. Panel de detalle de un rol, "Sin rol asignado" y catálogo completo (2026-12-03)

Clic en la tarjeta de un rol abre un panel lateral (`?role=slug`, se puede compartir; respeta año y semestre):
encabezado (familia, carreras o "Oportunidad emergente"/"Transversal", estado, ofertas, nivel más pedido), **títulos
originales agrupados en el rol** con su cantidad de ofertas, países y portales (búsqueda `?rq=` y páginas de 25
`?rp=`, en el servidor), distribución por portal y por país, **habilidades completas** por tipo con su % y
**"Descargar Excel"** (`/dashboard/indicators/roles/export?year=&period=&role=`: título, ofertas del título, portal,
país, ofertas). "Sin rol asignado (N ofertas)" abre el mismo panel con los títulos TI sin rol (`?role=sin-rol`), para
detectar roles que faltan. "Ver catálogo completo (93 roles)" (`?catalogo=1`) lista todos los roles activos con
carrera, familia, estado y ofertas del semestre (0 si no tiene); clic en uno abre su panel.

- **Datos:** indicador hermano `roles_titulos` en `indicator_facts`, calculado en el mismo recorrido de `roles`
  (`RoleFacts::refresh`): una fila por rol + título + portal + país (role_id 0 = sin rol); ≈ 40 000 filas por
  semestre. Las habilidades guardadas pasan de 5 a 40 por tipo (las tarjetas siguen mostrando 3 o 5).
  `RoleDetail` las lee paginadas; la página las pide con recargas parciales de Inertia (`only: roleDetail, filters`).
  Abrir agrega una entrada al historial: "atrás" cierra el panel.
- **Índice:** `2026_12_03_000001_add_role_index_to_indicator_facts.php` (idempotente):
  `php artisan migrate --path=database/migrations/2026_12_03_000001_add_role_index_to_indicator_facts.php --force`.
  Panel en 20-90 ms (≈ 300 ms sin el índice).
- **Memoria:** `RoleAssignments::map()` guarda una cadena por título (antes un arreglo) y lee en bloques; el paso
  `roles` sube `memory_limit` a 512 MB si es menor (pico 142 MB; con 128 MB no alcanzaba ni antes de este cambio).
- **Recalcular:** `php artisan indicators:refresh-all --only=roles` (6 semestres en ≈ 50 s).

## 12. Reclasificación al cambiar el catálogo y títulos genéricos (2026-12-29)

**`roles:reclassify`** (`RoleReclassifier`, `ReclassifyRolesJob`): se encola solo al aplicar cambios del catálogo (Excel o
consola) y una petición a la IA por Job, en la cola default. `--dry-run` cuenta y estima; `--sync` corre sin cola.

| Cambio de I+D | Qué se envía a la IA |
|---|---|
| Descartar o fusionar un rol | Sus títulos, con el comentario de I+D ("se une con…") |
| Crear, reactivar o redefinir (qué hace, ejemplos) | Los "sin rol" asignados antes del cambio; solo pueden pasar a esos roles |
| Renombrar, aprobar o cambiar de carrera | Nada: los títulos se guardan por id del rol. `--role=slug` fuerza la revisión |

- Lo pendiente se deduce de los datos (rol inactivo, o `assigned_at` anterior al cambio en `job_role_changes`): lo que falla o
  queda con la IA apagada lo recoge `jobs:run-all`, y repetir no vuelve a gastar.
- Reactivar un rol no devuelve los títulos que ya pasaron a otro: para eso está el respaldo de `roles:export-assignments`.
- Prueba con IA real en una transacción revertida: fusionar "Analista NOC" con "Administrador / Analista de Redes" movió sus 106
  títulos (88 al rol indicado, 13 a "Ingeniero de Redes", 4 a otros, 1 sin rol); crear "Desarrollador Cuantitativo" recuperó 70 de 86
  títulos cuantitativos y ninguno de 250 al azar. Los demás títulos no cambiaron. 442 títulos, 0,025 USD.

**Títulos genéricos** (`RoleOfferAssigner`, tabla `job_role_offer_assignments`): "Senior Engineer" no dice la función, así que el
rol se decide por oferta con la descripción (2 000 caracteres). Va en `roles:classify` (`--max-offers`). Local: 1 813 ofertas; 457
sin descripción quedan sin rol; de 1 356 enviadas, 1 314 recibieron rol (96,9 %). Costo real: 0,17 USD.
