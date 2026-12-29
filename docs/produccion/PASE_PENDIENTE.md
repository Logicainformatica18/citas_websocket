# Pase pendiente a producción

Todo lo que falta desde el último pase (fuentes nuevas, 07/12). Rama `observer`. Se actualiza en el mismo commit que
agrega una migración, comando o paso; al enviarse, su contenido pasa a `docs/produccion/pases/AAAA-MM-DD.md`.

---

## URGENTE: puede ir hoy, antes del pase (1 minuto)

**Asunto:** Observatorio: cerrar rutas que ejecutan consultas SQL y cambian usuarios sin el permiso debido

Producción tiene abiertas, sin iniciar sesión, `/api/ai/training/start`, `/test` y `/finalize` (ejecutan SQL) y
`/api/ai/chat`, `/suggestions`, `/voice/*` y `/file/analyze` (gastan crédito de IA). Además, con cualquier sesión se puede
usar `/api/users*` (crear usuarios y cambiar roles) y `/api/sqltrainings/dashboard/execute`. Son 3 archivos de rutas; sin
migraciones ni compilación:

```sh
git fetch origin observer
git checkout origin/observer -- routes/api.php routes/api/misc.php routes/api/users.php
php artisan route:clear
```

Comprobar, sin sesión; las dos deben responder **401**:
```sh
curl -s -o /dev/null -w "%{http_code}\n" -X POST -H "Accept: application/json" https://<dominio>/api/ai/training/test
curl -s -o /dev/null -w "%{http_code}\n" -H "Accept: application/json" https://<dominio>/api/users
```

- Probado (2026-12-17) sobre una copia del código del último pase (`5ce51bb`), con los mismos comandos: solo cambian las
  respuestas de esas rutas; dashboard, widgets, usuarios (web) y chat responden igual. Los archivos no dependen de código nuevo.
- Hasta el pase completo, quien no sea administrador seguirá viendo el botón "Consultando Datos" de VERA, pero le dará error.
- Revertir: `git checkout HEAD -- routes/api.php routes/api/misc.php routes/api/users.php` y `php artisan route:clear`.

---

## GLPI (copiar desde aquí)

**Asunto:** Observatorio: indicador "Requisitos y funciones", resumen general en el dashboard, detalle de cada rol con IA, exclusión de cursos presentados como oferta y más ofertas de Perú

**Descripción:** Se agrega el indicador "Requisitos y funciones" (qué piden las ofertas TI) con su historial y su
catálogo agrupado (los sinónimos se cuentan juntos y las funciones van por familia de roles). Se dejan
fuera de los indicadores los cursos de academias que se publican como si fueran empleos, y se traen más ofertas TI de
Perú y descripciones completas de reed. El dashboard principal muestra un resumen general (vacantes, tendencias, empresas,
países, fuentes, roles y carreras) con su desglose, y cada tarjeta de "Hallazgos por rol" explica qué hace el rol y cómo lo cubre ISIL. VERA y todos los indicadores pasan a
contar solo las ofertas confirmadas como TI (sin duplicadas ni cursos), por lo que algunos totales bajan. No se borra información.

### EN EL SERVIDOR WEB (desde la carpeta del proyecto)

1. Comprobar que el usuario de la base puede crear vistas (lo necesita la última migración del paso 4). Va primero: si falta
   el permiso, no se cambió nada todavía:
   ```sh
   php artisan tinker --execute="print_r(DB::select('SHOW GRANTS'));"
   ```
   Debe aparecer, sobre la base del observatorio (o sobre `*.*`), `ALL PRIVILEGES` o, en la lista, `CREATE VIEW` y
   `SHOW VIEW`. Si no aparece, **no seguir**: pedir al DBA que ejecute lo siguiente con un usuario
   administrador y repetir la comprobación:
   ```sql
   GRANT CREATE VIEW, SHOW VIEW ON `<base_observatorio>`.* TO '<usuario>'@'<host>';
   ```
   `<usuario>` y `<host>` son los que muestra la misma salida ("Grants for usuario@host").
