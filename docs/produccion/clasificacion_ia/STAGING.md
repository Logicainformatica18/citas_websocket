# Clasificación del histórico en STAGING (local) y cruce en producción

Detalle técnico y decisiones: `docs/produccion/PLAN_RANKINGS.md`, Bloque 11.

**Idea:** el histórico se clasifica con la IA en una **copia local** de producción, **sin modificar `job_offers` ni
`entity_trends`**: los resultados quedan solo en cuatro tablas `ai_staging_*`. Se revisan en el módulo, se exportan con
`mysqldump` y en producción el DBA importa **solo esas cuatro tablas**. Después, `ai:apply-staging` las cruza con la base
**en vivo**. **Nunca** se restaura `job_offers` ni la base desde local.

| Tabla | Qué guarda | Cómo se cruza en producción |
|---|---|---|
| `ai_staging_title_results` | Decisión por título (clave normalizada), con motivo, confianza, versión del prompt, modelo, pasada y fecha | Pasa a `ai_title_classifications` si el título no tiene decisión allí. La heredan **todas** las ofertas pendientes con ese título, también las que entraron después del respaldo |
| `ai_staging_offer_results` | Ofertas de títulos generales o dudosos, clasificadas una por una con su descripción (y la regla "título general sin descripción") | Solo si coinciden el **id** y el **título exacto**, y la oferta sigue pendiente |
| `ai_staging_trend_results` | Reportes de tendencia: reglas (gpt-search, cursos, perfiles, empleo, portadas, sitemaps) e IA | Solo si coinciden el **id** y la **URL exacta**, y el reporte sigue pendiente |
| `ai_staging_prompt_versions` | Copia de las versiones de prompt usadas | Se cargan en `ai_prompt_versions` si no existen (mismo tipo, texto y modelo). La que estaba activa en local queda activa |

Nunca se pisa una decisión manual, una de palabra clave ni nada ya clasificado. `ai:apply-staging` es idempotente:
ejecutarlo dos veces no cambia nada la segunda vez.

---

## a) Ahora, en la copia local

Base local: `observatorio` (copia de producción del 2026-11-25). Mientras dure el staging, no correr `jobs:run-all` ni los
scrapers sobre esta copia.

1. Migración, una sola vez (ya ejecutada en local el 2026-11-29):
   ```sh
   php artisan migrate --path=database/migrations/2026_11_29_000001_create_ai_staging_tables.php --force
   ```
