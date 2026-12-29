<?php

namespace App\Services\Requirements;

use App\Services\AiClassification\Cost;
use App\Services\AiClassification\OpenAiClient;
use App\Services\JobRoles\IsilCourses;
use App\Support\CurrentSemester;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Cobertura de ISIL de los requisitos técnicos y funciones del catálogo: cubierto, parcial o no_cubierto frente a los
 * sílabos de las carreras activas (requirement_item_coverage).
 *
 * 1. Se buscan los fragmentos de sílabo más cercanos (SyllabusPassages: por palabra, con variantes y sinónimos, y por
 *    significado). 2. La IA decide y cita un fragmento. 3. guard() comprueba que la cita sea literal y que "cubierto" sea
 *    contenido central; si no, baja a parcial. 4. Lo "no cubierto" se busca otra vez con los sinónimos que propone la IA.
 * 5. Una segunda revisión, más estricta, confirma que la cita trate el mismo tema. Sin cita válida no se guarda como cubierto ni parcial.
 *
 * Solo se evalúan los elementos que llegan a DEMAND % en algún rol, carrera o ámbito con muestra suficiente (pending()).
 */
class RequirementCoverage
{
    public const TABLE = 'requirement_item_coverage';

    public const MODEL = 'gpt-4.1-mini';

    public const VERSION = 'v1';

    /** Alta demanda: % de las ofertas del filtro que lo piden. */
    public const DEMAND = 5.0;

    public const STATUSES = ['cubierto', 'parcial', 'no_cubierto'];

    /** Gasto máximo acumulado de la evaluación inicial (USD). */
    public const MAX_USD = 0.60;

    /**
     * Revisión de las funciones y de los productos que el sílabo no nombra: el modelo pequeño los da por enseñados con
     * cualquier cita parecida.
     */
    public const STRICT_MODEL = 'gpt-4.1';

    private const PROMPT = 'database/data/ai_prompts/cobertura_isil_v1.txt';

    private const REVIEW_PROMPT = 'database/data/ai_prompts/cobertura_isil_revision_v1.txt';

    private const PER_REQUEST = 6;

    private const PER_REVIEW = 20;

    /** Veces que un tema debe aparecer en el temario de un curso para ser central si no está en su propósito. */
    private const CENTRAL_MENTIONS = 3;

    public float $usd = 0.0;

    public function __construct(private OpenAiClient $ai, private SyllabusPassages $passages) {}

    public static function available(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    /* ---------------- qué se evalúa ---------------- */

    /**
     * Elementos que alcanzan la demanda mínima en el semestre actual o el anterior y aún no tienen cobertura, de más a
     * menos pedidos.
     *
     * @return list<int>
     */
    public static function pending(bool $all = false): array
    {
        ['year' => $y, 'period' => $p] = CurrentSemester::current();
        [$py, $pp] = $p === 's1' ? [$y - 1, 's2'] : [$y, 's1'];
        $languages = self::languageKeys();

        return DB::table('requirement_indicator_period as r')->join(RequirementCatalog::ITEMS . ' as i', 'i.id', '=', 'r.item_id')
            ->where('i.status', '<>', 'descartado')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('r.year', $y)->where('r.period', $p))->orWhere(fn ($w) => $w->where('r.year', $py)->where('r.period', $pp)))
            ->where(fn ($q) => $q->where('r.class', 'funcion')->orWhereIn('r.type', \App\Services\Indicators\Facts\RequirementFacts::TECH_TYPES))
            ->where('r.n_base', '>=', \App\Services\Indicators\Facts\RequirementFacts::MIN_SAMPLE)
            ->whereRaw('r.n_required + r.n_desirable >= 3 AND 100 * (r.n_required + r.n_desirable) >= ? * r.n_base', [self::DEMAND])
            ->when(! $all, fn ($q) => $q->whereNotExists(fn ($e) => $e->from(self::TABLE . ' as c')->whereColumn('c.item_id', 'i.id')))
            ->groupBy('i.id', 'i.name')->orderByRaw('MAX(r.n_required + r.n_desirable) DESC')->orderBy('i.id')->get(['i.id', 'i.name'])
            ->reject(fn ($i) => isset($languages[RequirementCatalog::key($i->name)]))->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Idiomas que el catálogo tiene como tecnología o conocimiento ("Deutsch"): no son un requisito técnico. @return array<string, int> */
    public static function languageKeys(): array
    {
        return array_flip(array_unique(array_map([RequirementCatalog::class, 'key'], array_merge(['Deutsch', 'Englisch', 'English', 'Español', 'Französisch'],
            DB::table(RequirementCatalog::ITEMS)->where('type', 'idioma')->pluck('name')->all()))));
    }

