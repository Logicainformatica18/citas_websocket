# Pase pendiente a producción

Todo lo que falta desde el último pase (fuentes nuevas, 07/12). Rama `observer`. Se actualiza en el mismo commit que
agrega una migración, comando o paso; al enviarse, su contenido pasa a `docs/produccion/pases/AAAA-MM-DD.md`.

---

## URGENTE: puede ir hoy, antes del pase (1 minuto)

**Asunto:** Observatorio: cerrar rutas que ejecutan consultas SQL sin iniciar sesión

Producción tiene abiertas `/api/ai/training/start`, `/test` y `/finalize` (ejecutan SQL) y `/api/ai/chat`, `/suggestions`,
`/voice/*` y `/file/analyze` (gastan crédito de IA). Se reemplaza un solo archivo; sin migraciones ni compilación:

```sh
git fetch origin observer
git checkout 451005e -- routes/api.php
php artisan route:clear
```

Comprobar, sin sesión; debe responder **401**:
```sh
curl -s -o /dev/null -w "%{http_code}\n" -X POST -H "Accept: application/json" https://<dominio>/api/ai/training/test
```

Si se aplicó, antes del `git pull` del pase completo (paso 2) hay que soltar ese archivo:
`git checkout HEAD -- routes/api.php`.

---

## GLPI (copiar desde aquí)

**Asunto:** Observatorio: indicador "Requisitos y funciones", resumen general en el dashboard, detalle de cada rol con IA, exclusión de cursos presentados como oferta y más ofertas de Perú

**Descripción:** Se agrega el indicador "Requisitos y funciones" (qué piden las ofertas TI) con su historial y su
catálogo agrupado (los sinónimos se cuentan juntos y las funciones van por familia de roles). Se dejan
fuera de los indicadores los cursos de academias que se publican como si fueran empleos, y se traen más ofertas TI de
Perú y descripciones completas de reed. El dashboard principal muestra un resumen general (vacantes, tendencias, empresas,
países, fuentes, roles y carreras) con su desglose, y cada tarjeta de "Hallazgos por rol" explica qué hace el rol y cómo lo cubre ISIL. No se borra información.

### EN EL SERVIDOR WEB (desde la carpeta del proyecto)

1. Pausar el cron (`schedule:run` / `jobs:run-all`) y el worker de la cola `default`.
2. Traer el código:
   ```sh
   git pull origin observer
   ```
