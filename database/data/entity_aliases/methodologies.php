<?php

/*
|--------------------------------------------------------------------------
| Reglas del matcher para las entidades de tipo 'methodology' (por slug)
|--------------------------------------------------------------------------
| Mismo formato que languages.php / technologies.php / certifications.php. Sin reglas, el matcher busca el nombre
| sin distinguir mayúsculas; aquí solo las metodologías cuyo nombre también es una palabra común (2026-12-02,
| revisión de Hallazgos por rol: "less than 50 pounds", "a safe space", "Octave" la empresa, "xp health"):
|   - siglas con mayúsculas propias (LeSS, SAFe, RUP) = fuertes y sensibles a mayúsculas;
|   - siglas que además son otra cosa (XP = experiencia, OCTAVE = GNU Octave o una empresa, BPM = pulsaciones)
|     = débiles: necesitan contexto de metodología cerca;
|   - el nombre completo ("Large Scale Scrum", "Scaled Agile Framework"…) = fuerte.
| SQL para QA/producción: docs/produccion/herramientas/generar_aliases_sql.php methodologies methodology metodologias
*/

$a = fn (string $p, array $o = []) => ['alias', $p, $o];
$ctx = fn (array $words, ?int $window = 80) => array_map(fn ($w) => ['context', $w, $window ? ['window' => $window] : []], $words);
$cs = ['cs' => true];
$csWeak = ['cs' => true, 'weak' => true];

$agil = ['agile', 'ágil', 'agil', 'scrum', 'kanban', 'lean', 'methodology', 'methodologies', 'metodología', 'metodologías',
    'framework', 'pair programming', 'tdd', 'sprint'];
$riesgo = ['risk', 'riesgo', 'riesgos', 'nist', 'iso 27005', 'iso 27001', 'fair', 'cobit', 'security', 'seguridad', 'threat'];
$procesos = ['process', 'procesos', 'proceso', 'workflow', 'camunda', 'bizagi', 'pega', 'appian', 'bpmn', 'modeling', 'modelado'];

return [
    'less' => [$a('LeSS', $cs), $a('Large Scale Scrum')],
    'safe' => [$a('SAFe', $cs), $a('Scaled Agile Framework'), $a('Scaled Agile')],
    'rup' => [$a('RUP', $cs), $a('Rational Unified Process')],
    'xp' => [$a('Extreme Programming'), $a('XP', $csWeak), ...$ctx($agil)],
    'octave' => [$a('OCTAVE Allegro'), $a('OCTAVE', $csWeak), ...$ctx($riesgo)],
    'bpm' => [$a('Business Process Management'), $a('BPM', $csWeak), ...$ctx($procesos)],
    'cascada' => [$a('Cascada'), $a('Waterfall')],
];