2. Pausar el cron (`schedule:run` / `jobs:run-all`) y el worker de la cola `default`.
3. Traer el código (la primera línea suelta los archivos del arreglo urgente, si se aplicó):
   ```sh
   git checkout HEAD -- routes/api.php routes/api/misc.php routes/api/users.php
   git pull origin observer
   ```
4. Migraciones (una por una; crean tablas nuevas, y `000002_widen…` ajusta una columna de la primera; no hacen nada si ya
   están aplicadas):
   ```sh
   php artisan migrate --path=database/migrations/2026_12_09_000001_create_requirement_catalog_tables.php --force
   php artisan migrate --path=database/migrations/2026_12_09_000002_create_job_offer_extraction_tables.php --force
   php artisan migrate --path=database/migrations/2026_12_09_000003_create_requirement_indicator_period.php --force
   php artisan migrate --path=database/migrations/2026_12_14_000001_create_company_exclusions.php --force
   php artisan migrate --path=database/migrations/2026_12_14_000002_widen_requirement_items_type.php --force
   php artisan migrate --path=database/migrations/2026_12_17_000001_create_dashboard_summaries.php --force
   php artisan migrate --path=database/migrations/2026_12_17_000002_create_job_role_ai_details.php --force
   php artisan migrate --path=database/migrations/2026_12_17_000003_create_valid_ti_offers_and_vera_views.php --force
   ```
5. Compilar la interfaz:
   ```sh
   npm run build
   ```
6. Limpiar cachés y reiniciar la cola:
   ```sh
   php artisan optimize:clear
   php artisan queue:restart
   ```
7. Reactivar el worker de la cola `default`.
8. Exclusión de cursos presentados como oferta (primero la simulación; esperado ≈ 8 600 ofertas de 6 empresas):
   ```sh
   php artisan job-offers:apply-company-exclusions --dry-run
   php artisan job-offers:apply-company-exclusions --suspects
   ```
9. Ofertas TI de Perú en Computrabajo (largo; con log):
   ```sh
   nohup php artisan computrabajo:search-ti --country=pe > storage/logs/search_ti_pe_<fecha>.log 2>&1 &
   ```
   Esperar a que termine (`tail storage/logs/search_ti_pe_<fecha>.log`).
10. Descripción completa de reed de lo aún publicado (largo; ≈ 0,4 s por oferta; con log):
    ```sh
    nohup php artisan offers:backfill-text reed --limit=3000 > storage/logs/backfill_reed_<fecha>.log 2>&1 &
    ```
    Puede correr en paralelo con el paso 11.
11. Clasificar lo nuevo, rol de los títulos nuevos y duplicados (`<fecha>` = día de este pase, AAAA-MM-DD):
    ```sh
    php artisan ai:classify --kind=offers --since=<fecha> --dry-run
    php artisan ai:classify --kind=offers --since=<fecha>
    php artisan roles:classify --dry-run
    php artisan roles:classify
    php artisan job-offers:mark-duplicates
    ```
12. Importar las extracciones de requisitos (archivo de Drive, ver abajo):
    ```sh
    php artisan requirements:import-extractions storage/app/requirements/extracciones_20261214_155907.jsonl.gz --dry-run
    php artisan requirements:import-extractions storage/app/requirements/extracciones_20261214_155907.jsonl.gz
    ```
13. Extraer lo que falte en producción (Batch API, ≈ 0,5-1 USD):
    ```sh
    php artisan requirements:extract --dry-run
    php artisan requirements:extract --submit
    ```