3. Migraciones (una por una; crean tablas nuevas, y `000002_widen…` ajusta una columna de la primera; no hacen nada si ya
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
4. Compilar la interfaz:
   ```sh
   npm run build
   ```
5. Limpiar cachés y reiniciar la cola:
   ```sh
   php artisan optimize:clear
   php artisan queue:restart
   ```
6. Reactivar el worker de la cola `default`.
7. Exclusión de cursos presentados como oferta (primero la simulación; esperado ≈ 8 600 ofertas de 6 empresas):
   ```sh
   php artisan job-offers:apply-company-exclusions --dry-run
   php artisan job-offers:apply-company-exclusions --suspects
   ```
8. Ofertas TI de Perú en Computrabajo (largo; con log):
   ```sh
   nohup php artisan computrabajo:search-ti --country=pe > storage/logs/search_ti_pe_<fecha>.log 2>&1 &
   ```
   Esperar a que termine (`tail storage/logs/search_ti_pe_<fecha>.log`).
9. Descripción completa de reed de lo aún publicado (largo; ≈ 0,4 s por oferta; con log):
   ```sh
   nohup php artisan offers:backfill-text reed --limit=3000 > storage/logs/backfill_reed_<fecha>.log 2>&1 &
   ```
   Puede correr en paralelo con el paso 10.
10. Clasificar lo nuevo, rol de los títulos nuevos y duplicados (`<fecha>` = día de este pase, AAAA-MM-DD):
    ```sh
    php artisan ai:classify --kind=offers --since=<fecha> --dry-run
    php artisan ai:classify --kind=offers --since=<fecha>
    php artisan roles:classify --dry-run
    php artisan roles:classify
    php artisan job-offers:mark-duplicates
    ```
11. Importar las extracciones de requisitos (archivo de Drive, ver abajo):
    ```sh
    php artisan requirements:import-extractions storage/app/requirements/extracciones_20261214_155907.jsonl.gz --dry-run
    php artisan requirements:import-extractions storage/app/requirements/extracciones_20261214_155907.jsonl.gz
    ```
12. Extraer lo que falte en producción (Batch API, ≈ 0,5-1 USD):
    ```sh
    php artisan requirements:extract --dry-run
    php artisan requirements:extract --submit
    ```
13. Cargar el catálogo de requisitos y funciones (archivo de Drive; sin IA ni costo). Va después del paso 11, porque
    asigna las frases de las extracciones. La simulación debe decir ≈ 13 600 elementos nuevos y ≈ 65 000 variantes
    asignadas (menos si el paso 11 no encontró aquí todas las ofertas):
    ```sh
    php artisan requirements:catalog --load=storage/app/requirements/catalogo_20261215_170148.jsonl.gz --dry-run
    php artisan requirements:catalog --load=storage/app/requirements/catalogo_20261215_170148.jsonl.gz
    php artisan requirements:catalog --sync
    ```
14. Recalcular todo (≈ 17 min en local; con log):
    ```sh
    nohup php artisan indicators:refresh-all > storage/logs/refresh_all_<fecha>.log 2>&1 &
    ```
    Esperar a "Listo: … pasos" en el log. Los dos últimos pasos ("resumen actual" y "resumen total") llenan el resumen
    general de `/dashboard`; hasta entonces el dashboard se ve como antes, sin las tarjetas.
15. VERA: pasar sus consultas guardadas y los gráficos a las vistas con los filtros de los indicadores (≈ 1 minuto). Guarda
    los originales; `--rollback` los devuelve. Va después del paso 14, que calcula las ofertas válidas:
    ```sh
    php artisan vera:use-valid-views --dry-run
    php artisan vera:use-valid-views
    php artisan vera:check
    ```
    Enviar la salida de `vera:check`. Hasta unificar el criterio de los rankings, "Top 5 lenguajes" puede diferir un poco.
16. Detalle con IA de los roles de "Hallazgos por rol" (llamadas directas, uno por uno; ≈ 0,30 USD y unos 10 minutos para
    los 93). Va después del paso 14, porque usa los datos recalculados. La segunda línea se puede repetir: solo genera los
    que falten.
    ```sh
    php artisan roles:ai-details --estimate
    nohup php artisan roles:ai-details > storage/logs/roles_ai_<fecha>.log 2>&1 &
    ```
    Esperar a "Listo: … generados, 0 con error" en el log. Si alguno falla, repetir el comando: solo genera los que falten.
17. Reactivar el cron. `jobs:run-all` incluye además `roles:ai-details --auto`: actualiza como mucho 10 roles por corrida
    y solo si sus datos cambiaron mucho (≈ 0,003 USD por rol). Desde este pase, `jobs:run-all` incluye `requirements:extract --daily` y
    `requirements:catalog --sync` (sin IA: suma las frases nuevas al catálogo). El primero recoge los lotes del
    día anterior (incluidos los del paso 12) y envía las ofertas nuevas con texto completo, como mucho 300 por corrida
    (`requirements_daily_max_offers` en `config/ai_classification.php`) y 200 por rol y semestre. Costo esperado:
    ≈ 0,05 USD/día (máximo ≈ 0,17 USD/día con el tope de 300).
18. Al día siguiente, comprobar que los lotes se recogieron (lo hace el cron; a mano solo si hace falta):
    ```sh
    php artisan requirements:extract --status
    ```
19. Con los lotes ya recogidos, agrupar las frases nuevas que no estaban en el catálogo (IA; revisar antes el costo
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

## Archivos a subir a Drive

| Archivo | Ruta en el servidor |
|---|---|
| `extracciones_20261214_155907.jsonl.gz` (2,1 MB, 7 620 extracciones v2.2; local: `storage/app/requirements/`) | `storage/app/requirements/extracciones_20261214_155907.jsonl.gz` |
| `catalogo_20261215_170148.jsonl.gz` (2,7 MB, catálogo: 13 610 elementos y 64 967 variantes; local: `storage/app/requirements/`) | `storage/app/requirements/catalogo_20261215_170148.jsonl.gz` |

## DBA: antes del paso 3

- La migración `2026_12_17_000003` crea vistas: el usuario de la aplicación necesita el permiso `CREATE VIEW` (y `SHOW VIEW`):
  `SHOW GRANTS FOR CURRENT_USER();`. Si falta: `GRANT CREATE VIEW, SHOW VIEW ON <base_observatorio>.* TO '<usuario>'@'<host>';`
- Comprobar cuántas ofertas siguen sin clasificar. Las tarjetas y VERA solo cuentan las confirmadas como TI:
  `SELECT ti_status, COUNT(*) FROM job_offers WHERE duplicate_of_id IS NULL GROUP BY ti_status;`
  Si `pendiente` tiene decenas de miles, falta aplicar el histórico (`clasificacion_ia/STAGING.md`, sección c) antes del paso 14.

## Lo hago yo desde la web

- **Detalle de los roles:** Indicadores → Hallazgos por rol → "Ver detalle" → "Editar": I+D revisa y corrige los textos. Lo
  corregido no se pierde al regenerar.
- **Catálogo de requisitos y funciones:** Indicadores → Requisitos y funciones → "Catálogo (I+D)": descargar el Excel,
  pasarlo a I+D, subirlo revisado ("Ver cambios" y luego "Aplicar cambios") y recalcular con
  `indicators:refresh-all --only=requisitos`.
- **Prompt de clasificación de ofertas:** Clasificación con IA → Ofertas → Editar instrucciones: pegar el texto de
  `database/data/ai_prompts/ofertas_v3_formacion.txt` (regla de cursos y trainee), probar con el botón de prueba y
  activar. Antes del paso 10 si se quiere que lo nuevo ya use la regla.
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

- Requisitos y funciones: `docs/produccion/nuevos_indicadores/05_requisitos_funciones_propuesta.md`.
- Cursos presentados como oferta: `docs/produccion/nuevos_indicadores/06_cursos_como_oferta.md`.
- Reversión de la exclusión: desactivar las empresas en la página y "Aplicar", o
  `php artisan job-offers:apply-company-exclusions --revert-all`, y `indicators:refresh-all`.
