# Cursos y programas de formación presentados como oferta (2026-12-14)

Academias y reclutadores de formación de reed publican cursos (de pago o financiados) como si fueran vacantes:
"Trainee Cyber Security" de ITOL Recruit ("course fees", "refund", "job guarantee"), "Trainee DevOps Engineer | No
experience needed (Ref: 7501)" de Qualify Nation (679 repeticiones), etc. La API de reed no los distingue
(`contractType` = Permanent).

Aprobado: exclusión por empresa con semilla de 6 empresas, lista de sospechosas para revisión manual y regla nueva en
el prompt de clasificación.

## Qué se hizo

| Pieza | Dónde |
|---|---|
| Tablas `job_offer_company_exclusions` (lista) y `job_offer_company_exclusion_marks` (estado anterior de cada oferta marcada) | `database/migrations/2026_12_14_000001_create_company_exclusions.php` (idempotente; no toca `job_offers`) |
| Semilla: ITOL Recruit (contiene), Qualify Nation (contiene), Newto Training, IT Career Switch, Netcom Online Learning, HGV Training Network (exactas) | misma migración, solo si la lista está vacía |
| Aplicar / revertir: marca `no_ti` + `ti_origin = manual` sin borrar; desactivar una empresa y aplicar devuelve el estado anterior | `CompanyExclusionService`, `php artisan job-offers:apply-company-exclusions [--dry-run] [--suspects] [--revert-all]` |
| Ofertas nuevas de esas empresas: se guardan ya `no_ti`, con su marca | `JobOffer::creating` / `created` |
| La IA y la exclusión por título no pisan la marca; el módulo de IA no la cambia al reclasificar un título | `ti_origin = manual`; `ModuleService::decideGroup/decideOffer` |
| Administración: Empleos → **Exclusión por empresa** (lista, agregar/editar/activar, ver ofertas, Simular, Aplicar, pestaña **Sospechosas**) | `JobOfferCompanyExclusionController`, `pages/job_offers/company_exclusions/index.tsx` |
| Sospechosas: ofertas con descripción y 3 o más señales (course fees, refund, job guarantee, programa o traineeship, pago o financiamiento, "no experience required"), de empresas fuera de la lista. Solo revisión manual | `CompanyExclusionService::computeSuspects()` (≈ 5 s en local) |
| "Requisitos y funciones" ignora las extracciones de ofertas `no_ti` | `RequirementFacts::refresh()` |
| Prompt: regla nueva (cursos = `no_ti`, categoría "curso o formación") y regla 3 precisada ("trainee = ti solo si lo contrata la empresa empleadora") | `database/data/ai_prompts/ofertas_v3_formacion.txt` (sobre la activa) y `ofertas_v2_formacion.txt` (sobre ofertas_v2) |
| Cargar un prompt como versión en borrador, sin duplicar | `php artisan ai:prompt-version offers <archivo> [--activate] [--list]` |
| Probar un borrador con ofertas elegidas | `php artisan ai:prompt-test --draft=<id> --offers=<ids> [--with-description] [--details]` |

## Resultado en local (`observatorio_5`, volcado al 17/11)

- 8 599 ofertas marcadas en 11 s. 529 ya eran `no_ti` por palabra clave (pasan a `manual`; al revertir vuelven a
  `keyword`). Segunda ejecución: 0 cambios. Revertir y reaplicar probado (HGV, 350 ofertas).
- `indicators:refresh-all`: 127 pasos en 16,5 min, sin errores.
- Sospechosas: ninguna empresa fuera de la lista llega a 3 señales.

Ofertas por rol (antes → después; foto de antes recalculada con los mismos datos):

| Rol | 2025-s2 | 2026-s1 | 2026-s2 |
|---|---|---|---|
| Analista de Ciberseguridad | 784 → 694 (−11,5 %) | 898 → 472 (−47,4 %) | 1 159 → 468 (−59,6 %) |
| Pentester / Hacker Ético | = | 205 → 143 (−30,2 %) | 208 → 76 (−63,5 %) |
| Analista SOC | = | 220 → 203 (−7,7 %) | 424 → 384 (−9,4 %) |
| Ingeniero de Redes | = | 939 → 714 (−24,0 %) | 1 266 → 1 074 (−15,2 %) |
| Administrador / Analista de Redes | = | 392 → 170 (−56,6 %) | 586 → 204 (−65,2 %) |
| Ingeniero DevOps | = | = | 5 169 → 4 490 (−13,1 %) |
| Técnico de Soporte / Mesa de Ayuda | = | 610 → 543 (−11,0 %) | 984 → 773 (−21,4 %) |
| Practicante / Trainee TI | 410 → 259 (−36,8 %) | 496 → 308 (−37,9 %) | 797 → 356 (−55,3 %) |
| Ingeniero de IA Aplicada | = | 1 783 → 1 454 (−18,5 %) | 2 377 → 1 822 (−23,3 %) |
| Analista de Datos | 1 062 → 1 057 | 922 → 884 (−4,1 %) | 1 112 → 832 (−25,2 %) |
| **Total con rol** | 62 200 → 61 775 (−0,7 %) | 71 028 → 69 065 (−2,8 %) | 70 082 → 65 829 (−6,1 %) |
| **Nivel "Practicante"** | 1 961 → 1 540 (3,2 % → 2,5 %) | 3 455 → 1 730 (4,9 % → 2,5 %) | 5 490 → 1 712 (7,8 % → 2,6 %) |

