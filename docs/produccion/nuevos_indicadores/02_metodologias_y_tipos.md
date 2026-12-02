# Metodologías sin mención y tipos de entidad (2026-12-02)

Decisiones del área usuaria tras la revisión de "Hallazgos por rol". Nada se borra: las asociaciones descartadas
quedan en `entity_association_exclusions` (vigente = 1) y las filas originales de los pivotes se conservan.

## 1. Por qué

- Los scrapers `*ByMethodologies` asocian a la metodología **cada resultado de la búsqueda** del portal, sin mirar el
  texto. Arbeitnow devuelve las mismas ofertas para cualquier búsqueda: a cada una le asocia las 19 metodologías.
- `entities:exclude-associations` nunca había revisado las metodologías (solo lenguajes, tecnologías y certificaciones).
- Nombres que son palabras comunes: LeSS ("less than 50 pounds"), SAFe ("a safe space"), OCTAVE (una empresa), XP
  ("xp health"), BPM. Reglas nuevas en `database/data/entity_aliases/methodologies.php` (siglas sensibles a
  mayúsculas o débiles con contexto, y el nombre completo).

## 2. Resultado en `observatorio_4` (con las reglas nuevas)

| # antes | Metodología | Asociaciones | Mencionadas en el texto | % | Se excluyen | # después |
|---|---|---|---|---|---|---|
| 1 | Metodología startup | 19 683 | 0 | 0,0 % | 19 683 | 19 |
| 2 | DevOps | 17 027 | 2 516 | 14,8 % | 14 511 | **1** |
| 3 | LeSS | 16 537 | 1 | 0,0 % | 16 536 | 18 |
| 4 | SAFe | 16 457 | 96 | 0,6 % | 16 361 | 9 |
| 5 | Customer development | 16 427 | 57 | 0,3 % | 16 370 | 10 |
| 6 | Scrum | 16 061 | 770 | 4,8 % | 15 291 | **3** |
| 7 | Agile | 15 993 | 1 470 | 9,2 % | 14 523 | **2** |
| 8 | Hybrid Agile | 15 874 | 12 | 0,1 % | 15 862 | 13 |
| 9 | Kanban | 15 623 | 489 | 3,1 % | 15 134 | **4** |
| 10 | Design Thinking | 15 593 | 101 | 0,6 % | 15 492 | 8 |
| 11 | ISO 27001 (pasa a certificación) | 15 518 | 362 | 2,3 % | 15 156 | 5 |
| 12 | BPM | 14 680 | 152 | 1,0 % | 14 528 | 6 |
| 13 | NIST RMF | 14 524 | 36 | 0,2 % | 14 488 | 11 |
| 14 | XP | 14 508 | 10 | 0,1 % | 14 498 | 16 |
| 15 | Lean Startup | 14 474 | 12 | 0,1 % | 14 462 | 14 |
| 16 | RUP | 14 285 | 10 | 0,1 % | 14 275 | 15 |
| 17 | ScrumBan | 14 199 | 105 | 0,7 % | 14 094 | 7 |
| 18 | OCTAVE | 14 187 | 1 | 0,0 % | 14 186 | 17 |
| 19 | Cascada | 14 079 | 25 | 0,2 % | 14 054 | 12 |
| 20-22 | Service Design, CompTIA, Design Sprint | 5 | 0 | 0 % | 5 | — |

Total: 295 734 asociaciones, 6 225 confirmadas, **289 509 excluidas (97,9 %)**. Las importantes conservan datos
reales: DevOps 2 516, Agile 1 470, Scrum 770, Kanban 489. ITIL no es metodología: es la certificación
"ITIL 4 Foundation". Limitación: muchas ofertas no guardan el texto completo (ver `03_descripciones_y_duplicados.md`),
así que las menciones son un piso.

## 3. Tipos de entidad

| Entidad | Antes | Ahora | Asociaciones vigentes copiadas |
|---|---|---|---|
| ISO 27001 | metodología | certificación | 362 → `certification_job` |
| CompTIA | metodología | certificación | 0 |
| SANS | metodología | certificación | 0 |
| JSON | lenguaje | tecnología | 774 → `technology_job` |
| XML | lenguaje | tecnología | 630 → `technology_job` |
| Cisco Systems | metodología | metodología, **is_active = 0** | — |
| HTML, CSS | lenguaje | sin cambio | — |

`php artisan entities:change-type {slug} {tipo} [--from=] [--dry-run]` (idempotente): crea la fila del catálogo del
tipo nuevo (la que usan los scrapers), copia al pivote nuevo solo las asociaciones **sin exclusión vigente** (con su
fecha original, para que `entities:exclude-associations` las vuelva a revisar con las reglas del tipo nuevo), cambia
`entity_type` y desactiva (`enabled = 0`) la fila del catálogo viejo. No borra las filas del pivote viejo: dejan de
contar porque los indicadores filtran por tipo.

## 4. Pasos para QA y producción (en este orden)

```bash
# 1) Reglas del matcher para metodologías (idempotente; 51 reglas)
mysql ... < docs/produccion/nuevos_indicadores/01_matcher_aliases_metodologias.sql

# 2) Exclusión de asociaciones de metodologías sin mención (no borra; ≈ 3 min)
php artisan entities:exclude-associations --type=methodologies --dry-run
php artisan entities:exclude-associations --type=methodologies

# 3) Tipos (después del paso 2, para copiar solo lo confirmado)
php artisan entities:change-type iso-27001 certification --from=methodology
php artisan entities:change-type comptia certification --from=methodology
php artisan entities:change-type sans certification --from=methodology
php artisan entities:change-type json technology --from=language
php artisan entities:change-type xml technology --from=language

# 4) Cisco Systems inactiva
php artisan tinker --execute="echo DB::table('market_entities')->where('slug','cisco-systems')->where('entity_type','methodology')->update(['is_active'=>0,'inactive_reason'=>'No es una metodología (fabricante). Revisión Hallazgos por rol 2026-12-02','inactive_at'=>now(),'updated_at'=>now()]);"

# 5) Recalcular
php artisan cache:refresh-entities-active     # llena la tabla aunque al final diga "There is no active transaction" (fallo previo: TRUNCATE dentro de una transacción)
php artisan ranking:refresh-languages
php artisan ranking:refresh-technologies
php artisan ranking:refresh-certifications
php artisan indicators:refresh-all
```

SQL equivalente del paso 4 (para el DBA):

```sql
UPDATE market_entities SET is_active = 0, inactive_at = NOW(), updated_at = NOW(),
       inactive_reason = 'No es una metodología (fabricante). Revisión Hallazgos por rol 2026-12-02'
 WHERE slug = 'cisco-systems' AND entity_type = 'methodology' AND is_active = 1;
```

**Rollback** (sin pérdida): `UPDATE entity_association_exclusions SET vigente = 0 WHERE pivot_table = 'methodology_job'`;
para un tipo, `entities:change-type {slug} {tipo anterior}` (vuelve a copiar lo vigente; las filas copiadas quedan en el
pivote del otro tipo sin contar); reglas: `DELETE FROM market_entity_aliases WHERE notes = '[seed metodologias]'`.

## 5. Pendiente propuesto

Los scrapers `*ByMethodologies` deberían confirmar con el matcher antes de asociar (como ya hacen los de lenguajes y
tecnologías con `OfferEntityLinker`). Mientras tanto, re-ejecutar el paso 2 después de cada `jobs:run-all` (para
metodologías no hay fecha de confianza: siempre se revisa todo).
