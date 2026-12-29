# Pase pendiente a producción

Todo lo que falta desde el último pase (17-18/12, `pases/2026-12-18.md`). Rama `observer`. Se actualiza en el mismo commit que
agrega una migración, comando o paso; al enviarse, su contenido pasa a `docs/produccion/pases/AAAA-MM-DD.md`.

---

## GLPI (copiar desde aquí)

**Asunto:** Observatorio: Hallazgos por rol, reclasificación al cambiar el catálogo, rol de los títulos generales y 3 pestañas nuevas en Requisitos y funciones

**Descripción:** Al guardar cambios del catálogo de roles, la IA vuelve a clasificar solo los títulos afectados. Las ofertas con
título muy general ("Senior Engineer") reciben su rol a partir de la descripción. El Excel de cada rol incluye las habilidades y
respeta la búsqueda. El pie de la página indica si el catálogo está en revisión por I+D. Requisitos y funciones suma las pestañas
Sin match ISIL, Matriz de oportunidad y Perfil por nivel, y corrige el aviso "en revisión", el filtro por carrera, el rol de las
ofertas ya leídas y la descarga del Excel del catálogo con 128 MB. No se borra información.

**Archivo adjunto (Drive):** `cobertura_isil_20261229_143414.jsonl.gz` (105 KB). Copiarlo a `storage/app/requirements/`.

1. Pausar el cron (`schedule:run` / `jobs:run-all`) y el worker de la cola `default`.
2. Código, migraciones (3 tablas nuevas, vacías), interfaz y cachés:
   ```sh
   git pull origin observer
   php artisan migrate --path=database/migrations/2026_12_29_000001_create_job_role_offer_assignments.php --force
   php artisan migrate --path=database/migrations/2026_12_29_000002_create_requirement_coverage_tables.php --force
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
7. Cobertura ISIL de los requisitos y funciones (sin IA y sin costo: carga lo ya evaluado). Primero la simulación:
   ```sh
   php artisan requirements:coverage --load=storage/app/requirements/cobertura_isil_20261229_143414.jsonl.gz --dry-run
   php artisan requirements:coverage --load=storage/app/requirements/cobertura_isil_20261229_143414.jsonl.gz
   ```
   Esperado: 1 042 cargados. "sin_elemento" son elementos que el catálogo de producción no tiene y "sin_curso", cursos que no existen
   allí; si entre ambos pasan de 100, avisar antes de seguir.
8. Recalcular (incluye el perfil por nivel):
   ```sh
   nohup php artisan indicators:refresh-all --only=ofertas_validas --only=roles --only=requisitos --only=resumen > storage/logs/refresh_roles_<fecha>.log 2>&1 &
   ```
9. Reactivar el cron. `jobs:run-all` incluye además `roles:reclassify` (sin pendientes no hace nada) y `roles:classify` revisa
   hasta 300 ofertas con título general por corrida (≈ 0,04 USD como máximo).

**Sin cambios en .env. No ejecutar config:cache, route:cache ni optimize.**

Verificación:
```sql
SELECT COUNT(*) revisadas, SUM(job_role_id IS NOT NULL) con_rol FROM job_role_offer_assignments;   -- en local 1 356 y 1 314
SELECT status, COUNT(*) FROM requirement_item_coverage GROUP BY status;   -- en local: cubierto 191, parcial 609, no_cubierto 242
SELECT level, n FROM requirement_level_period WHERE year=2026 AND period='s2' AND role_id=0 AND scope='todos' AND class='base';   -- 4 niveles
```
En la web: Requisitos y funciones → las pestañas Sin match ISIL, Matriz de oportunidad y Perfil por nivel muestran datos y ya no
dice "próximamente"; "Catálogo (I+D)" → descargar el Excel funciona.

En la web: Hallazgos por rol → un rol → buscar un título → "Descargar Excel" trae solo esos títulos y la hoja "Habilidades". El pie
dice "Catálogo de roles en revisión por I+D". Al cargar el Excel del catálogo se ve cuántos títulos se reclasificarán y su costo;
al terminar, el log dice "[ROLES] Reclasificación terminada".

---

## Lo hago yo desde la web

- **Detalle de los roles:** Indicadores → Hallazgos por rol → "Ver detalle" → "Editar": I+D revisa y corrige los textos. Lo
  corregido no se pierde al regenerar.
- **Catálogo de requisitos y funciones:** Indicadores → Requisitos y funciones → "Catálogo (I+D)": descargar el Excel,
  pasarlo a I+D, subirlo revisado ("Ver cambios" y luego "Aplicar cambios"). El
  indicador se recalcula solo en la cola; tarda unos minutos.
- **Cobertura ISIL:** revisar con I+D los resultados más pedidos en la hoja "Cobertura ISIL" del Excel del indicador.
- **Prompt de clasificación de ofertas:** Clasificación con IA → Ofertas → Editar instrucciones: pegar el texto de
  `database/data/ai_prompts/ofertas_v3_formacion.txt` (regla de cursos y trainee), probar con el botón de prueba y
  activar. Antes del paso 11 si se quiere que lo nuevo ya use la regla.
- **Exclusión por empresa:** Ofertas de Empleo → Exclusión por empresa: revisar la pestaña Sospechosas cada cierto
  tiempo; agregar una empresa y "Aplicar", luego `indicators:refresh-all`.