"Requisitos y funciones", 2026-s2: muestra 5 621 → 5 598 (las 23 extracciones de academias: ITOL 12, Netcom 9,
Qualify Nation 2). Los otros semestres no cambian.

Prueba del prompt (30 ofertas: 13 de academias y 17 de control; 0,025 USD):

- Solo título y empresa (la pasada por título): 100 % igual a la vigente. Sin descripción la regla no actúa; lo
  cubre la exclusión por empresa.
- Con descripción, `ofertas_v3_formacion` contra la activa: las 8 ofertas de academias con texto pasan a
  `no_ti / curso o formación`; los 13 controles TI (Trainee DevOps de SPECTRUM AG, Graduate Software Developer…) no
  cambian. 0 falsos positivos.
- Con descripción, `ofertas_v2_formacion` contra `ofertas_v2`: las academias quedan `dudosa`, no `no_ti`, y hay un
  falso positivo ("Trainee DevOps Engineer" de SPECTRUM AG → dudosa). **Usar `ofertas_v3_formacion`.**

## Pase a producción (después de `git pull origin observer`)

Sin `.env` nuevo, sin Jobs ni colas nuevas, sin `config:cache` / `route:cache` / `optimize`. Nada borra datos.

```sh
npm run build

# 1. Tablas y semilla (idempotente)
php artisan migrate --path=database/migrations/2026_12_14_000001_create_company_exclusions.php --force

# 2. Exclusión por empresa: primero la simulación, luego aplicar (con los scrapers detenidos o fuera de su horario)
php artisan job-offers:apply-company-exclusions --dry-run
php artisan job-offers:apply-company-exclusions --suspects

# 3. Prompt: ver la versión activa y cargar la nueva en borrador (no cambia nada hasta activarla)
php artisan ai:prompt-version offers --list
php artisan ai:prompt-version offers database/data/ai_prompts/ofertas_v3_formacion.txt --note="Regla de cursos o programas de formación presentados como oferta (no_ti) y trainee = ti solo si lo contrata la empresa empleadora"
#    probar (muestra al azar de 50, como el módulo; ≈ 0,01 USD) con el id que imprime el comando anterior
php artisan ai:prompt-test --draft=<id> --sample=50 --details
#    activar (o con el botón "Activar este borrador" del módulo Clasificación con IA)
php artisan ai:prompt-version offers database/data/ai_prompts/ofertas_v3_formacion.txt --activate

# 4. Recalcular
nohup php artisan indicators:refresh-all > storage/logs/refresh_all_<fecha>.log 2>&1 &
```

Esperado en el paso 2 (proporción de la copia local): ITOL ≈ 4 400, Newto ≈ 1 800, Qualify Nation ≈ 1 260,
IT Career Switch ≈ 460, HGV ≈ 350, Netcom ≈ 300 ofertas.

Verificación:

```sql
SELECT e.company, COUNT(m.job_offer_id) marcadas FROM job_offer_company_exclusions e
  LEFT JOIN job_offer_company_exclusion_marks m ON m.exclusion_id = e.id AND m.reverted_at IS NULL GROUP BY e.id;
SELECT ti_status, ti_origin, COUNT(*) FROM job_offers jo
 WHERE EXISTS (SELECT 1 FROM job_offer_company_exclusion_marks m WHERE m.job_offer_id = jo.id AND m.reverted_at IS NULL)
 GROUP BY 1, 2;   -- todo no_ti / manual
```

Reversión (sin pérdida de datos): desactivar las empresas en la página y "Aplicar", o
`php artisan job-offers:apply-company-exclusions --revert-all`; después `indicators:refresh-all`. El prompt: activar la
versión anterior desde el módulo.