    /** Costo estimado (medido en la evaluación completa, con reintentos). */
    public static function estimate(int $items): float
    {
        return round($items * 0.0006, 3);
    }

    /* ---------------- evaluación ---------------- */

    /**
     * Evalúa los elementos y guarda el resultado. Los que fallan quedan pendientes para la siguiente corrida.
     *
     * @param  list<int>  $ids
     * @return array{evaluados:int, errores:list<string>, usd:float, estados:array<string,int>}
     */
    public function evaluate(array $ids): array
    {
        $items = $this->items($ids);
        $before = $this->usd + $this->passages->usd;
        $errors = [];
        $vectors = $this->passages->embed(array_map(fn ($i) => $i->name . '. ' . implode('. ', array_slice($i->names, 1, 4)), $items));
        foreach ($items as $k => $i) {
            $i->terms = SyllabusPassages::terms($i->names);
            $i->vector = $vectors[$k];
            $i->shown = $this->passages->search($i->terms, $i->vector);
        }

        $first = $this->ask($items, $errors);
        // "No cubierto": otra búsqueda con los sinónimos que propuso la IA, solo si aparecen en fragmentos que no vio
        $again = [];
        foreach ($items as $i) {
            $r = $first[$i->id] ?? null;
            if (! $r || $r['status'] !== 'no_cubierto') {
                continue;
            }
            $i->synonyms = $r['synonyms'];
            $terms = SyllabusPassages::terms(array_merge($i->names, $r['synonyms']));
            $new = $this->passages->search($terms, null, 5, array_flip($i->shown));
            if ($new) {
                $copy = clone $i;
                // $copy->terms no cambia: los sinónimos de la IA sirven para buscar, no prueban que el sílabo nombre el tema
                $copy->shown = $new;
                $again[] = $copy;
            }
        }
        foreach ($this->ask($again, $errors) as $id => $r) {
            if ($r['status'] !== 'no_cubierto') {
                $first[$id] = $r;
            }
        }
        $final = $this->review($items, $first, $errors);
        foreach ($items as $i) {
            if (isset($final[$i->id])) {
                $final[$i->id] = $this->anchor($i, $final[$i->id]);
            }
        }

        $spent = $this->usd + $this->passages->usd - $before;
        $counts = array_fill_keys(self::STATUSES, 0);
        $previous = DB::table(self::TABLE)->whereIn('item_id', $ids)->pluck('cost_usd', 'item_id');
        foreach ($items as $i) {
            if (! $r = $final[$i->id] ?? null) {
                continue;
            }
            $counts[$r['status']]++;
            $competency = $r['status'] === 'no_cubierto' ? null : $this->competency($r['course'], $i->vector);
            DB::table(self::TABLE)->updateOrInsert(['item_id' => $i->id], [
                'status' => $r['status'], 'course_id' => $r['course'], 'competency_id' => $competency,
                'evidence' => $r['evidence'], 'evidence_zone' => $r['zone'], 'reason' => mb_substr($r['reason'], 0, 300),
                'synonyms' => ($i->synonyms ?? []) ? json_encode($i->synonyms, JSON_UNESCAPED_UNICODE) : null,
                'model' => self::MODEL, 'prompt_version' => self::VERSION,
                'cost_usd' => ($previous[$i->id] ?? 0) + $spent / max(1, count($final)), 'evaluated_at' => CurrentSemester::now()->toDateTimeString(),
            ]);
            self::linkCompetency($i->id, $competency);
        }

        return ['evaluados' => array_sum($counts), 'errores' => $errors, 'usd' => $spent, 'estados' => $counts];
    }

