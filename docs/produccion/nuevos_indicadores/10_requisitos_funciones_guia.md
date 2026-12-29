# Requisitos y funciones: guía para I+D

Este indicador muestra qué piden las ofertas de TI para cada rol (tecnologías, habilidades, idiomas, experiencia y
formación) y qué hará la persona en el puesto. Se calcula leyendo con IA los avisos que traen su texto completo.

Las cifras son de la copia local de pruebas al 29/12/2026. En producción serán distintas.

**Estado:** el indicador está en producción desde el 17-18/12/2026. Las pestañas Sin match ISIL, Matriz de oportunidad y
Perfil por nivel ya están construidas y entran en el próximo pase; hasta entonces, producción las anuncia como "próximamente".

## 1. Qué muestra cada parte

| Parte | Qué muestra | De dónde sale el dato |
|---|---|---|
| **Encabezado, año/semestre, fecha y botones** | Título, selector de año (desde 2025) y semestre, y "Última actualización". "Descargar Excel" baja lo que se ve con los filtros puestos. "Catálogo (I+D)" solo aparece a los administradores. | Fecha de publicación de las ofertas. La actualización es la hora de Perú del último cálculo de ese semestre. |
| **Filtros** | Carrera ISIL, rol (con buscador y número de ofertas leídas) y ámbito: todos, Perú, LatAm o resto del mundo. | Catálogo de 93 roles y sus carreras principal y secundaria (la secundaria cuenta desde el próximo pase). El ámbito sale del país de la oferta. |
| **Línea de base y avisos de muestra** | Sobre cuántas ofertas se calcula, de cuántas vacantes, por ámbito, con los portales e idiomas principales. Avisa si la muestra es insuficiente (menos de 30) o pequeña (30 a 99). | Ofertas con texto completo leídas por la IA, frente a todas las vacantes TI con rol del semestre. |
| **Avisos de catálogo y de variación** | "Catálogo agrupado por IA, en revisión por I+D", con cuántos elementos van aprobados (próximo pase), y, si no se puede comparar con el semestre anterior, el motivo. | Estado de revisión del catálogo, y comparación de portales e idiomas entre los dos semestres. |
| **Pestaña Requisitos técnicos** (en producción) | Los 40 más pedidos de cada tipo: tecnología, conocimiento técnico y certificación. Barra oscura = obligatorio; clara = deseable. | Requisitos que la IA encontró en cada aviso, agrupados con el catálogo. |
| **Pestaña Habilidades blandas** (en producción) | Las 30 más pedidas: comunicación, trabajo en equipo, proactividad… | Igual que la anterior. |
| **Pestaña Idiomas** (en producción) | Idiomas que exige el puesto y, al lado, el nivel pedido. | Lo que el aviso pide, no el idioma en que está escrito. |
| **Pestaña Experiencia y formación** (en producción) | Años mínimos, nivel de formación, área de estudios y sector (banca, salud…). Incluye cuántas ofertas no lo indican. | Lo que dice el aviso. Los años no se deducen del nivel del puesto. |
| **Pestaña Funciones** (en producción) | Las 40 funciones más frecuentes: qué hará la persona. No distingue obligatorio de deseable. | Tareas del aviso, agrupadas en 460 funciones de 12 familias de roles. |
| **Pestaña Sin match ISIL** (próximo pase) | Lo que pide el 5 % o más de las ofertas y está no cubierto o parcial, con el curso más cercano, la cita del sílabo y el motivo. | Cobertura ISIL: comparación con IA de cada requisito y función con los sílabos. |
| **Pestaña Matriz de oportunidad** (próximo pase) | Cuatro grupos: demanda alta o baja frente a cubierto o no. Debajo, la lista "Alta demanda y no cubierto". | La misma cobertura y el % de ofertas del filtro. |
| **Pestaña Perfil por nivel** (próximo pase) | Qué se pide a junior, semi senior y senior, más "No indica". Avisa si un nivel tiene menos de 20 ofertas. | Años mínimos del aviso; el título solo completa junior. |
| **Panel de detalle** | Se abre con clic en un requisito o función: cuántas ofertas lo piden, ámbito, portales, países, cómo lo escriben los avisos y ofertas de ejemplo con el fragmento resaltado y su enlace. | Las mismas ofertas del ranking, con los mismos filtros. |
| **Catálogo para I+D** | Excel con todos los requisitos, funciones y variantes. I+D corrige nombres, aprueba, descarta, fusiona o mueve variantes. Al cargarlo se ven los cambios antes de aplicarlos. | Agrupación propuesta por la IA: 14 647 requisitos y 460 funciones, hoy todos por revisar. |