2. Revisar que la versión activa del prompt de ofertas sea la **v2**: en el módulo, Prompts y versiones (regla 5: "el área
   o sector del título no cambia la clase"). Después, ver el costo estimado (no envía nada):
   ```sh
   php artisan ai:classify-history --staging --dry-run
   ```
3. Enviar (una vez). `--keyword-review` agrega la revisión de las ofertas excluidas por palabra clave, agrupadas por
   título. Sirve **solo para detectar falsos positivos** de las keywords: el resultado queda en
   `ai_staging_keyword_review`, no cambia ninguna oferta, `ai:apply-staging` no lo usa y no se exporta. Requiere la
   migración `2026_11_29_000002_create_ai_staging_keyword_review`, que solo se ejecuta en local. Usar lotes de 500
   peticiones para no pasar el límite de tokens en cola de la cuenta:
   ```sh
   php artisan ai:classify-history --staging --submit --keyword-review --max-requests=500 --max-in-flight=3
   ```
4. Recoger. La Batch API responde en menos de 24 horas, normalmente en minutos u horas. Repetir hasta que diga
   `Lotes de staging en curso: 0`. Cada `--collect` también envía lo que falte: los siguientes paquetes (máximo 3 a la vez),
   la segunda pasada con la descripción, LinkedIn y, al final, la revisión de keywords si se pidió en el `--submit`.
   ```sh
   php artisan ai:classify-history --staging --collect --max-requests=500 --max-in-flight=3
   ```
   En PowerShell, cada 10 minutos hasta terminar:
   ```powershell
   do { php artisan ai:classify-history --staging --collect --max-requests=500 --max-in-flight=3 | Tee-Object -Variable o; if ($o -match 'en curso: 0') { break }; Start-Sleep 600 } while ($true)
   ```
   Termina cuando `ai:classify-history --staging --dry-run` muestra `titles`, `offers_with_description` y `to_ai` en 0.
   Si un lote falla por el límite de tokens en cola de la cuenta, se vuelve a enviar solo en el siguiente `--collect`. Se
   puede bajar el tamaño con `--max-requests=500 --max-in-flight=1`.
5. Revisar los resultados:
   - Módulo **Clasificación con IA → Resultados en staging**: totales, títulos con motivo y confianza, dudosas, ejemplos al
     azar y cuántas ofertas y tendencias cambiarían. La sección **"Excluidas por palabra clave que parecen de TI"** lista
     esos títulos con la palabra clave que los excluyó, el motivo de la IA y cuántas ofertas tiene cada uno (primero los que
     tienen más). Las excepciones se agregan, si corresponde, en el módulo "Exclusión por título".
   - Efecto contra la copia local (no escribe nada):
     ```sh
     php artisan ai:apply-staging --dry-run
     ```
6. Exportar SOLO las tablas de staging. Este es el archivo que se entrega al DBA:
   ```sh
   "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysqldump.exe" -u root -p --single-transaction --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 --skip-triggers --result-file=staging_clasificacion_ia.sql observatorio ai_staging_prompt_versions ai_staging_title_results ai_staging_offer_results ai_staging_trend_results
   ```
   El archivo crea o reemplaza solo esas cuatro tablas (trae `DROP TABLE IF EXISTS` + `CREATE TABLE` + datos). En la prueba,
   35 810 filas ocuparon 7,8 MB; con el histórico completo son 272 764 filas (158 815 títulos, 18 436 ofertas, 95 511 tendencias, 2 prompts).

## b) El lunes, en local: respaldo nuevo de producción + prueba del cruce

1. **Antes de restaurar**, tener a mano el `staging_clasificacion_ia.sql` del paso a6. Restaurar en una base **nueva**, sin
   pisar `observatorio`, donde está el staging:
   ```sh
   mysql -u root -p -e "CREATE DATABASE observatorio_lunes CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   mysql -u root -p --default-character-set=utf8mb4 observatorio_lunes < respaldo_produccion.sql
   ```
2. Apuntar la aplicación a esa base: `DB_DATABASE=observatorio_lunes` en el `.env` (o `$env:DB_DATABASE='observatorio_lunes'`
   en la sesión de PowerShell) y ejecutar `php artisan config:clear`.
3. Dejarla como quedará producción tras el despliegue: las **12 migraciones** del paso 5 de `GLPI_CONSOLIDADO.md` (si
   producción ya tiene alguna, esa no hace nada). Si el respaldo es anterior al despliegue, también los pasos 8 y 9 de
   ese documento (`job-offers:apply-title-exclusions`).
4. Importar el staging:
   ```sh
   mysql -u root -p --default-character-set=utf8mb4 observatorio_lunes < staging_clasificacion_ia.sql
   ```
5. Cruce en seco: cuántas ofertas y tendencias se actualizarían por estado y cuántas quedan pendientes.
   ```sh
   php artisan ai:apply-staging --dry-run
   ```
6. Cruce real, y otra vez para comprobar que la segunda no cambia nada (todo `changes` en 0):
   ```sh
   php artisan ai:apply-staging
   php artisan ai:apply-staging
   ```
7. Lo que sigue pendiente (ofertas nuevas desde el 25-nov, títulos no vistos) lo toma la clasificación normal:
   ```sh
   php artisan ai:classify-history --dry-run
   ```
8. Rankings e indicadores, para ver el efecto:
   ```sh
   php artisan ranking:refresh-languages
   php artisan ranking:refresh-technologies
   php artisan ranking:refresh-certifications
   php artisan indicators:refresh-all
   ```
9. Al terminar, devolver `DB_DATABASE` a la base de trabajo y ejecutar `php artisan config:clear`.

## c) Producción (GLPI)

**DBA**
1. Respaldo completo (`mysqldump --single-transaction`).
2. Importar el archivo entregado, **después** de que el operador ejecute la migración del paso 1 (crea o reemplaza solo
   las cuatro tablas `ai_staging_*`; no toca ninguna otra):
   ```sh
   mysql -u <usuario> -p --default-character-set=utf8mb4 <base_observatorio> < staging_clasificacion_ia.sql
   ```
3. Comprobar los conteos, que deben coincidir con los informados al entregar el archivo:
   ```sql
   SELECT (SELECT COUNT(*) FROM ai_staging_title_results) titulos, (SELECT COUNT(*) FROM ai_staging_offer_results) ofertas,
          (SELECT COUNT(*) FROM ai_staging_trend_results) tendencias, (SELECT COUNT(*) FROM ai_staging_prompt_versions) prompts;
   ```

**Operador** (servidor de la aplicación, desde la carpeta del proyecto)
1. Migración, si no se ejecutó con el despliegue consolidado (es la n.º 12 de su paso 5; idempotente):
   ```sh
   php artisan migrate --path=database/migrations/2026_11_29_000001_create_ai_staging_tables.php --force
   ```
2. (DBA: importar el staging.) Después, en seco. **Enviar la salida al área usuaria:**
   ```sh
   php artisan ai:apply-staging --dry-run
   ```
3. Aplicar. Con la prueba de 36 mil filas tardó 11 s. Registra la corrida en `ai_runs` y en cada fila de staging
   (`apply_status`: aplicada, no_coincide o ya_clasificada):
   ```sh
   php artisan ai:apply-staging
   ```
4. Rankings e indicadores:
   ```sh
   php artisan ranking:refresh-languages
   php artisan ranking:refresh-technologies
   php artisan ranking:refresh-certifications
   php artisan indicators:refresh-all
   ```
5. Lo que siga pendiente, **solo con la confirmación del costo**: primero en seco, luego el envío normal (sin `--staging`):
   ```sh
   php artisan ai:classify-history --dry-run
   php artisan ai:classify-history --submit
   ```

**Reversión del cruce:** las decisiones aplicadas tienen `ai_classification_results.run_id` = id de la corrida de
`ai:apply-staging`. Para volver a pendiente, con `<run>` = ese id:
```sql
UPDATE job_offers jo JOIN ai_classification_results r ON r.id = jo.ti_result_id
   SET jo.ti_status = 'pendiente', jo.ti_origin = NULL, jo.ti_result_id = NULL WHERE r.run_id = <run> AND jo.ti_origin = 'ia';
UPDATE entity_trends et JOIN ai_classification_results r ON r.id = et.ai_result_id
   SET et.relevance_status = 'pendiente', et.relevance_origin = NULL, et.ai_result_id = NULL WHERE r.run_id = <run>;
DELETE tc FROM ai_title_classifications tc JOIN ai_classification_results r ON r.id = tc.result_id WHERE r.run_id = <run> AND tc.origin = 'ia';
```
Después, los tres `ranking:refresh-*` e `indicators:refresh-all`.