    /** @return list<object> elementos con nombre, variantes más usadas y tipo */
    private function items(array $ids): array
    {
        $aliases = [];
        foreach (DB::table(RequirementCatalog::ALIASES)->whereIn('item_id', $ids)->orderByDesc('offers')->get(['item_id', 'alias', 'offers']) as $a) {
            if (count($aliases[$a->item_id] ?? []) < 8) {
                $aliases[$a->item_id][] = $a->alias;
            }
        }

        return DB::table(RequirementCatalog::ITEMS)->whereIn('id', $ids)->get(['id', 'name', 'class', 'type', 'family'])->map(function ($i) use ($aliases) {
            $i->id = (int) $i->id;
            // Las frases de una función son muchas y distintas: para buscar por palabra solo sirve su nombre
            $i->names = array_values(array_unique(array_merge([$i->name], $aliases[$i->id] ?? [])));

            return $i;
        })->all();
    }

    /** @return array<int, array> item_id => resultado ya comprobado por guard() */
    private function ask(array $items, array &$errors): array
    {
        $out = [];
        $all = $this->passages->all();
        $courses = IsilCourses::all();
        for ($try = 1; $items && $try <= 2; $try++) {
            // El reintento va en grupos menores: con la misma petición la IA repite la misma respuesta mal formada
            $groups = array_chunk($items, $try === 1 ? self::PER_REQUEST : 2);
            $messages = array_map(function (array $group) use ($all, $courses) {
                $lines = [];
                foreach ($group as $n => $i) {
                    $kind = $i->class === 'funcion' ? 'función' : ($i->type === 'certificacion' ? 'certificación' : 'requisito');
                    $lines[] = "\n### Elemento " . ($n + 1) . " ({$kind}): {$i->name}";
                    foreach ($i->shown as $k => $p) {
                        $lines[] = ($k + 1) . '. ' . $courses[$all[$p]['course']]['name'] . ' [' . ($all[$p]['zone'] === 'proposito' ? 'propósito' : 'temario') . ']: ' . mb_substr($all[$p]['text'], 0, 430);
                    }
                }

                return trim(implode("\n", $lines));
            }, $groups);
            $retry = [];
            foreach ($this->ai->chatMany(self::MODEL, self::prompt(self::PROMPT), $messages) as $g => $resp) {
                if ($resp instanceof Throwable) {
                    $try === 2 && $errors[] = $resp->getMessage();
                    array_push($retry, ...$groups[$g]);

                    continue;
                }
                $this->usd += Cost::usd(self::MODEL, $resp['in'], $resp['cached'], $resp['out']);
                $rows = collect($resp['rows'])->keyBy(fn ($r) => (int) ($r['i'] ?? 0));
                foreach ($groups[$g] as $n => $i) {
                    try {
                        $out[$i->id] = $this->guard($i, (array) ($rows[$n + 1] ?? []));
                    } catch (RuntimeException $e) {
                        $try === 2 && $errors[] = "{$i->name}: " . $e->getMessage();
                        $retry[] = $i;
                    }
                }
            }
            $items = $retry;
        }

        return $out;
    }

