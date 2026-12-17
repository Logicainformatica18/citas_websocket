<?php

namespace App\Services\JobRoles;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lo que enseña ISIL, para comparar con un rol: cursos por carrera con su propósito (sumilla del sílabo), lo que tienen
 * vinculado (lenguajes, tecnologías, metodologías, certificaciones) y el texto del sílabo para saber si un tema aparece.
 * Los sílabos se relacionan por course_id y, si no lo tienen, por el nombre del curso. Se carga una vez por proceso.
 */
final class IsilCourses
{
    private const ACRONYMS = ['TI', 'BI', 'IA', 'SQL', 'ERP', 'CRM', 'SAP', 'PMI', 'UX', 'UI', 'UX/UI', 'IT', 'IOT', 'API', 'APIS', 'AWS',
        'TIC', 'CCNA', 'ITIL', 'II', 'III', 'IV'];

    /** Cursos de habilidades personales: no prueban que ISIL forme para un rol técnico. */
    private const SOFT = '/^(direcci[oó]n de personas|competencias intrapersonales|comunicaci[oó]n escrita|habilidades de presentaci[oó]n)/iu';

    /** @var array<int, array{id:int, name:string, careers:list<int>, purpose:string, links:list<string>, text:string}>|null */
    private static ?array $courses = null;

    /** @return array<int, array{id:int, name:string, careers:list<int>, purpose:string, links:list<string>, text:string}> */
    public static function all(): array
    {
        if (self::$courses !== null) {
            return self::$courses;
        }
        $active = DB::table('careers')->where('active', 1)->pluck('id')->all();
        $careers = [];
        foreach (DB::table('career_course')->whereIn('career_id', $active)->orderBy('career_id')->get(['career_id', 'course_id']) as $r) {
            $careers[$r->course_id][(int) $r->career_id] = (int) $r->career_id;
        }
        $links = [];
        foreach ([['course_technology', 'technologies', 'technology_id'], ['course_language', 'languages', 'language_id'],
            ['course_methodology', 'methodologies', 'methodology_id'], ['certification_course', 'certifications', 'certification_id']] as [$pivot, $table, $key]) {
            foreach (DB::table("{$pivot} as p")->join("{$table} as t", 't.id', '=', "p.{$key}")->orderBy('t.name')->get(['p.course_id', 't.name']) as $r) {
                $links[$r->course_id][$r->name] = $r->name;
            }
        }
        // Sílabo de cada curso: el último por id; el vinculado (course_id) manda sobre el que coincide por nombre
        $byName = $byId = [];
        foreach (DB::table('syllabus')->whereNotNull('raw_text')->whereNull('superseded_at')->orderBy('id')
            ->get(['course_id', 'course_name', 'filename', 'structured_data', 'raw_text']) as $s) {
            if ($s->course_id) {
                $byId[$s->course_id] = $s->raw_text;
            }
            $file = preg_replace('/^(\d{6}|TBD)_/', '', pathinfo((string) $s->filename, PATHINFO_FILENAME));
            foreach ([$s->course_name, json_decode((string) $s->structured_data, true)['curso'] ?? null, $file] as $name) {
                if ($name) {
                    $byName[self::key($name)] = $s->raw_text;
                }
            }
        }

        $out = [];
        foreach (DB::table('courses')->whereIn('id', array_keys($careers))->orderBy('id')->get(['id', 'name']) as $c) {
            $text = (string) ($byId[$c->id] ?? $byName[self::key($c->name)] ?? '');
            $out[(int) $c->id] = ['id' => (int) $c->id, 'name' => self::displayName($c->name), 'careers' => array_values($careers[$c->id]),
                'purpose' => self::purpose($text), 'links' => array_values($links[$c->id] ?? []), 'text' => $text];
        }

        return self::$courses = $out;
    }

    /** Cursos técnicos de una carrera (sin los generales: ética, entorno de negocios, resiliencia…). */
    public static function ofCareer(int $careerId): array
    {
        return array_filter(self::all(), fn ($c) => in_array($careerId, $c['careers'], true) && ! self::isGeneral($c));
    }

    /** General = de habilidades personales, o lo llevan casi todas las carreras sin ninguna tecnología vinculada. */
    public static function isGeneral(array $course): bool
    {
        return preg_match(self::SOFT, $course['name']) === 1 || (count($course['careers']) >= 6 && $course['links'] === []);
    }

    /** Cursos donde aparece una habilidad: vinculada al curso o mencionada en su nombre o sílabo. @return list<int> */
    public static function teaching(string $skill): array
    {
        $ids = [];
        // Nombres muy cortos (R, C, Go) dan falsos positivos en el texto: solo cuentan si están vinculados
        $re = mb_strlen($skill) >= 3 ? '/(?<![\p{L}\p{N}])' . preg_quote($skill, '/') . '(?![\p{L}\p{N}+#])/iu' : null;
        $key = mb_strtolower($skill);
        foreach (self::all() as $id => $c) {
            if (in_array($key, array_map('mb_strtolower', $c['links']), true)
                || ($re && preg_match($re, $c['name'] . "\n" . $c['text']) === 1)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** Propósito del curso: la sumilla sin su fórmula inicial, recortada. */
    public static function purpose(string $syllabus, int $max = 230): string
    {
        if (preg_match('/Sumilla\s*(.*?)\n\s*(?:III|3)\s*\./isu', $syllabus, $m) !== 1) {
            return '';
        }
        $t = trim((string) preg_replace(['/[•\s]+/u', '/Las unidades de aprendizaje.*?(?:son|a)\s*(?:las siguientes)?\s*:/iu'], [' ', 'Temas:'], $m[1]));
        $t = (string) preg_replace('/^.*?prop[óo]sito(?: de)?(?: es)?(?: que)?\b[\s:]*/iu', '', $t, 1);

        return Str::limit($t, $max, '…');
    }

    /** "ADMINISTRACIÓN DE BASE DE DATOS" → "Administración de base de datos" (respeta siglas). */
    public static function displayName(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $words = array_map(fn ($w) => in_array(mb_strtoupper($w), self::ACRONYMS, true) ? mb_strtoupper($w) : mb_strtolower($w), explode(' ', $name));

        return Str::ucfirst(implode(' ', $words));
    }

    private static function key(string $name): string
    {
        return trim((string) preg_replace('/[^A-Z0-9]+/', ' ', strtoupper(Str::ascii($name))));
    }
}
