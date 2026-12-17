<?php

namespace App\Services\JobRoles;

use App\Services\AiClassification\Cost;
use App\Services\AiClassification\OpenAiClient;
use App\Services\Indicators\Facts\RoleFacts;
use App\Services\Indicators\IndicatorFacts;
use App\Support\CurrentSemester;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Detalle de un rol redactado con IA para "Hallazgos por rol": qué hace, cómo lo cubre ISIL (o por qué no) y, en las
 * oportunidades emergentes, la propuesta de carrera que agrupa roles parecidos.
 *
 * - El contexto son datos del Observatorio (títulos agrupados, habilidades, requisitos y funciones de los dos últimos
 *   semestres, cursos y sílabos). La IA elige cursos por número y brechas de una lista ya calculada; parse() rechaza
 *   lo que no esté en ella y cualquier cifra, así el texto no puede traer datos inventados de ese tipo.
 * - Se guarda una fila por rol (job_role_ai_details). Lo que edita I+D va en "manual", tiene prioridad y no se pierde al
 *   regenerar.
 * - stale(): se regenera solo si cambió el rol en el catálogo, los cursos de sus carreras o la mayoría de sus
 *   habilidades principales.
 */
class RoleAiDetail
{
    public const TABLE = 'job_role_ai_details';

    public const VERSION = 'v1';

    public const MODEL = 'gpt-4.1-mini';

    /** La agrupación de propuestas es una sola llamada para todos los emergentes: se usa el modelo que mejor agrupa. */
    public const PROPOSALS_MODEL = 'gpt-4.1';

    public const PROMPT = 'database/data/ai_prompts/rol_detalle_v1.txt';

    public const PROPOSALS_PROMPT = 'database/data/ai_prompts/rol_propuestas_v1.txt';

    /** Campos que I+D puede corregir. */
    public const EDITABLE = ['what', 'coverage', 'proposal', 'proposal_reason'];

    /** Con menos de esta parte de las habilidades principales en común, los datos "cambiaron". */
    private const MIN_OVERLAP = 0.6;

    /** Herramientas que pide casi cualquier oferta: no explican por qué un rol queda sin cubrir. */
    private const GENERIC_TOOLS = ['git', 'github', 'gitlab', 'bitbucket', 'jira', 'confluence', 'bash'];

    private const OUTPUT_TOKENS = 330;

    public float $proposalsUsd = 0.0;

    /** @var array<int, array{proposal:string, proposal_type:string, proposal_reason:string}>|null */
    private ?array $proposals = null;

    public function __construct(private OpenAiClient $client) {}

