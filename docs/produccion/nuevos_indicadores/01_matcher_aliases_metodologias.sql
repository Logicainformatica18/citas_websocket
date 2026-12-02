-- Generado por docs/produccion/herramientas/generar_aliases_sql.php methodologies methodology metodologias
-- 7 entidades. Las entidades que no existan en este entorno se omiten solas (JOIN por slug).
DELETE a FROM market_entity_aliases a JOIN market_entities me ON me.id = a.market_entity_id
 WHERE me.entity_type = 'methodology' AND a.notes = '[seed metodologias]';
SELECT CONCAT('Reglas sembradas anteriores borradas: ', ROW_COUNT()) AS resultado;

-- less
INSERT IGNORE INTO market_entity_aliases (market_entity_id, kind, pattern, case_sensitive, is_regex, is_weak, window_chars, notes, created_at, updated_at)
SELECT me.id, r.kind, r.pattern, r.cs, r.rx, r.weak, r.win, '[seed metodologias]', NOW(), NOW()
  FROM market_entities me
  JOIN (
    SELECT 'alias' AS kind, CAST('' AS CHAR(191)) AS pattern, 0 AS cs, 0 AS rx, 0 AS weak, CAST(NULL AS UNSIGNED) AS win FROM DUAL WHERE FALSE
    UNION ALL SELECT 'alias', 'LeSS', 1, 0, 0, NULL
    UNION ALL SELECT 'alias', 'Large Scale Scrum', 0, 0, 0, NULL
  ) r
 WHERE me.entity_type = 'methodology' AND me.slug = 'less'
   AND NOT EXISTS (SELECT 1 FROM market_entity_aliases x WHERE x.market_entity_id = me.id AND x.kind = r.kind
                   AND x.pattern = r.pattern COLLATE utf8mb4_bin AND x.case_sensitive = r.cs);

-- safe
INSERT IGNORE INTO market_entity_aliases (market_entity_id, kind, pattern, case_sensitive, is_regex, is_weak, window_chars, notes, created_at, updated_at)
SELECT me.id, r.kind, r.pattern, r.cs, r.rx, r.weak, r.win, '[seed metodologias]', NOW(), NOW()
  FROM market_entities me
  JOIN (
    SELECT 'alias' AS kind, CAST('' AS CHAR(191)) AS pattern, 0 AS cs, 0 AS rx, 0 AS weak, CAST(NULL AS UNSIGNED) AS win FROM DUAL WHERE FALSE
    UNION ALL SELECT 'alias', 'SAFe', 1, 0, 0, NULL
    UNION ALL SELECT 'alias', 'Scaled Agile Framework', 0, 0, 0, NULL
    UNION ALL SELECT 'alias', 'Scaled Agile', 0, 0, 0, NULL
  ) r
 WHERE me.entity_type = 'methodology' AND me.slug = 'safe'
   AND NOT EXISTS (SELECT 1 FROM market_entity_aliases x WHERE x.market_entity_id = me.id AND x.kind = r.kind
                   AND x.pattern = r.pattern COLLATE utf8mb4_bin AND x.case_sensitive = r.cs);

-- rup
INSERT IGNORE INTO market_entity_aliases (market_entity_id, kind, pattern, case_sensitive, is_regex, is_weak, window_chars, notes, created_at, updated_at)
SELECT me.id, r.kind, r.pattern, r.cs, r.rx, r.weak, r.win, '[seed metodologias]', NOW(), NOW()
  FROM market_entities me
  JOIN (
    SELECT 'alias' AS kind, CAST('' AS CHAR(191)) AS pattern, 0 AS cs, 0 AS rx, 0 AS weak, CAST(NULL AS UNSIGNED) AS win FROM DUAL WHERE FALSE
    UNION ALL SELECT 'alias', 'RUP', 1, 0, 0, NULL
    UNION ALL SELECT 'alias', 'Rational Unified Process', 0, 0, 0, NULL
  ) r
 WHERE me.entity_type = 'methodology' AND me.slug = 'rup'
   AND NOT EXISTS (SELECT 1 FROM market_entity_aliases x WHERE x.market_entity_id = me.id AND x.kind = r.kind
                   AND x.pattern = r.pattern COLLATE utf8mb4_bin AND x.case_sensitive = r.cs);

-- xp
INSERT IGNORE INTO market_entity_aliases (market_entity_id, kind, pattern, case_sensitive, is_regex, is_weak, window_chars, notes, created_at, updated_at)
SELECT me.id, r.kind, r.pattern, r.cs, r.rx, r.weak, r.win, '[seed metodologias]', NOW(), NOW()
  FROM market_entities me
  JOIN (
    SELECT 'alias' AS kind, CAST('' AS CHAR(191)) AS pattern, 0 AS cs, 0 AS rx, 0 AS weak, CAST(NULL AS UNSIGNED) AS win FROM DUAL WHERE FALSE
    UNION ALL SELECT 'alias', 'Extreme Programming', 0, 0, 0, NULL
    UNION ALL SELECT 'alias', 'XP', 1, 0, 1, NULL
    UNION ALL SELECT 'context', 'agile', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'ágil', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'agil', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'scrum', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'kanban', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'lean', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'methodology', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'methodologies', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'metodología', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'metodologías', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'framework', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'pair programming', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'tdd', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'sprint', 0, 0, 0, 80
  ) r
 WHERE me.entity_type = 'methodology' AND me.slug = 'xp'
   AND NOT EXISTS (SELECT 1 FROM market_entity_aliases x WHERE x.market_entity_id = me.id AND x.kind = r.kind
                   AND x.pattern = r.pattern COLLATE utf8mb4_bin AND x.case_sensitive = r.cs);