## 2. Cómo funciona

- **Qué ofertas cuentan:** las confirmadas como TI, con rol y con texto completo (1 000 caracteres o más). No cuentan
  duplicadas ni cursos de academias. Se leen hasta 200 por rol y semestre; las de Perú y LatAm, todas.
- **Cómo se extrae:** la IA lee cada aviso, en cualquier idioma, y anota en español funciones, requisitos, experiencia,
  formación e idiomas. Ignora la presentación de la empresa, beneficios, salario, cómo postular, textos legales y contacto.
- **Catálogo:** junta las variantes de un mismo requisito ("Go" y "Golang") para contarlas una vez por oferta. Las
  tecnologías y certificaciones que ya están en los rankings del Observatorio usan el mismo nombre.
- **Obligatorio o deseable:** es deseable si el aviso lo dice ("deseable", "plus", "valorable"); si no lo aclara, cuenta como
  obligatorio. Cada % son las ofertas que lo piden entre todas las ofertas leídas del filtro; el total suma ambos.
- **Cobertura ISIL (próximo pase):** la IA compara cada requisito técnico y función con los sílabos de las carreras activas.
  - **Cubierto:** el curso lo enseña como contenido central.
  - **Parcial:** es un punto suelto del temario, solo una parte, o una herramienta equivalente.
  - **No cubierto:** ningún sílabo trata el tema, después de buscarlo también con sinónimos y siglas.
  - Una certificación solo está cubierta si un curso prepara para ella.
  - Cubierto y parcial llevan siempre una cita textual del sílabo. Una segunda revisión descarta las citas de otro tema.
- **Qué se evaluó:** 1 042 elementos que piden el 5 % o más de las ofertas en algún rol o ámbito con 30 ofertas o más. 191
  cubiertos, 609 parciales y 242 no cubiertos. Faltan 18, ninguno de alta demanda en la vista general.
- **Nivel (próximo pase):** sale de los años mínimos que pide el aviso: junior 0 a 2, semi senior 3 a 5, senior 6 o más. Si no
  indica años, el título solo completa junior ("junior", "practicante"). El resto se muestra como "No indica".
- **Variación y muestra:** solo se compara con el semestre anterior si ambos tienen 50 ofertas o más y se parecen en portales
  (70 %) e idiomas (80 %). Con menos de 30 ofertas, los porcentajes se ven atenuados y sin puesto.
- **Qué es automático:** cada día se envían a la IA las ofertas nuevas (hasta 300), se recogen los resultados, se asignan las
  frases ya conocidas y se recalculan todos los semestres.
- **Qué es manual:** I+D revisa el catálogo en Excel. La cobertura de lo nuevo o de sílabos cambiados se evalúa a pedido. El equipo técnico agrupa las frases nuevas que no coinciden con ninguna
  conocida, por ejemplo una vez al mes.
- **Límites de la cobertura:** la decide la IA y conviene que I+D revise los más pedidos. Depende de lo que diga el sílabo: si un
  curso enseña algo que no está escrito, saldrá como no cubierto. Docker figura cubierto porque un curso trata "contenedores".
- **Limitaciones:** la mayoría de los avisos leídos son de Europa, y Perú tiene pocos. Muchas ofertas no traen texto completo.
  El 59 % no indica años de experiencia y el 60 % no indica formación.
- **Costo de IA:** único, unos 6,5 USD (3,7 de lectura del histórico, 0,1 de pruebas, 2,0 de catálogo y 0,63 de cobertura ISIL). Diario, unos
  0,05 USD estimados, con un máximo de 0,17.