14. Cargar el catálogo de requisitos y funciones (archivo de Drive; sin IA ni costo). Va después del paso 12, porque
    asigna las frases de las extracciones. La simulación debe decir ≈ 13 600 elementos nuevos y ≈ 65 000 variantes
    asignadas (menos si el paso 12 no encontró aquí todas las ofertas):
    ```sh
    php artisan requirements:catalog --load=storage/app/requirements/catalogo_20261215_170148.jsonl.gz --dry-run
    php artisan requirements:catalog --load=storage/app/requirements/catalogo_20261215_170148.jsonl.gz
    php artisan requirements:catalog --sync
    ```
15. Recalcular los rankings y todos los indicadores con el criterio único "solo ofertas confirmadas como TI" (≈ 20 min en
    local; con log):
    ```sh
    php artisan ranking:refresh-languages
    php artisan ranking:refresh-technologies
    php artisan ranking:refresh-certifications
    nohup php artisan indicators:refresh-all > storage/logs/refresh_all_<fecha>.log 2>&1 &
    ```
    Esperar a "Listo: … pasos" en el log. Los pasos "resumen actual" y "resumen total" llenan el resumen
    general de `/dashboard`; hasta entonces el dashboard se ve como antes, sin las tarjetas.
16. VERA: pasar sus consultas guardadas y los gráficos a las vistas con los filtros de los indicadores (≈ 1 minuto). Guarda
    los originales; `--rollback` los devuelve. Va después del paso 15, que calcula las ofertas válidas:
    ```sh
    php artisan vera:use-valid-views --dry-run
    php artisan vera:use-valid-views
    php artisan vera:check
    ```
    Enviar la salida de `vera:check`. Debe decir "5 de 5 cuadran".
17. Detalle con IA de los roles de "Hallazgos por rol" (llamadas directas, uno por uno; ≈ 0,30 USD y unos 10 minutos para
    los 93). Va después del paso 15, porque usa los datos recalculados. La segunda línea se puede repetir: solo genera los
    que falten.
    ```sh
    php artisan roles:ai-details --estimate
    nohup php artisan roles:ai-details > storage/logs/roles_ai_<fecha>.log 2>&1 &
    ```
    Esperar a "Listo: … generados, 0 con error" en el log. Si alguno falla, repetir el comando: solo genera los que falten.
18. Reactivar el cron. `jobs:run-all` incluye además `roles:ai-details --auto`: actualiza como mucho 10 roles por corrida
    y solo si sus datos cambiaron mucho (≈ 0,003 USD por rol). Desde este pase, `jobs:run-all` incluye `requirements:extract --daily` y
    `requirements:catalog --sync` (sin IA: suma las frases nuevas al catálogo). El primero recoge los lotes del
    día anterior (incluidos los del paso 13) y envía las ofertas nuevas con texto completo, como mucho 300 por corrida
    (`requirements_daily_max_offers` en `config/ai_classification.php`) y 200 por rol y semestre. Costo esperado:
    ≈ 0,05 USD/día (máximo ≈ 0,17 USD/día con el tope de 300).
19. Al día siguiente, comprobar que los lotes se recogieron (lo hace el cron; a mano solo si hace falta):
    ```sh
    php artisan requirements:extract --status
    ```
20. Con los lotes ya recogidos, agrupar las frases nuevas que no estaban en el catálogo (IA; revisar antes el costo
    con `--estimate`; si pasa de 1 USD, avisar antes de seguir):
    ```sh
    php artisan requirements:catalog --sync --estimate
    php artisan requirements:catalog --requisitos
    php artisan requirements:catalog --funciones
    ```
    Cuando termine el lote de funciones (minutos; repetir hasta que diga "asignadas"):
    ```sh
    php artisan requirements:catalog --collect
    php artisan indicators:refresh-all --only=requisitos
    ```

**No ejecutar config:cache, route:cache ni optimize. Sin cambios en .env.**

---

## SIGUIENTE PASE: solo después de "pase ejecutado"

Commits locales, sin push: **no están en `origin/observer`** y no forman parte de los pasos de arriba. Al confirmarse el pase
anterior: push, y esta sección pasa a ser el GLPI.