-- octave
INSERT IGNORE INTO market_entity_aliases (market_entity_id, kind, pattern, case_sensitive, is_regex, is_weak, window_chars, notes, created_at, updated_at)
SELECT me.id, r.kind, r.pattern, r.cs, r.rx, r.weak, r.win, '[seed metodologias]', NOW(), NOW()
  FROM market_entities me
  JOIN (
    SELECT 'alias' AS kind, CAST('' AS CHAR(191)) AS pattern, 0 AS cs, 0 AS rx, 0 AS weak, CAST(NULL AS UNSIGNED) AS win FROM DUAL WHERE FALSE
    UNION ALL SELECT 'alias', 'OCTAVE Allegro', 0, 0, 0, NULL
    UNION ALL SELECT 'alias', 'OCTAVE', 1, 0, 1, NULL
    UNION ALL SELECT 'context', 'risk', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'riesgo', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'riesgos', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'nist', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'iso 27005', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'iso 27001', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'fair', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'cobit', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'security', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'seguridad', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'threat', 0, 0, 0, 80
  ) r
 WHERE me.entity_type = 'methodology' AND me.slug = 'octave'
   AND NOT EXISTS (SELECT 1 FROM market_entity_aliases x WHERE x.market_entity_id = me.id AND x.kind = r.kind
                   AND x.pattern = r.pattern COLLATE utf8mb4_bin AND x.case_sensitive = r.cs);

-- bpm
INSERT IGNORE INTO market_entity_aliases (market_entity_id, kind, pattern, case_sensitive, is_regex, is_weak, window_chars, notes, created_at, updated_at)
SELECT me.id, r.kind, r.pattern, r.cs, r.rx, r.weak, r.win, '[seed metodologias]', NOW(), NOW()
  FROM market_entities me
  JOIN (
    SELECT 'alias' AS kind, CAST('' AS CHAR(191)) AS pattern, 0 AS cs, 0 AS rx, 0 AS weak, CAST(NULL AS UNSIGNED) AS win FROM DUAL WHERE FALSE
    UNION ALL SELECT 'alias', 'Business Process Management', 0, 0, 0, NULL
    UNION ALL SELECT 'alias', 'BPM', 1, 0, 1, NULL
    UNION ALL SELECT 'context', 'process', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'procesos', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'proceso', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'workflow', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'camunda', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'bizagi', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'pega', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'appian', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'bpmn', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'modeling', 0, 0, 0, 80
    UNION ALL SELECT 'context', 'modelado', 0, 0, 0, 80
  ) r
 WHERE me.entity_type = 'methodology' AND me.slug = 'bpm'
   AND NOT EXISTS (SELECT 1 FROM market_entity_aliases x WHERE x.market_entity_id = me.id AND x.kind = r.kind
                   AND x.pattern = r.pattern COLLATE utf8mb4_bin AND x.case_sensitive = r.cs);

-- cascada
INSERT IGNORE INTO market_entity_aliases (market_entity_id, kind, pattern, case_sensitive, is_regex, is_weak, window_chars, notes, created_at, updated_at)
SELECT me.id, r.kind, r.pattern, r.cs, r.rx, r.weak, r.win, '[seed metodologias]', NOW(), NOW()
  FROM market_entities me
  JOIN (
    SELECT 'alias' AS kind, CAST('' AS CHAR(191)) AS pattern, 0 AS cs, 0 AS rx, 0 AS weak, CAST(NULL AS UNSIGNED) AS win FROM DUAL WHERE FALSE
    UNION ALL SELECT 'alias', 'Cascada', 0, 0, 0, NULL
    UNION ALL SELECT 'alias', 'Waterfall', 0, 0, 0, NULL
  ) r
 WHERE me.entity_type = 'methodology' AND me.slug = 'cascada'
   AND NOT EXISTS (SELECT 1 FROM market_entity_aliases x WHERE x.market_entity_id = me.id AND x.kind = r.kind
                   AND x.pattern = r.pattern COLLATE utf8mb4_bin AND x.case_sensitive = r.cs);

SELECT CONCAT('Reglas sembradas: ', COUNT(*), ' (esperadas 51)') AS resultado
  FROM market_entity_aliases a JOIN market_entities me ON me.id = a.market_entity_id
 WHERE me.entity_type = 'methodology' AND a.notes = '[seed metodologias]';