    /**
     * Comprueba la respuesta contra los fragmentos enviados y aplica las reglas. Lanza RuntimeException si no sirve.
     *
     * @return array{status:string, course:?int, evidence:?string, zone:?string, reason:string, synonyms:list<string>, central:bool}
     */
    public function guard(object $item, array $r): array
    {
        $status = ['C' => 'cubierto', 'P' => 'parcial', 'N' => 'no_cubierto'][$r['c'] ?? ''] ?? throw new RuntimeException('respuesta sin estado');
        $index = $item->shown[(int) ($r['p'] ?? 0) - 1] ?? null;
        $passage = $index === null ? null : $this->passages->all()[$index];
        $out = ['status' => $status, 'course' => $passage['course'] ?? null, 'evidence' => null, 'zone' => null, 'reason' => trim((string) ($r['m'] ?? '')),
            'synonyms' => array_slice(array_values(array_filter(array_map(fn ($s) => trim((string) $s), (array) ($r['s'] ?? [])))), 0, 6), 'central' => false];
        if ($status === 'no_cubierto') {
            $out['course'] ??= isset($item->shown[0]) ? $this->passages->all()[$item->shown[0]]['course'] : null;

            return $out;
        }
        $quote = trim((string) ($r['q'] ?? ''), " \t\n\"'«».…");
        $norm = SyllabusPassages::norm($quote);
        if (! $passage || count(explode(' ', $norm)) < 2) {
            throw new RuntimeException('falta la cita del sílabo');
        }
        if (! str_contains($passage['norm'], $norm)) {
            // La cita puede ser de otro de los fragmentos enviados (número equivocado)
            $index = collect($item->shown)->first(fn ($p) => str_contains($this->passages->all()[$p]['norm'], $norm));
            if ($index === null) {
                throw new RuntimeException('la cita no es literal');
            }
            $passage = $this->passages->all()[$index];
        }
        $out['course'] = $passage['course'];
        $out['evidence'] = mb_substr($quote, 0, 500);
        $out['zone'] = $passage['zone'];

        // Central: la cita es del propósito del curso, o el tema se repite en su temario. Un punto suelto es parcial.
        $count = $this->passages->counts($item->terms)[$passage['course']] ?? ['proposito' => 0, 'temario' => 0];
        $mentions = array_sum($count);
        $central = $passage['zone'] === 'proposito' || $mentions >= self::CENTRAL_MENTIONS;
        if ($item->type === 'tecnologia' && $mentions === 0) {
            $central = false;   // un producto que el sílabo no nombra no puede estar cubierto
        }
        if ($item->type === 'certificacion') {
            $central = SyllabusPassages::mentions($passage['norm'], $item->terms) && preg_match('/certificaci|examen|prepara/', $passage['norm']) === 1;
        }
        if ($out['status'] === 'cubierto' && ! $central) {
            $out['status'] = 'parcial';
            $out['reason'] = $item->type === 'certificacion' ? 'El curso enseña temas de la certificación, pero no prepara para obtenerla.'
                : ($mentions === 0 && $item->type === 'tecnologia' ? 'El curso enseña el tema, pero no nombra esta herramienta.'
                    : 'Aparece en el temario, pero no es contenido central del curso.');
        }
        $out['named'] = SyllabusPassages::mentions($norm, $item->terms) || ($item->class === 'requisito' && $out['status'] === 'cubierto' && $mentions > 0);
        $out['unnamed_product'] = $item->type === 'tecnologia' && $mentions === 0;

        return $out;
    }

    /**
     * Última comprobación por código de los requisitos que algún sílabo nombra: la IA solo ve 5 fragmentos y a veces elige
     * otro. Central = el curso lo nombra dos o más veces en su propósito y cinco en total. Si la IA dijo "no cubierto" y hay
     * una mención, es un punto suelto: parcial. La cita debe nombrar el tema si el curso lo nombra.
     */
    public function anchor(object $item, array $r): array
    {
        // Las variantes cortas ("nest", "flow") coinciden con otras cosas: solo valen el nombre y los términos largos
        $name = SyllabusPassages::norm($item->name);
        $terms = array_values(array_filter($item->terms, fn ($t) => $t === $name || mb_strlen($t) >= 5 || in_array($name, $item->terms, true) && preg_match('/^[a-z]{3,4}$/', $t) && $t !== explode('.', $name)[0]));
        $counts = $item->class === 'requisito' ? $this->passages->counts($terms) : [];
        if (! $counts) {
            return $r;
        }
        $isCentral = fn (array $c) => $c['proposito'] >= 2 && array_sum($c) >= 5;
        uasort($counts, fn ($a, $b) => [$isCentral($b), array_sum($b)] <=> [$isCentral($a), array_sum($a)]);
        $best = array_key_first($counts);
        $central = $item->type !== 'certificacion' && $isCentral($counts[$best]);
        if ($r['status'] !== 'cubierto' && $central) {
            $r = ['status' => 'cubierto', 'course' => $best, 'evidence' => null, 'reason' => 'Es contenido central: está en el propósito del curso y se repite en su temario.'] + $r;
        } elseif ($r['status'] === 'no_cubierto') {
            $r = ['status' => 'parcial', 'course' => $best, 'evidence' => null, 'reason' => $item->type === 'certificacion'
                ? 'Un curso la menciona, pero no prepara para obtenerla.' : 'Aparece en el temario, pero no es contenido central del curso.'] + $r;
        }
        if (isset($counts[$r['course']]) && ! SyllabusPassages::mentions(SyllabusPassages::norm((string) $r['evidence']), $terms)) {
            [$r['evidence'], $r['zone']] = $this->passages->quote($r['course'], $terms) ?? [$r['evidence'], $r['zone']];
        }

        return $r;
    }

