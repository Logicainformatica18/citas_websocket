# GLPI — Hallazgos por rol con todo el histórico, metodologías y tipos de entidad (QA y PROD)

**Rama:** `observer` (último commit incluido: ver `git log -1` tras el `git pull`).
**Prerrequisito:** `docs/produccion/GLPI_CONSOLIDADO.md` aplicado. Si aún no, se aplica primero: incluye las tablas de
roles (`2026_12_01_000001`, `2026_12_02_000001`), que este ticket vuelve a listar por si acaso (si ya están, `migrate`
no hace nada).

**Qué lleva:**
1. Código: página "Hallazgos por rol" con todo el histórico (cobertura ≈ 96 % y variación frente al semestre anterior),
   aviso de catálogo en revisión, habilidades por tipo; comandos nuevos `entities:change-type`,
   `roles:export-assignments` y `roles:import-assignments`; `entities:exclude-associations --type=methodologies`.
   Panel de detalle de cada rol (clic en la tarjeta; `?role=slug`): títulos agrupados con búsqueda y paginación,
   portal, país, habilidades completas y Excel; "Sin rol asignado" y "Ver catálogo completo".
2. Rol por título del histórico (89 515 títulos clasificados en local con la Batch API): se importa a
   `job_role_title_assignments`. **No modifica `job_offers`**: el rol se resuelve por `title_key` al precalcular.
3. Reglas del detector para metodologías y exclusión de las asociaciones de metodologías que el texto de la oferta no
   menciona (no borra: quedan en `entity_association_exclusions`).
4. Tipos de entidad: ISO 27001, CompTIA y SANS → certificación; JSON y XML → tecnología; Cisco Systems inactiva.
5. Recalcular entidades activas, rankings e indicadores.

Mismos pasos en **QA** y luego en **PROD**. Anotar los tiempos en QA.

---

## ⚠️ Importante

- **NUNCA ejecutar `php artisan migrate` sin `--path`.** Solo el comando del paso 4 (una migración nueva: un índice).
- **No ejecutar** `php artisan config:cache`, `route:cache` ni `optimize`.
- No correr `jobs:run-all` ni los scrapers desde el paso 3 hasta el paso 13.
- No hay variables nuevas en `.env` ni Jobs o colas nuevas. Nada borra datos.

## DBA (antes del despliegue)

1. Respaldo de las tablas que se modifican:
   ```sh
   mysqldump --single-transaction <base> market_entities market_entity_aliases entity_association_exclusions \
     certification_job technology_job certifications technologies languages methodologies \
     job_role_title_assignments > respaldo_roles_metodologias_<fecha>.sql
   ```
2. Recomendado (si no se hizo con el consolidado): `innodb_buffer_pool_size` ≥ 4 GB.

## Operador (servidor de la aplicación, desde la carpeta del proyecto)

### Código

1. ```sh
   git pull origin observer
   ```
2. ```sh
   npm run build
   ```
   (`composer install --no-dev` solo si cambió `composer.lock`.)
3. Detener `jobs:run-all` y los scrapers (cron o tareas programadas) hasta el paso 13.

### Migraciones

4. ```sh
   php artisan migrate --path=database/migrations/2026_12_01_000001_create_job_roles_tables.php --path=database/migrations/2026_12_02_000001_create_job_role_assignment_tables.php --path=database/migrations/2026_12_03_000001_add_role_index_to_indicator_facts.php --force
   ```
   Idempotentes; las dos primeras ya están si se aplicó el consolidado. La nueva, `2026_12_03_000001`, solo agrega el
   índice `idx_if_ind_period_role` (indicator, year, period, role_id) a `indicator_facts` (INPLACE, LOCK=NONE; en local,
   1 s): sin él, el panel de un rol tarda ≈ 300 ms en vez de 20-90 ms.

### Metodologías: reglas del detector y exclusión de asociaciones sin mención

5. Reglas (idempotente; 51 reglas con nota `[seed metodologias]`):
   ```sh
   mysql -h <host> -u <usuario> -p <base> < docs/produccion/nuevos_indicadores/01_matcher_aliases_metodologias.sql
   ```
6. Exclusión (primero la simulación; en local, ≈ 3 min para 295 734 asociaciones):
   ```sh
   php artisan entities:exclude-associations --type=methodologies --dry-run
   php artisan entities:exclude-associations --type=methodologies
   ```
   Esperado (proporción, según la copia local): ≈ 98 % excluidas; DevOps, Agile, Scrum y Kanban conservan datos.

### Tipos de entidad (después del paso 6, para copiar solo lo confirmado)

7. ```sh
   php artisan entities:change-type iso-27001 certification --from=methodology
   php artisan entities:change-type comptia certification --from=methodology
   php artisan entities:change-type sans certification --from=methodology
   php artisan entities:change-type json technology --from=language
   php artisan entities:change-type xml technology --from=language
   ```
   Idempotente: una segunda ejecución responde "ya es …". Puede agregar `--dry-run` para ver antes qué haría.
