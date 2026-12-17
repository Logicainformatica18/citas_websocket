# Criterio único "solo TI confirmadas": cifras que cambian

2026-12-17. Todos los indicadores cuentan solo `job_offers.ti_status = 'ti'`, sin duplicadas. Dejan de contar las dudosas, las
pendientes y los cursos de academias. `IndicatorScope` es el único lugar donde está el criterio.

**Antes = lo que muestra producción hoy**, estimado con los datos de la copia local: histórico clasificado y aplicado, cursos
de academias todavía contados. Las cifras exactas de producción variarán algo porque allí hay ofertas nuevas.

| Indicador | Ene–Jun 2026 | Jul–Dic 2026 |
|---|---|---|
| Ofertas TI (Datos Generales) | 75 340 → 69 408 | 74 913 → 65 829 |
| Ofertas de Perú | 620 → 570 | 1 239 → 1 202 |
| Empresas distintas (página Empresas) | 18 082 → 17 314 | 15 377 → 14 815 |
| Vacantes con lenguaje | 9 965 → 9 956 | 12 482 → 12 415 |
| Python | 2 071 → 2 067 | 3 225 → 3 197 |
| SQL | 1 003 → 1 002 | 1 798 → 1 754 |
| Java | 1 739 → 1 739 | 2 054 → 2 045 |
| Vacantes con tecnología | 6 251 → 6 182 | 9 923 → 9 827 |
| Kubernetes | 659 → 656 | 2 128 → 2 122 |
| Microsoft Azure | 276 → 273 | 574 → 562 |
| Vacantes con certificación | 159 → 148 | 408 → 382 |
| PMP | 21 → 13 | 136 → 116 |
| Nivel senior | 19 378 → 18 645 | 13 841 → 13 103 |
| Nivel junior | 1 477 → 1 119 | 1 316 → 723 |
| Nivel mid | 1 146 → 1 077 | 358 → 334 |
| Modalidad remoto | 5 487 → 5 215 | 7 635 → 6 872 |
| Modalidad híbrido | 5 484 → 4 966 | 7 922 → 7 351 |
| Modalidad presencial | 2 143 → 2 002 | 2 961 → 2 826 |
| Modalidad "no remoto" | 2 592 → 1 605 | 2 130 → 651 |
| Demanda por carrera, menciones: Ciberseguridad | 81 456 → 77 421 | 244 227 → 221 374 |
| Demanda por carrera, menciones: Desarrollo de Software | 67 377 → 64 078 | 181 138 → 165 327 |
| Demanda por carrera, menciones: Ciencia de Datos e IA | 46 325 → 42 516 | 130 827 → 115 844 |

- Salen del top de Empresas las academias: ITOL Recruit (2 806 en Jul–Dic), Qualify Nation (1 247), Newto Training (1 161).
- No cambian Hallazgos por rol ni Requisitos y funciones (ya usaban este criterio).
- En la copia local la bajada es mayor (92 858 → 65 829) porque allí el histórico no está aplicado a `job_offers`.