    public static function available(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    /* ---------------- lectura ---------------- */

    /** @return array<int, array> role_id => detalle que muestra la página */
    public static function forPage(): array
    {
        if (! self::available()) {
            return [];
        }

        return DB::table(self::TABLE)->get()->mapWithKeys(fn ($r) => [(int) $r->job_role_id => self::present($r)])->all();
    }

    public static function present(object $row): array
    {
        $manual = json_decode((string) $row->manual, true) ?: [];

        return array_merge(json_decode($row->ai, true), $manual, [
            'edited' => array_keys($manual),
            'edited_at' => $row->edited_at ? date('d/m/Y', strtotime($row->edited_at)) : null,
            'model' => $row->model,
            'version' => $row->prompt_version,
            'generated_at' => date('d/m/Y', strtotime($row->generated_at)),
        ]);
    }

    /* ---------------- contexto ---------------- */

    /** Roles activos del catálogo. @return array<int, object> */
    public static function roles(array $slugs = []): array
    {
        return DB::table('job_roles')->where('active', true)->when($slugs, fn ($q) => $q->whereIn('slug', $slugs))
            ->orderBy('sort')->orderBy('id')->get()->keyBy('id')->all();
    }

    public function context(object $role): array
    {
        $careers = DB::table('careers')->where('active', 1)->pluck('name', 'id')->all();
        $skills = $this->facts($role, RoleFacts::INDICATOR, 'habilidad', 18);
        $titles = $this->facts($role, RoleFacts::TITLES_INDICATOR, null, 12);
        $asked = $this->items($role, 'requisito', ['tecnologia', 'conocimiento'], 15);

        // Qué enseña ISIL, en cualquier carrera, de lo que pide el rol
        $taught = $missing = [];
        foreach (array_unique(array_merge($skills, $asked)) as $s) {
            $ids = IsilCourses::teaching($s);
            if ($ids) {
                $taught[$s] = $ids;
            } elseif (mb_strlen($s) >= 3 && ! in_array(mb_strtolower($s), self::GENERIC_TOOLS, true)) {   // "C" o "R" no se pueden buscar en el texto: no se afirma que falten
                $missing[] = $s;
            }
        }

        // Carreras que se comparan: las del rol; en emergentes y transversales, además, las que más enseñan de lo que pide
        $ids = array_values(array_filter([(int) $role->career_id, (int) $role->career2_id]));
        if ($role->kind !== 'carrera') {
            $ids = array_slice(array_values(array_unique(array_merge($ids, self::closest($taught, array_keys($careers))))), 0, 3);
        }
        $ids = array_values(array_filter($ids, fn ($id) => isset($careers[$id])));
        $courses = [];
        foreach ($ids as $id) {
            $courses += IsilCourses::ofCareer($id);
        }
        // Dos cursos por habilidad; primero los de las carreras comparadas, que son los que la IA puede citar
        $all = IsilCourses::all();
        $taughtIn = array_map(function (array $ids) use ($all, $courses) {
            usort($ids, fn ($a, $b) => isset($courses[$b]) <=> isset($courses[$a]));

            return array_map(fn ($id) => $all[$id]['name'], array_slice($ids, 0, 2));
        }, $taught);
        $competencies = DB::table('competencies')->whereIn('career_id', $ids ?: [0])->orderBy('career_id')->orderBy('id')->get(['career_id', 'name'])
            ->groupBy('career_id')->map(fn ($g) => $g->pluck('name')->all())->all();

        return ['role' => $role, 'careers' => array_intersect_key($careers, array_flip($ids)), 'career_ids' => $ids, 'courses' => $courses,
            'competencies' => $competencies, 'titles' => $titles, 'skills' => $skills, 'asked' => $asked,
            'functions' => $this->items($role, 'funcion', [], 10), 'taught' => $taughtIn, 'missing' => $missing];
    }

    /** Carreras ordenadas por cuántas de las habilidades enseñadas dictan. */
    private static function closest(array $taught, array $careerIds): array
    {
        $score = array_fill_keys($careerIds, 0);
        $all = IsilCourses::all();
        foreach ($taught as $courseIds) {
            $of = [];
            foreach ($courseIds as $id) {
                foreach ($all[$id]['careers'] as $c) {
                    $of[$c] = true;
                }
            }
            foreach (array_keys($of) as $c) {
                $score[$c] = ($score[$c] ?? 0) + 1;
            }
        }
        $score = array_filter($score);
        arsort($score);

        return array_keys($score);
    }

    /** Semestre en curso y anterior (así al empezar un semestre no se parte de pocos datos). */
    private static function inPeriods($query)
    {
        ['year' => $y, 'period' => $p] = CurrentSemester::current();
        [$py, $pp] = $p === 's1' ? [$y - 1, 's2'] : [$y, 's1'];

        return $query->where(fn ($q) => $q->where(fn ($w) => $w->where('year', $y)->where('period', $p))
            ->orWhere(fn ($w) => $w->where('year', $py)->where('period', $pp)));
    }

    /** @return list<string> */
    private function facts(object $role, string $indicator, ?string $source, int $limit): array
    {
        return self::inPeriods(DB::table(IndicatorFacts::TABLE)->where('indicator', $indicator)->where('role_id', $role->id))
            ->when($source, fn ($q) => $q->where('source', $source))->whereNotNull('company')
            ->groupBy('company')->orderByRaw('SUM(n) DESC')->orderBy('company')->limit($limit)->pluck('company')->all();
    }

    /** @return list<string> */
    private function items(object $role, string $class, array $types, int $limit): array
    {
        if (! Schema::hasTable('requirement_indicator_period')) {
            return [];
        }

        return self::inPeriods(DB::table('requirement_indicator_period')->where('role_id', $role->id)->where('scope', 'todos')->where('class', $class))
            ->when($types, fn ($q) => $q->whereIn('type', $types))
            ->groupBy('key')->havingRaw('SUM(n_required + n_desirable) >= 2')
            ->orderByRaw('SUM(n_required + n_desirable) DESC')->orderBy('key')->limit($limit)->pluck('key')->all();
    }

    /** Mensaje de usuario con los datos del rol. */
    public static function message(array $c): string
    {
        $r = $c['role'];
        $list = fn (array $a) => $a ? implode('; ', $a) : '(sin datos)';
        $out = ["ROL: {$r->name}", "TIPO: {$r->kind}", 'DESCRIPCIÓN DEL CATÁLOGO: ' . ($r->description ?: '—')];
        if ($r->kind === 'carrera') {
            $out[] = 'CARRERA PRINCIPAL: ' . ($c['careers'][$r->career_id] ?? '—');
            $out[] = 'CARRERA SECUNDARIA: ' . ($c['careers'][$r->career2_id] ?? '—');
        } else {
            $out[] = 'CARRERAS DE ISIL MÁS CERCANAS: ' . $list(array_map(fn ($id) => $c['careers'][$id], $c['career_ids']));
        }
        $out[] = 'TÍTULOS EN LAS OFERTAS: ' . $list($c['titles']);
        $out[] = 'FUNCIONES EN LAS OFERTAS: ' . $list($c['functions']);
        $out[] = 'PIDEN: ' . $list(array_values(array_unique(array_merge($c['asked'], $c['skills']))));
        $taught = [];
        foreach ($c['taught'] as $skill => $names) {
            $taught[] = "{$skill} (en: " . implode(', ', $names) . ')';
        }
        $out[] = 'APARECE EN CURSOS DE ISIL: ' . $list($taught);
        $out[] = 'NO APARECE EN LOS CURSOS: ' . $list($c['missing']);
        foreach ($c['career_ids'] as $id) {
            $out[] = "COMPETENCIAS DE {$c['careers'][$id]}: " . $list($c['competencies'][$id] ?? []);
        }
        $out[] = 'CURSOS DE ESAS CARRERAS (número | curso | carreras | contenido):';
        foreach ($c['courses'] as $id => $course) {
            $of = implode(', ', array_intersect_key($c['careers'], array_flip($course['careers'])));
            $out[] = "{$id} | {$course['name']} | {$of} | " . ($course['purpose'] ?: '—')
                . ($course['links'] ? ' [' . implode(', ', array_slice($course['links'], 0, 6)) . ']' : '');
        }

        return implode("\n", $out);
    }

    /* ---------------- generación ---------------- */

    /** @return array{model:string, roles:int, in:int, out:int, usd:float} */
    public function estimate(array $roles, string $model = self::MODEL): array
    {
        $system = self::prompt(self::PROMPT);
        $in = 0;
        foreach ($roles as $role) {
            $in += Cost::tokens($system . self::message($this->context($role)));
        }
        $out = count($roles) * self::OUTPUT_TOKENS;

        return ['model' => $model, 'roles' => count($roles), 'in' => $in, 'out' => $out, 'usd' => round(Cost::usd($model, $in, 0, $out), 4)];
    }

    /** Genera el detalle de un rol y, con $save, lo guarda sin tocar lo editado a mano. Devuelve el detalle + usd. */
    public function generate(object $role, ?string $by = null, string $model = self::MODEL, bool $save = true): array
    {
        $c = $this->context($role);
        $system = self::prompt(self::PROMPT);
        $user = self::message($c);
        $in = $out = 0;
        $usd = 0.0;
        $error = '';
        $ai = null;
        for ($try = 1; $ai === null; $try++) {
            $resp = $this->client->chat($model, $system, $user . ($error ? "\n\nTu respuesta anterior no sirve: {$error}. Corrígela." : ''));
            $in += $resp['in'];
            $out += $resp['out'];
            $usd += Cost::usd($model, $resp['in'], $resp['cached'], $resp['out']);
            try {
                $ai = self::parse($resp['content'], $c);
            } catch (RuntimeException $e) {
                $error = $e->getMessage();
                if ($try >= 3) {
                    throw new RuntimeException("{$role->name}: {$error}");
                }
            }
        }
        if ($role->kind === 'emergente') {
            $ai += $this->proposalOf($role);
        }
        if (! $save) {
            return $ai + ['usd' => $usd];
        }
        DB::table(self::TABLE)->updateOrInsert(['job_role_id' => $role->id], [
            'ai' => json_encode($ai, JSON_UNESCAPED_UNICODE),
            'snapshot' => json_encode(self::snapshot($c), JSON_UNESCAPED_UNICODE),
            'model' => $model, 'prompt_version' => self::VERSION, 'tokens_in' => $in, 'tokens_out' => $out, 'cost_usd' => $usd,
            'generated_at' => CurrentSemester::now()->toDateTimeString(), 'generated_by' => $by,
        ]);

        return self::present(DB::table(self::TABLE)->where('job_role_id', $role->id)->first()) + ['usd' => $usd];
    }

    /** Valida la respuesta contra el contexto. Lanza RuntimeException con el motivo si no sirve. */
    public static function parse(string $content, array $c): array
    {
        $d = json_decode($content, true);
        $what = trim((string) ($d['que_hace'] ?? ''));
        $coverage = trim((string) ($d['cobertura'] ?? ''));
        if (mb_strlen($what) < 40 || mb_strlen($coverage) < 60) {
            throw new RuntimeException('faltan "que_hace" o "cobertura"');
        }
        if (mb_strlen($what) > 450 || mb_strlen($coverage) > 800) {
            throw new RuntimeException('los textos son demasiado largos');
        }
        // Cifras: solo las que forman parte de un nombre recibido ("ISO 27001", "Web3")
        $known = self::message($c);
        preg_match_all('/\p{L}*\d[\d.,]*\s?%?/u', $what . ' ' . $coverage, $m);
        foreach ($m[0] as $number) {
            if (str_contains($number, '%') || ! str_contains($known, rtrim($number, '., '))) {
                throw new RuntimeException("contiene una cifra que no está en los datos ({$number})");
            }
        }
        // Los números que no están en la lista se descartan: solo se muestran cursos reales. Si no queda ninguno, se rechaza.
        $chosen = array_values(array_unique(array_map('intval', (array) ($d['cursos'] ?? []))));
        $courses = array_values(array_intersect($chosen, array_keys($c['courses'])));
        if (! $courses) {
            throw new RuntimeException('"cursos" debe tener números de la lista' . ($chosen ? ' (no existen: ' . implode(', ', $chosen) . ')' : ''));
        }
        $gaps = [];
        if ($c['role']->kind === 'emergente') {
            $gaps = array_values(array_unique(array_intersect(array_map('strval', (array) ($d['brechas'] ?? [])), $c['missing'])));
            if (! $gaps && $c['missing']) {
                throw new RuntimeException('"brechas" debe copiar elementos de NO APARECE EN LOS CURSOS');
            }
        }

        return [
            'what' => $what,
            'coverage' => $coverage,
            'careers' => array_map(fn ($id) => $c['careers'][$id], $c['career_ids']),
            'courses' => array_map(fn ($id) => ['name' => $c['courses'][$id]['name'],
                'careers' => array_values(array_intersect_key($c['careers'], array_flip($c['courses'][$id]['careers'])))], array_slice($courses, 0, 6)),
            'gaps' => array_slice($gaps, 0, 6),
        ];
    }

    /**
     * Guarda las correcciones de I+D. Un texto vacío o igual al de la IA quita la corrección. El nombre de una propuesta
     * se cambia en todos los roles que la comparten, para no romper el grupo.
     *
     * @param  array<string, ?string>  $values  campos de EDITABLE
     */
    public static function edit(int $roleId, array $values, string $by): array
    {
        $row = DB::table(self::TABLE)->where('job_role_id', $roleId)->first();
        if (! $row) {
            throw new RuntimeException('El rol aún no tiene detalle');
        }
        $values = array_intersect_key($values, array_flip(self::EDITABLE));
        $now = CurrentSemester::now()->toDateTimeString();
        $apply = function (object $r, array $values) use ($by, $now): void {
            $ai = json_decode($r->ai, true);
            $manual = json_decode((string) $r->manual, true) ?: [];
            foreach ($values as $k => $v) {
                $v = trim((string) $v);
                if ($v === '' || $v === ($ai[$k] ?? null)) {
                    unset($manual[$k]);
                } else {
                    $manual[$k] = $v;
                }
            }
            DB::table(self::TABLE)->where('id', $r->id)->update(['manual' => $manual ? json_encode($manual, JSON_UNESCAPED_UNICODE) : null,
                'edited_by' => $manual ? $by : null, 'edited_at' => $manual ? $now : null]);
        };
        DB::transaction(function () use ($row, $values, $apply) {
            if (array_key_exists('proposal', $values)) {
                $current = self::present($row)['proposal'] ?? null;
                foreach (DB::table(self::TABLE)->where('id', '<>', $row->id)->get() as $other) {
                    if ($current !== null && (self::present($other)['proposal'] ?? null) === $current) {
                        $apply($other, ['proposal' => $values['proposal']]);
                    }
                }
            }
            $apply($row, $values);
        });

        return self::present(DB::table(self::TABLE)->where('id', $row->id)->first());
    }

    /* ---------------- propuestas de carrera (roles emergentes) ---------------- */

    /** Propuesta de un rol emergente: la guardada o, si falta, la de una agrupación nueva de todos los emergentes. */
    private function proposalOf(object $role): array
    {
        $this->proposals ??= self::savedProposals();
        if (! isset($this->proposals[$role->id])) {
            $this->proposals += $this->groupProposals($this->proposals);
        }

        return $this->proposals[$role->id] ?? [];
    }

    private static function savedProposals(): array
    {
        $out = [];
        foreach (DB::table(self::TABLE)->get(['job_role_id', 'ai', 'manual']) as $r) {
            $d = array_merge(json_decode($r->ai, true), json_decode((string) $r->manual, true) ?: []);
            if (! empty($d['proposal'])) {
                $out[(int) $r->job_role_id] = ['proposal' => $d['proposal'], 'proposal_type' => $d['proposal_type'] ?? 'carrera',
                    'proposal_reason' => $d['proposal_reason'] ?? ''];
            }
        }

        return $out;
    }

    /** Agrupa TODOS los roles emergentes en una sola llamada, para que los parecidos compartan propuesta. */
    public function groupProposals(array $saved = [], string $model = self::PROPOSALS_MODEL): array
    {
        $roles = array_values(array_filter(self::roles(), fn ($r) => $r->kind === 'emergente'));
        $lines = [];
        foreach ($roles as $i => $r) {
            $c = $this->context($r);
            $lines[] = ($i + 1) . " | {$r->name} | {$r->description} | Piden: "
                . implode(', ', array_slice(array_unique(array_merge($c['skills'], $c['asked'])), 0, 10))
                . ' | Carrera más cercana: ' . ($c['careers'][$c['career_ids'][0] ?? 0] ?? '—');
        }
        $user = 'CARRERAS QUE YA TIENE ISIL: ' . implode('; ', DB::table('careers')->where('active', 1)->pluck('name')->all()) . "\n";
        if ($saved) {
            $user .= 'PROPUESTAS EXISTENTES: ' . implode('; ', array_unique(array_column($saved, 'proposal'))) . "\n";
        }
        $resp = $this->client->chat($model, self::prompt(self::PROPOSALS_PROMPT), $user . "ROLES (número | rol | qué hace | datos):\n" . implode("\n", $lines));
        $this->proposalsUsd += Cost::usd($model, $resp['in'], $resp['cached'], $resp['out']);
        $out = [];
        foreach (json_decode($resp['content'], true)['propuestas'] ?? [] as $p) {
            $name = trim((string) ($p['nombre'] ?? ''));
            foreach ((array) ($p['roles'] ?? []) as $n) {
                $role = $roles[(int) $n - 1] ?? null;
                if ($name !== '' && $role && ! isset($out[(int) $role->id])) {
                    $out[(int) $role->id] = ['proposal' => $name, 'proposal_type' => ($p['tipo'] ?? '') === 'carrera' ? 'carrera' : 'especialización',
                        'proposal_reason' => trim((string) ($p['motivo'] ?? ''))];
                }
            }
        }
        if (count($out) < count($roles)) {
            throw new RuntimeException('La agrupación dejó roles emergentes sin propuesta');
        }

        return $out;
    }

    /* ---------------- ¿hay que regenerar? ---------------- */

    private static function snapshot(array $c): array
    {
        $r = $c['role'];

        return ['role' => [$r->name, $r->kind, (int) $r->career_id, (int) $r->career2_id, (string) $r->description],
            'courses' => array_keys($c['courses']), 'skills' => array_slice($c['skills'], 0, 10)];
    }

    /** Motivo por el que el detalle guardado quedó viejo, o null si sigue vigente. */
    public static function changed(array $old, array $new): ?string
    {
        if ($old['role'] !== $new['role']) {
            return 'cambió el rol en el catálogo';
        }
        // En los emergentes las carreras cercanas pueden rotar: solo importa si la mayoría de los cursos es otra
        if (self::overlap($old['courses'], $new['courses']) < ($new['role'][1] === 'carrera' ? 0.9 : self::MIN_OVERLAP)) {
            return 'cambiaron los cursos de sus carreras';
        }
        if (self::overlap($old['skills'], $new['skills']) < self::MIN_OVERLAP) {
            return 'cambiaron sus habilidades principales';
        }

        return null;
    }

    private static function overlap(array $a, array $b): float
    {
        $max = max(count($a), count($b));

        return $max === 0 ? 1.0 : count(array_intersect($a, $b)) / $max;
    }

    /** Roles sin detalle o con datos que cambiaron. @return array<int, string> role_id => motivo */
    public function stale(array $roles): array
    {
        $saved = DB::table(self::TABLE)->pluck('snapshot', 'job_role_id');
        $out = [];
        foreach ($roles as $id => $role) {
            $why = isset($saved[$id]) ? self::changed(json_decode($saved[$id], true), self::snapshot($this->context($role))) : 'sin detalle';
            if ($why !== null) {
                $out[$id] = $why;
            }
        }

        return $out;
    }

    private static function prompt(string $file): string
    {
        return trim((string) file_get_contents(base_path($file)));
    }
}
