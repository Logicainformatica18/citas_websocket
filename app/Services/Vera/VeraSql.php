<?php

namespace App\Services\Vera;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Única puerta para ejecutar el SQL de VERA (el que genera, el guardado y el de los widgets): una sola consulta de
 * lectura, y solo sobre las vistas vera_* y los catálogos académicos y de tendencias.
 */
final class VeraSql
{
    /** Tablas sin filtro propio que VERA puede leer, además de las vistas. */
    public const TABLES = [
        'careers', 'courses', 'career_course', 'course_language', 'course_technology', 'course_methodology', 'certification_course',
        'career_language', 'career_technology', 'career_certification', 'languages', 'technologies', 'methodologies', 'certifications',
        'cities', 'entity_trends', 'macro_trends', 'macro_trend_entity_trend', 'job_roles',
    ];

    private const FORBIDDEN = '/\b(insert|update|delete|drop|alter|truncate|create|grant|revoke|call|execute|prepare|handler|lock|unlock|into|outfile|'
        . 'dumpfile|load_file|sleep|benchmark|get_lock|release_lock|procedure|current_user|session_user|system_user)\b|\b(user|version|database|schema)\s*\(/i';

    private const LITERALS = '/\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.|"")*"/s';

    /** Ejecuta una consulta permitida. @return list<object> */
    public static function run(string $sql): array
    {
        return DB::select(self::check($sql));
    }

    /** Devuelve la consulta lista para ejecutar, o lanza InvalidArgumentException con el motivo. */
    public static function check(string $sql, ?array $tables = null, ?array $schemas = null): string
    {
        $sql = trim((string) preg_replace('/;+\s*$/', '', trim($sql)));
        $bare = strtolower(str_replace('`', '', (string) preg_replace(self::LITERALS, "''", $sql)));

        if (! preg_match('/^\(?\s*(select|with)\b/', $bare)) {
            throw new InvalidArgumentException('Solo se permiten consultas de lectura (SELECT).');
        }
        if (str_contains($bare, ';') || str_contains($bare, '@') || preg_match('~--|/\*|#~', $bare)) {
            throw new InvalidArgumentException('La consulta debe ser una sola, sin comentarios ni variables.');
        }
        if (preg_match(self::FORBIDDEN, $bare, $m)) {
            throw new InvalidArgumentException('Operación no permitida: ' . trim($m[0], ' (') . '.');
        }
        foreach ($schemas ?? self::schemas() as $schema) {
            if (preg_match('/(?<![\w.])' . preg_quote(strtolower($schema), '/') . '\s*\./', $bare)) {
                throw new InvalidArgumentException("No se puede indicar la base de datos ({$schema}).");
            }
        }
        $blocked = array_flip(array_diff(array_map('strtolower', $tables ?? self::databaseTables()), self::TABLES, VeraViews::names()));
        // Cualquier mención a otra tabla se rechaza. "alias.columna" y "AS nombre" no son tablas.
        preg_match_all('/(\bas\s+|\.\s*)?\b([a-z_][a-z0-9_]*)\b/', $bare, $words, PREG_SET_ORDER);
        foreach ($words as $w) {
            if ($w[1] === '' && isset($blocked[$w[2]])) {
                throw new InvalidArgumentException("La tabla {$w[2]} no está entre las permitidas para VERA.");
            }
        }

        return $sql;
    }

    /** Cambia las tablas por sus vistas (fuera de los textos entre comillas). Repetirlo no cambia nada. */
    public static function useViews(string $sql): string
    {
        $parts = preg_split('/(' . substr(self::LITERALS, 1, -2) . ')/s', $sql, -1, PREG_SPLIT_DELIM_CAPTURE);
        $pattern = '/\b(' . implode('|', array_keys(VeraViews::REPLACES)) . ')\b/i';
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $parts[$i] = preg_replace_callback($pattern, fn ($m) => VeraViews::REPLACES[strtolower($m[1])], $part);
            }
        }

        return implode('', $parts);
    }

    /** Filas con el formato que guardan los widgets. */
    public static function widgetRows(array $rows): array
    {
        return array_map(fn ($row) => array_map(fn ($v) => match (true) {
            is_numeric($v) => (float) $v,
            $v === null => 0,
            is_bool($v) => $v ? 1 : 0,
            is_string($v) => trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $v)),
            default => $v,
        }, (array) $row), array_values($rows));
    }

    /** @return list<string> */
    private static function databaseTables(): array
    {
        return Cache::remember('vera_sql:tables', 600, fn () => array_map(
            fn ($r) => $r->t, DB::select('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()')));
    }

    /** @return list<string> */
    private static function schemas(): array
    {
        return Cache::remember('vera_sql:schemas', 600, fn () => array_values(array_unique([DB::getDatabaseName(), 'information_schema', 'mysql',
            'performance_schema', 'sys', ...array_map(fn ($r) => $r->s, DB::select('SELECT schema_name AS s FROM information_schema.schemata'))])));
    }
}