8. Cisco Systems inactiva:
   ```sh
   php artisan tinker --execute="echo DB::table('market_entities')->where('slug','cisco-systems')->where('entity_type','methodology')->update(['is_active'=>0,'inactive_reason'=>'No es una metodología (fabricante). Revisión Hallazgos por rol 2026-12-02','inactive_at'=>now(),'updated_at'=>now()]);"
   ```
   Debe imprimir `1` (o `0` si ya estaba inactiva). SQL equivalente para el DBA:
   ```sql
   UPDATE market_entities SET is_active = 0, inactive_at = NOW(), updated_at = NOW(),
          inactive_reason = 'No es una metodología (fabricante). Revisión Hallazgos por rol 2026-12-02'
    WHERE slug = 'cisco-systems' AND entity_type = 'methodology' AND is_active = 1;
   ```

### Rol por título del histórico (staging de roles)

9. Copiar el archivo adjunto al ticket `asignaciones_20261203_100926.jsonl.gz` (3,7 MB, 89 515 títulos) a
   `storage/app/role_batches/` del servidor.
10. Simulación (no escribe):
    ```sh
    php artisan roles:import-assignments storage/app/role_batches/asignaciones_20261203_100926.jsonl.gz --dry-run
    ```
    Comprobar: `"filas": 89515`, `"sin_rol_en_este_entorno": 0` y `"slugs_faltantes": []`. Si faltan slugs, detenerse y
    avisar (el catálogo de ese entorno difiere).
11. Importar (upsert por `title_key` en bloques de 500, cada uno en su transacción, con reintento ante deadlock 1213 o
    espera de bloqueo 1205; una fila "ia" reemplaza a la de la validación; no borra; en local, 5 s):
    ```sh
    php artisan roles:import-assignments storage/app/role_batches/asignaciones_20261203_100926.jsonl.gz
    ```
    Es idempotente: se puede repetir si se corta.

### Recalcular

12. Por consola, en horario sin uso (en local: entidades 45 s, rankings ≈ 3 min, indicadores ≈ 13 min):
    ```sh
    php artisan cache:refresh-entities-active
    php artisan ranking:refresh-languages
    php artisan ranking:refresh-technologies
    php artisan ranking:refresh-certifications
    nohup php artisan indicators:refresh-all > storage/logs/refresh_all_<fecha>.log 2>&1 &
    ```
    `cache:refresh-entities-active` puede terminar con "There is no active transaction": es un fallo previo conocido
    (TRUNCATE dentro de una transacción) y la tabla queda llena; seguir. Esperar a que el log termine con
    "Listo: 121 pasos…" antes del paso 13.
13. Reactivar `jobs:run-all` y los scrapers.

### Verificación

```sql
-- Metodologías: asociaciones vigentes por metodología (DevOps, Agile, Scrum y Kanban arriba)
SELECT me.name, COUNT(*) n FROM methodology_job mj
  JOIN market_entities me ON me.id = mj.market_entity_id AND me.entity_type = 'methodology' AND me.is_active = 1
 WHERE NOT EXISTS (SELECT 1 FROM entity_association_exclusions e
                    WHERE e.pivot_table = 'methodology_job' AND e.pivot_id = mj.id AND e.vigente = 1)
 GROUP BY me.name ORDER BY n DESC LIMIT 10;
-- En local (copia observatorio_4): DevOps 2 516, Agile 1 470, Scrum 770, Kanban 489, BPM 152…
-- Tipos
SELECT slug, entity_type, is_active FROM market_entities
 WHERE slug IN ('iso-27001','comptia','sans','json','xml','cisco-systems');
-- Roles
SELECT source, COUNT(*), SUM(job_role_id IS NULL) FROM job_role_title_assignments GROUP BY source;   -- ia ≈ 89 515
SELECT indicator, year, period, calculated_at, `rows` FROM indicator_fact_runs
 WHERE indicator IN ('roles', 'roles_titulos') ORDER BY indicator, year, period;   -- roles_titulos ≈ 40 000 filas por semestre
```

En la web: Indicadores → Roles y Competencias → "Hallazgos por rol": aviso azul "Catálogo de roles en revisión",
"… (≈ 96 %) tienen un rol asignado" y flechas de variación en las tarjetas. Clic en una tarjeta: panel con los títulos
agrupados; "Descargar Excel" baja un .xlsx; "Sin rol asignado" y "Ver catálogo completo (93 roles)" abren.

## Después, solo a pedido del área usuaria

- Repetir el paso 6 después de cada `jobs:run-all` hasta que los scrapers `*ByMethodologies` confirmen con el
  detector antes de asociar.
- Aprobar el catálogo de roles en "Clasificación con IA" → "Catálogo de roles". Si cambia o se descarta un rol, se
  reasignan solo sus títulos (en local, con la Batch API) y se repiten los pasos 9-11 y `indicators:refresh-all --only=roles`.

## Reversión (sin pérdida de datos)

- Metodologías: `UPDATE entity_association_exclusions SET vigente = 0 WHERE pivot_table = 'methodology_job';` y
  `DELETE FROM market_entity_aliases WHERE notes = '[seed metodologias]';`
- Tipo de una entidad: `php artisan entities:change-type {slug} {tipo anterior}`.
- Cisco Systems: `UPDATE market_entities SET is_active = 1, inactive_at = NULL, inactive_reason = NULL WHERE slug = 'cisco-systems';`
- Roles: restaurar `job_role_title_assignments` del respaldo del DBA.
- Índice (no hace falta quitarlo; si se quiere): `php artisan migrate:rollback --path=database/migrations/2026_12_03_000001_add_role_index_to_indicator_facts.php --force`.
- Después de revertir: paso 12.