## 3. Cifras de julio – diciembre de 2026

| | Todos | Perú | LatAm | Resto del mundo |
|---|---:|---:|---:|---:|
| Ofertas leídas | 6 214 | 114 | 674 | 5 426 |
| Vacantes TI con rol | 46 709 | 440 | 5 600 | 40 669 |
| Parte leída | 13,3 % | 25,9 % | 12,0 % | 13,3 % |

- **Portales:** Arbeitnow 55 %, reed 22 %, Computrabajo 8 %. **Idioma de los avisos:** inglés 64 %, alemán 18 %, español 13 %.
- **Muestra por rol:** 55 de los 93 roles tienen 30 ofertas o más, y 21 tienen 100 o más. Solo en Perú, ningún rol llega a 30.
- **Variación:** hoy está oculta, porque los portales y los idiomas cambiaron mucho frente a enero – junio de 2026.

**Cobertura ISIL de lo más pedido (5 % o más de las ofertas)**

| | Todos | Perú | LatAm | Resto del mundo |
|---|---:|---:|---:|---:|
| Cubierto | 13 | 35 | 24 | 13 |
| Parcial | 20 | 42 | 36 | 19 |
| No cubierto | 5 | 8 | 4 | 7 |

No cubiertos en la vista general: colaborar con equipos multidisciplinarios en datos e IA (7,4 %), analizar datos complejos para
la toma de decisiones (6,7 %), mentorizar a otros ingenieros (5,8 %), Go (5,1 %) e implementar pruebas automatizadas (5,1 %).

**Perfil por nivel**

| | Junior | Semi senior | Senior | No indica |
|---|---:|---:|---:|---:|
| Todos | 845 (13,6 %) | 1 568 (25,2 %) | 495 (8,0 %) | 3 306 (53,2 %) |
| Perú | 55 (48,2 %) | 52 (45,6 %) | 0 | 7 (6,1 %) |
| LatAm | 186 (27,6 %) | 297 (44,1 %) | 38 (5,6 %) | 153 (22,7 %) |

Perú aporta el 6,5 % de las ofertas junior y el 1,8 % del total: el perfil junior se inclina un poco a Perú y la página lo avisa.

**Requisitos técnicos más pedidos**

| # | Todos | Perú | LatAm |
|---:|---|---|---|
| 1 | Python 31,7 % | JavaScript 32,5 % | Git 29,1 % |
| 2 | SQL 14,5 % | SQL 23,7 % | Python 25,5 % |
| 3 | AWS 14,0 % | Git 21,1 % | SQL 20,2 % |
| 4 | Microsoft Azure 12,4 % | Python 20,2 % | JavaScript 19,4 % |
| 5 | Kubernetes y CI/CD 12,0 % | CSS y Angular 18,4 % | Java 18,8 % |

**Habilidades blandas más pedidas**

| # | Todos | Perú | LatAm |
|---:|---|---|---|
| 1 | Comunicación 69,1 % | Trabajo en equipo 36,0 % | Comunicación 48,1 % |
| 2 | Trabajo en equipo 53,6 % | Comunicación 27,2 % | Trabajo en equipo 40,9 % |
| 3 | Proactividad 24,1 % | Proactividad 21,9 % | Proactividad 20,6 % |
| 4 | Autonomía 22,9 % | Resolución de problemas 11,4 % | Autonomía 16,2 % |
| 5 | Resolución de problemas 20,7 % | Orientación a resultados 11,4 % | Resolución de problemas 14,5 % |

**Idiomas más pedidos**

| # | Todos | Perú | LatAm |
|---:|---|---|---|
| 1 | Inglés 32,8 % | Inglés 17,5 % | Inglés 26,0 % |
| 2 | Alemán 17,1 % | Español 1,8 % | Español 2,2 % |
| 3 | Francés 2,2 % | — | Portugués 0,3 % |
| 4 | Neerlandés 1,0 % | — | — |
| 5 | Español 0,6 % | — | — |

En Perú y LatAm no se pide ningún otro idioma. Con 114 ofertas, los porcentajes de Perú son orientativos: el margen de error
puede llegar a unos ±9 puntos.