**Asunto:** Observatorio: Hallazgos por rol, reclasificación al cambiar el catálogo, rol de los títulos generales y Excel con habilidades

**Descripción:** Al guardar cambios del catálogo de roles, la IA vuelve a clasificar solo los títulos afectados. Las ofertas con
título muy general ("Senior Engineer") reciben su rol a partir de la descripción. El Excel de cada rol incluye las habilidades y
respeta la búsqueda. El pie de la página indica si el catálogo está en revisión por I+D. No se borra información.

1. Pausar el cron (`schedule:run` / `jobs:run-all`) y el worker de la cola `default`.
2. Código, migración (una tabla nueva, vacía), interfaz y cachés:
   ```sh
   git pull origin observer
   php artisan migrate --path=database/migrations/2026_12_29_000001_create_job_role_offer_assignments.php --force
   npm run build
   php artisan optimize:clear
   php artisan queue:restart
   ```
3. Reactivar el worker de la cola `default` (la reclasificación corre ahí).
4. Respaldo de las asignaciones de rol, antes de que I+D cargue el catálogo revisado (se restaura con `roles:import-assignments`):
   ```sh
   php artisan roles:export-assignments --file=storage/app/roles_antes_<fecha>.jsonl.gz
   ```
5. Rol de las ofertas con título general que tienen descripción (en local: 1 356 ofertas, 0,17 USD; unos 10 minutos):
   ```sh
   php artisan roles:classify --dry-run --max-offers=5000
   nohup php artisan roles:classify --max-offers=5000 > storage/logs/roles_genericos_<fecha>.log 2>&1 &
   ```
   Al terminar, el log muestra la tabla "Ofertas genéricas" con 0 peticiones con error. Si hay errores, repetir: solo envía lo que falta.
6. Pendientes por cambios del catálogo ya guardados. Si I+D no lo ha cambiado, debe decir 0 títulos:
   ```sh
   php artisan roles:reclassify --dry-run
   ```
   Si hay títulos, `php artisan roles:reclassify` los encola (el costo sale en la simulación).
7. Recalcular:
   ```sh
   nohup php artisan indicators:refresh-all --only=ofertas_validas --only=roles --only=requisitos --only=resumen > storage/logs/refresh_roles_<fecha>.log 2>&1 &
   ```
8. Reactivar el cron. `jobs:run-all` incluye además `roles:reclassify` (sin pendientes no hace nada) y `roles:classify` revisa
   hasta 300 ofertas con título general por corrida (≈ 0,04 USD como máximo).

**Sin cambios en .env. No ejecutar config:cache, route:cache ni optimize.**

Verificación:
```sql
SELECT COUNT(*) revisadas, SUM(job_role_id IS NOT NULL) con_rol FROM job_role_offer_assignments;   -- en local 1 356 y 1 314
```
En la web: Hallazgos por rol → un rol → buscar un título → "Descargar Excel" trae solo esos títulos y la hoja "Habilidades". El pie
dice "Catálogo de roles en revisión por I+D". Al cargar el Excel del catálogo se ve cuántos títulos se reclasificarán y su costo;
al terminar, el log dice "[ROLES] Reclasificación terminada".

---

## Archivos a subir a Drive

| Archivo | Ruta en el servidor |
|---|---|
| `extracciones_20261214_155907.jsonl.gz` (2,1 MB, 7 620 extracciones v2.2; local: `storage/app/requirements/`) | `storage/app/requirements/extracciones_20261214_155907.jsonl.gz` |
| `catalogo_20261215_170148.jsonl.gz` (2,7 MB, catálogo: 13 610 elementos y 64 967 variantes; local: `storage/app/requirements/`) | `storage/app/requirements/catalogo_20261215_170148.jsonl.gz` |

## Clasificación del histórico

