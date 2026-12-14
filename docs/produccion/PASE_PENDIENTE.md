# Pase pendiente a producción

Todo lo que falta desde el último pase (fuentes nuevas, 07/12). Rama `observer`. Se actualiza en el mismo commit que
agrega una migración, comando o paso; al enviarse, su contenido pasa a `docs/produccion/pases/AAAA-MM-DD.md`.

---

## GLPI (copiar desde aquí)

**Asunto:** Observatorio: indicador "Requisitos y funciones", exclusión de cursos presentados como oferta y más ofertas de Perú

**Descripción:** Se agrega el indicador "Requisitos y funciones" (qué piden las ofertas TI) con su historial. Se dejan
fuera de los indicadores los cursos de academias que se publican como si fueran empleos, y se traen más ofertas TI de
Perú y descripciones completas de reed. No se borra información.

### EN EL SERVIDOR WEB (desde la carpeta del proyecto)

1. Pausar el cron (`schedule:run` / `jobs:run-all`) y el worker de la cola `default`.
2. Traer el código:
   ```sh
   git pull origin observer
   ```
3. Migraciones (una por una; solo crean tablas nuevas):
   ```sh
   php artisan migrate --path=database/migrations/2026_12_09_000001_create_requirement_catalog_tables.php --force
   php artisan migrate --path=database/migrations/2026_12_09_000002_create_job_offer_extraction_tables.php --force
   php artisan migrate --path=database/migrations/2026_12_09_000003_create_requirement_indicator_period.php --force
   php artisan migrate --path=database/migrations/2026_12_14_000001_create_company_exclusions.php --force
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
13. Recalcular todo (≈ 17 min en local; con log):
    ```sh
    nohup php artisan indicators:refresh-all > storage/logs/refresh_all_<fecha>.log 2>&1 &
    ```
    Esperar a "Listo: … pasos" en el log.
14. Reactivar el cron. Desde este pase, `jobs:run-all` incluye `requirements:extract --daily`: recoge los lotes del
    día anterior (incluidos los del paso 12) y envía las ofertas nuevas con texto completo, como mucho 300 por corrida
    (`requirements_daily_max_offers` en `config/ai_classification.php`) y 200 por rol y semestre. Costo esperado:
    ≈ 0,05 USD/día (máximo ≈ 0,17 USD/día con el tope de 300).
15. Al día siguiente, comprobar que los lotes se recogieron (lo hace el cron; a mano solo si hace falta):
    ```sh
    php artisan requirements:extract --status
    ```

**No ejecutar config:cache, route:cache ni optimize. Sin cambios en .env.**

---

## Archivos a subir a Drive

| Archivo | Ruta en el servidor |
|---|---|
| `extracciones_20261214_155907.jsonl.gz` (2,1 MB, 7 620 extracciones v2.2; local: `storage/app/requirements/`) | `storage/app/requirements/extracciones_20261214_155907.jsonl.gz` |

## Lo hago yo desde la web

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
```

En la web: Indicadores → Roles y competencias → "Requisitos y funciones" carga con datos.

## Detalle

- Requisitos y funciones: `docs/produccion/nuevos_indicadores/05_requisitos_funciones_propuesta.md`.
- Cursos presentados como oferta: `docs/produccion/nuevos_indicadores/06_cursos_como_oferta.md`.
- Reversión de la exclusión: desactivar las empresas en la página y "Aplicar", o
  `php artisan job-offers:apply-company-exclusions --revert-all`, y `indicators:refresh-all`.