    /** Vuelve a pasar anchor() por lo ya evaluado (sin IA), por ejemplo tras cambiar los sinónimos. @return list<string> cambios */
    public function anchorStored(): array
    {
        $rows = DB::table(self::TABLE)->get()->keyBy('item_id');
        $changes = [];
        foreach ($rows->isEmpty() ? [] : $this->items($rows->keys()->all()) as $i) {
            $i->terms = SyllabusPassages::terms($i->names);
            $v = $rows[$i->id];
            $old = ['status' => $v->status, 'course' => $v->course_id === null ? null : (int) $v->course_id, 'evidence' => $v->evidence, 'zone' => $v->evidence_zone, 'reason' => $v->reason];
            $new = $this->anchor($i, $old);
            if ($new == $old) {
                continue;
            }
            $competency = $new['course'] === $old['course'] && $v->status === $new['status'] ? $v->competency_id : null;
            if ($competency === null && $new['status'] !== 'no_cubierto') {
                $competency = $this->competency($new['course'], $this->passages->embed([$i->name])[0]);
            }
            DB::table(self::TABLE)->where('item_id', $i->id)->update(['status' => $new['status'], 'course_id' => $new['course'], 'competency_id' => $competency,
                'evidence' => $new['evidence'], 'evidence_zone' => $new['zone'], 'reason' => $new['reason'], 'evaluated_at' => CurrentSemester::now()->toDateTimeString()]);
            self::linkCompetency($i->id, $competency);
            $changes[] = "{$i->name}: {$old['status']} → {$new['status']} · " . IsilCourses::all()[$new['course']]['name'] . " · «{$new['evidence']}»";
        }

        return $changes;
    }

    /** Segunda revisión: ¿la cita trata el mismo tema y enseña el elemento completo? */
    private function review(array $items, array $results, array &$errors): array
    {
        // Si la cita nombra el requisito ("Python"), el tema es el mismo: solo se revisa lo demás
        $check = array_values(array_filter($items, fn ($i) => isset($results[$i->id]) && $results[$i->id]['status'] !== 'no_cubierto'
            && ($i->class === 'funcion' || ! $results[$i->id]['named'])));
        foreach ([self::MODEL, self::STRICT_MODEL] as $model) {
            $some = array_values(array_filter($check, fn ($i) => ($i->class === 'funcion' || $results[$i->id]['unnamed_product']) === ($model === self::STRICT_MODEL)));
            $results = $this->reviewWith($model, $some, $results, $errors);
        }

        return $results;
    }

    private function reviewWith(string $model, array $check, array $results, array &$errors): array
    {
        $courses = IsilCourses::all();
        $groups = array_chunk($check, self::PER_REVIEW);
        $messages = array_map(fn ($g) => implode("\n", array_map(fn ($n, $i) => ($n + 1) . " | {$i->name} | {$courses[$results[$i->id]['course']]['name']} | {$results[$i->id]['evidence']}",
            array_keys($g), $g)), $groups);
        foreach ($messages ? $this->ai->chatMany($model, self::prompt(self::REVIEW_PROMPT), $messages) : [] as $g => $resp) {
            if ($resp instanceof Throwable) {   // sin revisión no se guarda: queda pendiente
                $errors[] = $resp->getMessage();
                foreach ($groups[$g] as $i) {
                    unset($results[$i->id]);
                }

                continue;
            }
            $this->usd += Cost::usd($model, $resp['in'], $resp['cached'], $resp['out']);
            $rows = collect($resp['rows'])->keyBy(fn ($r) => (int) ($r['i'] ?? 0));
            foreach ($groups[$g] as $n => $i) {
                $v = $rows[$n + 1]['v'] ?? null;
                if (! is_numeric($v)) {
                    $errors[] = "{$i->name}: sin revisión";
                    unset($results[$i->id]);
                } elseif ((int) $v === 0) {
                    $results[$i->id] = ['status' => 'no_cubierto', 'evidence' => null, 'zone' => null,
                        'reason' => 'El contenido más cercano trata otro tema.'] + $results[$i->id];
                } elseif ((int) $v === 1 && $results[$i->id]['status'] === 'cubierto') {
                    $results[$i->id]['status'] = 'parcial';
                    $results[$i->id]['reason'] = 'El curso enseña solo una parte de lo que piden las ofertas.';
                }
            }
        }

        return $results;
    }

    /* ---------------- competencias ---------------- */

    /** @var array<int, list<float>>|null */
    private ?array $competencyVectors = null;