Ya está aplicada en producción (`ai:apply-staging`, inicios de diciembre): los indicadores filtran directamente por
`job_offers.ti_status = 'ti'`. Para confirmarlo, `pendiente` debe ser una cantidad pequeña:
`SELECT ti_status, COUNT(*) FROM job_offers WHERE duplicate_of_id IS NULL GROUP BY ti_status;`

## Lo hago yo desde la web

- **Detalle de los roles:** Indicadores → Hallazgos por rol → "Ver detalle" → "Editar": I+D revisa y corrige los textos. Lo
  corregido no se pierde al regenerar.
- **Catálogo de requisitos y funciones:** Indicadores → Requisitos y funciones → "Catálogo (I+D)": descargar el Excel,
  pasarlo a I+D, subirlo revisado ("Ver cambios" y luego "Aplicar cambios") y recalcular con
  `indicators:refresh-all --only=requisitos`.
- **Prompt de clasificación de ofertas:** Clasificación con IA → Ofertas → Editar instrucciones: pegar el texto de
  `database/data/ai_prompts/ofertas_v3_formacion.txt` (regla de cursos y trainee), probar con el botón de prueba y
  activar. Antes del paso 11 si se quiere que lo nuevo ya use la regla.
- **Exclusión por empresa:** Ofertas de Empleo → Exclusión por empresa: revisar la pestaña Sospechosas cada cierto
  tiempo; agregar una empresa y "Aplicar", luego `indicators:refresh-all`.

## Verificación

```sql
SELECT e.company, COUNT(m.job_offer_id) marcadas FROM job_offer_company_exclusions e
  LEFT JOIN job_offer_company_exclusion_marks m ON m.exclusion_id = e.id AND m.reverted_at IS NULL GROUP BY e.id;
SELECT prompt_version, origin, COUNT(*) FROM job_offer_extractions GROUP BY 1, 2;      -- v2.2 historico ≈ 7 600
SELECT year, period, COUNT(*) FROM requirement_indicator_period GROUP BY 1, 2;        -- 6 semestres
SELECT class, COUNT(*) elementos, SUM(entity_id IS NOT NULL) con_entidad FROM requirement_items GROUP BY class;
  -- requisito ≈ 13 150 (≈ 235 con entidad) · funcion = 460
SELECT class, COUNT(*) variantes, SUM(item_id IS NULL) sin_elemento FROM requirement_item_aliases GROUP BY class;
SELECT COUNT(*) filas, SUM(item_id IS NOT NULL) con_elemento FROM requirement_indicator_period;   -- más del 80 % con elemento
```

```sql
SELECT scope, year, period, calculated_at FROM dashboard_summaries;                   -- 2 filas: actual y total
```

```sql
SELECT COUNT(*) ofertas_validas FROM valid_ti_offers;                                  -- igual que Vacantes TI, todo el histórico
SELECT target, status, COUNT(*) FROM vera_sql_backups GROUP BY target, status;         -- revisar = consultas antiguas sin uso
SELECT COUNT(*) roles, SUM(cost_usd) usd, SUM(manual IS NOT NULL) corregidos FROM job_role_ai_details;   -- 93 roles
```

En la web: `/dashboard` muestra "Resumen general" con 10 tarjetas y cada una abre su desglose. Indicadores → Roles y competencias → "Requisitos y funciones" carga con datos; "Python" abre el panel con
ofertas de ejemplo, la pestaña Funciones muestra funciones agrupadas y "Descargar Excel" funciona.

## Detalle

- Cifras que cambian con el criterio único (aviso a I+D): `docs/produccion/nuevos_indicadores/08_criterio_unico_cifras.md`.
- Requisitos y funciones: `docs/produccion/nuevos_indicadores/05_requisitos_funciones_propuesta.md`.
- Cursos presentados como oferta: `docs/produccion/nuevos_indicadores/06_cursos_como_oferta.md`.
- Reversión de la exclusión: desactivar las empresas en la página y "Aplicar", o
  `php artisan job-offers:apply-company-exclusions --revert-all`, y `indicators:refresh-all`.