    /** Competencia de ISIL más cercana al elemento entre las que desarrolla el curso, o null si el curso no tiene. */
    private function competency(?int $course, array $vector): ?int
    {
        if ($this->competencyVectors === null) {
            $names = DB::table('competencies as c')->join('careers as k', 'k.id', '=', 'c.career_id')->where('k.active', 1)->orderBy('c.id')->pluck('c.name', 'c.id')->all();
            $this->competencyVectors = $names ? array_combine(array_keys($names), $this->passages->embed(array_values($names))) : [];
        }
        $best = null;
        $max = 0.0;
        foreach (DB::table('competency_course')->where('course_id', $course)->orderBy('competency_id')->pluck('competency_id') as $id) {
            $s = isset($this->competencyVectors[$id]) ? SyllabusPassages::dot($vector, $this->competencyVectors[$id]) : 0.0;
            if ($s > $max) {
                [$best, $max] = [(int) $id, $s];
            }
        }

        return $best;
    }

    /** Vínculo elemento ↔ competencia (requirement_item_competency); lo manual no se toca. */
    private static function linkCompetency(int $item, ?int $competency): void
    {
        DB::table('requirement_item_competency')->where('item_id', $item)->where('origin', '<>', 'manual')->delete();
        if ($competency) {
            DB::table('requirement_item_competency')->insertOrIgnore(['item_id' => $item, 'competency_id' => $competency, 'origin' => 'ia',
                'reviewed' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /* ---------------- lectura ---------------- */

    /**
     * Cobertura para la página, el panel y el Excel.
     *
     * @param  list<int>  $ids
     * @return array<int, array{status:string, course:?string, careers:list<array{id:int,name:string}>, competency:?string, evidence:?string, zone:?string, reason:?string}>
     */
    public static function of(array $ids): array
    {
        if (! $ids || ! self::available()) {
            return [];
        }
        $rows = DB::table(self::TABLE . ' as v')->leftJoin('courses as c', 'c.id', '=', 'v.course_id')->leftJoin('competencies as k', 'k.id', '=', 'v.competency_id')
            ->whereIn('v.item_id', $ids)->get(['v.*', 'c.name as course', 'k.name as competency']);
        $careers = DB::table('career_course as cc')->join('careers as a', 'a.id', '=', 'cc.career_id')->where('a.active', 1)
            ->whereIn('cc.course_id', $rows->pluck('course_id')->filter()->unique())->orderBy('a.name')->distinct()->get(['cc.course_id', 'a.id', 'a.name'])->groupBy('course_id');

        return $rows->mapWithKeys(fn ($r) => [(int) $r->item_id => [
            'status' => $r->status, 'course' => $r->course ? IsilCourses::displayName($r->course) : null,
            'careers' => ($careers[$r->course_id] ?? collect())->map(fn ($a) => ['id' => (int) $a->id, 'name' => $a->name])->values()->all(),
            'competency' => $r->competency, 'evidence' => $r->evidence, 'zone' => $r->evidence_zone, 'reason' => $r->reason,
        ]])->all();
    }

    /** Gasto acumulado de todas las evaluaciones guardadas aquí. */
    public static function spent(): float
    {
        return (float) DB::table(self::TABLE)->sum('cost_usd');
    }

    /* ---------------- entre entornos ---------------- */

    /** Exporta la cobertura a un .jsonl.gz con nombres, no ids: los ids cambian entre entornos. */
    public static function dump(?string $path = null): array
    {
        $path ??= storage_path('app/requirements/cobertura_isil_' . now()->format('Ymd_His') . '.jsonl.gz');
        @mkdir(dirname($path), 0775, true);
        $gz = gzopen($path, 'wb6');
        $n = 0;
        foreach (DB::table(self::TABLE . ' as v')->join(RequirementCatalog::ITEMS . ' as i', 'i.id', '=', 'v.item_id')->leftJoin('courses as c', 'c.id', '=', 'v.course_id')
            ->leftJoin('competencies as k', 'k.id', '=', 'v.competency_id')->leftJoin('careers as a', 'a.id', '=', 'k.career_id')->orderBy('v.id')
            ->get(['v.*', 'i.slug', 'i.name', 'i.class', 'i.type', 'i.family', 'c.name as course', 'k.name as competency', 'a.slug as career']) as $r) {
            gzwrite($gz, json_encode(['slug' => $r->slug, 'name' => $r->name, 'class' => $r->class, 'type' => $r->type, 'family' => $r->family,
                'status' => $r->status, 'course' => $r->course, 'competency' => $r->competency, 'career' => $r->career, 'evidence' => $r->evidence,
                'zone' => $r->evidence_zone, 'reason' => $r->reason, 'synonyms' => json_decode((string) $r->synonyms), 'model' => $r->model,
                'version' => $r->prompt_version, 'usd' => (float) $r->cost_usd, 'at' => $r->evaluated_at], JSON_UNESCAPED_UNICODE) . "\n");
            $n++;
        }
        gzclose($gz);

        return ['archivo' => $path, 'elementos' => $n];
    }

    /**
     * Carga una cobertura exportada. Cruza el elemento por slug y, si no, por nombre en su tipo o familia; el curso, por
     * nombre. Omite los cubiertos o parciales cuyo curso no existe aquí (no habría evidencia) y no pisa una evaluación más nueva.
     *
     * @return array{cargados:int, sin_elemento:int, sin_curso:int, mas_nuevos_aqui:int}
     */
    public static function load(string $path, bool $dryRun = true): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("No existe el archivo {$path}");
        }
        $s = ['cargados' => 0, 'sin_elemento' => 0, 'sin_curso' => 0, 'mas_nuevos_aqui' => 0];
        $scope = fn ($class, $type, $family, $name) => implode('|', [$class, $class === 'funcion' ? $family : $type, RequirementCatalog::key((string) $name)]);
        $bySlug = $byName = [];
        foreach (DB::table(RequirementCatalog::ITEMS)->orderByDesc('id')->get(['id', 'slug', 'class', 'type', 'family', 'name']) as $i) {
            $bySlug[$i->slug] = $byName[$scope($i->class, $i->type, $i->family, $i->name)] = (int) $i->id;
        }
        $courses = [];
        foreach (DB::table('courses')->orderByDesc('id')->get(['id', 'name']) as $c) {
            $courses[SyllabusPassages::norm($c->name)] = (int) $c->id;
        }
        $competencies = [];
        foreach (DB::table('competencies as k')->join('careers as a', 'a.id', '=', 'k.career_id')->get(['k.id', 'k.name', 'a.slug']) as $k) {
            $competencies[$k->slug . '|' . $k->name] = (int) $k->id;
        }
        $here = DB::table(self::TABLE)->pluck('evaluated_at', 'item_id');
        $rows = [];
        $gz = gzopen($path, 'rb');
        while (($line = gzgets($gz)) !== false) {
            $r = json_decode($line, true);
            if (! in_array($r['status'] ?? null, self::STATUSES, true)) {
                continue;
            }
            $item = $bySlug[$r['slug']] ?? $byName[$scope($r['class'], $r['type'], $r['family'], $r['name'])] ?? null;
            $course = $courses[SyllabusPassages::norm((string) $r['course'])] ?? null;
            if (! $item) {
                $s['sin_elemento']++;
            } elseif (! $course && $r['status'] !== 'no_cubierto') {
                $s['sin_curso']++;
            } elseif (isset($here[$item]) && $here[$item] > $r['at']) {
                $s['mas_nuevos_aqui']++;
            } else {
                $rows[$item] = ['item_id' => $item, 'status' => $r['status'], 'course_id' => $course,
                    'competency_id' => $competencies[$r['career'] . '|' . $r['competency']] ?? null, 'evidence' => $r['evidence'], 'evidence_zone' => $r['zone'],
                    'reason' => $r['reason'], 'synonyms' => $r['synonyms'] ? json_encode($r['synonyms'], JSON_UNESCAPED_UNICODE) : null,
                    'model' => $r['model'], 'prompt_version' => $r['version'], 'cost_usd' => $r['usd'], 'evaluated_at' => $r['at']];
            }
        }
        gzclose($gz);
        $s['cargados'] = count($rows);
        if (! $dryRun) {
            DB::transaction(function () use ($rows) {
                foreach (array_chunk($rows, 500) as $chunk) {
                    DB::table(self::TABLE)->upsert($chunk, ['item_id']);
                }
                foreach ($rows as $item => $r) {
                    self::linkCompetency($item, $r['competency_id']);
                }
            });
        }

        return $s;
    }

    private static function prompt(string $file): string
    {
        return trim((string) file_get_contents(base_path($file)));
    }
}
