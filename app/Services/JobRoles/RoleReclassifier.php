<?php

namespace App\Services\JobRoles;

use App\Jobs\ReclassifyRolesJob;
use App\Services\AiClassification\AiSettings;
use App\Services\AiClassification\Cost;
use App\Services\AiClassification\OpenAiClient;
use App\Services\Indicators\IndicatorRefresher;
use App\Services\Indicators\IndicatorScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reclasifica con IA SOLO lo que afecta un cambio del catálogo de roles (roles:reclassify y al guardar el catálogo):
 *
 *  - Rol descartado o fusionado (inactivo): sus títulos se vuelven a clasificar con el catálogo vigente. La IA recibe el
 *    comentario de I+D ("se une con …").
 *  - Rol nuevo, reactivado o con otra definición (qué hace, ejemplos): se revisan los "sin rol" asignados ANTES del
 *    cambio, y solo pasan a uno de esos roles; si no encajan siguen sin rol.
 *  - Renombrar no mueve títulos: se guardan por id del rol. Con --role se fuerza a revisar los de un rol.
 *
 * Lo pendiente se deduce de los datos (rol inactivo, o assigned_at anterior al cambio), sin tabla de control: si algo falla
 * sigue pendiente, y repetirlo no vuelve a gastar en lo ya hecho.
 */
class RoleReclassifier
{
    /** Tramos, en orden: títulos y ofertas con título genérico (RoleOfferAssigner). */
    public const STAGES = ['titulos', 'ofertas'];

    public function __construct(private RoleHistoryAssigner $assigner, private RoleOfferAssigner $offers, private OpenAiClient $ai) {}

    /** Roles activos que pueden recibir títulos "sin rol": id => fecha del último cambio que lo justifica. */
    public static function changedRoles(): array
    {
        return DB::table('job_role_changes as c')->join('job_roles as r', 'r.id', '=', 'c.job_role_id')->where('r.active', true)
            ->where('c.source', '<>', 'semilla')
            ->where(fn ($q) => $q->whereIn('c.field', ['creado', 'description', 'examples'])
                ->orWhere(fn ($w) => $w->where('c.field', 'status')->where('c.old_value', 'rechazado')))
            ->groupBy('c.job_role_id')->selectRaw('c.job_role_id, MAX(c.created_at) AS at')->pluck('at', 'job_role_id')->all();
    }

    /** Lo pendiente de un tramo. @param list<int> $force roles cuyos títulos se revisan aunque sigan activos */
    private static function query(string $stage, array $force = []): Builder
    {
        $table = $stage === 'titulos' ? RoleAssignments::TABLE : RoleOfferAssigner::TABLE;
        $changed = self::changedRoles();

        return DB::table("{$table} as a")->leftJoin('job_roles as r', 'r.id', '=', 'a.job_role_id')
            ->where(function ($q) use ($stage, $force, $changed) {
                $q->where('r.active', false);
                if ($force) {
                    $q->orWhereIn('a.job_role_id', $force);
                }
                if ($changed) {
                    $q->orWhere(fn ($w) => $w->whereNull('a.job_role_id')
                        ->when($stage === 'titulos', fn ($x) => $x->where('a.source', 'ia'))
                        ->where(fn ($x) => $x->whereNull('a.assigned_at')->orWhere('a.assigned_at', '<', max($changed))));
                }
            })
            // Una oferta borrada no puede volver a leerse
            ->when($stage === 'ofertas', fn ($q) => $q->whereExists(fn ($e) => $e->from('job_offers as jo')->whereColumn('jo.id', 'a.job_offer_id')));
    }

    private static function stages(): array
    {
        return RoleOfferAssigner::available() ? self::STAGES : ['titulos'];
    }

    private static function key(string $stage): string
    {
        return $stage === 'titulos' ? 'title_key' : 'job_offer_id';
    }

    /** ¿Hay asignación con IA que mantener? Con solo la muestra de validación no se hace nada. */
    public static function ready(): bool
    {
        return RoleAssignments::available() && Schema::hasTable('job_role_changes') && RoleAssignments::scope() === 'todo';
    }

    /** Qué hay pendiente y cuánto costaría (sin llamar a la IA). */
    public static function plan(array $force = []): array
    {
        $byRole = [];
        $null = 0;
        $counts = ['titulos' => 0, 'ofertas' => 0];
        $offerIds = [];
        foreach (self::stages() as $stage) {
            foreach (self::query($stage, $force)->groupBy('a.job_role_id', 'r.name')->selectRaw('a.job_role_id AS id, r.name, COUNT(*) AS n')->get() as $r) {
                $counts[$stage] += (int) $r->n;
                if ($r->id === null) {
                    $null += (int) $r->n;
                } else {
                    $byRole[$r->name] = ($byRole[$r->name] ?? 0) + (int) $r->n;
                }
            }
            if ($stage === 'ofertas' && $counts['ofertas'] > 0) {
                $offerIds = self::query($stage, $force)->pluck('a.job_offer_id')->map(fn ($id) => (int) $id)->all();
            }
        }
        arsort($byRole);

        return ['titulos' => $counts['titulos'], 'ofertas' => $counts['ofertas'], 'por_rol' => $byRole, 'sin_rol' => $null,
            'usd' => self::usd($counts['titulos'], $offerIds)];
    }

    /** Lo mismo para un diff del catálogo que todavía no se aplicó (vista previa del Excel). */
    public static function planFor(array $diff): array
    {
        $out = ['titulos' => 0, 'ofertas' => 0, 'usd' => 0.0];
        if (! self::ready()) {
            return $out;
        }
        $rejected = [];
        $nulls = collect($diff['nuevos'])->contains(fn ($n) => ($n['status'] ?? 'propuesto') !== 'rechazado');
        foreach ($diff['cambios'] as $c) {
            $status = $c['changes']['status'] ?? null;
            if (($status['new'] ?? null) === 'rechazado') {
                $rejected[] = $c['id'];
            } elseif (($status['old'] ?? null) === 'rechazado'
                || (array_intersect(['description', 'examples'], array_keys($c['changes']))
                    && DB::table('job_roles')->where('id', $c['id'])->where('active', true)->exists())) {
                $nulls = true;
            }
        }
        $ids = [];
        foreach (self::stages() as $stage) {
            $q = DB::table($stage === 'titulos' ? RoleAssignments::TABLE : RoleOfferAssigner::TABLE)
                ->where(function ($q) use ($rejected, $nulls, $stage) {
                    $q->whereIn('job_role_id', $rejected);
                    if ($nulls) {
                        $q->orWhere(fn ($w) => $w->whereNull('job_role_id')->when($stage === 'titulos', fn ($x) => $x->where('source', 'ia')));
                    }
                });
            if ($stage === 'ofertas') {
                $ids = $q->pluck('job_offer_id')->map(fn ($id) => (int) $id)->all();
                $out['ofertas'] = count($ids);
            } else {
                $out['titulos'] = $q->count();
            }
        }
        $out['usd'] = self::usd($out['titulos'], $ids);

        return $out;
    }

    private static function usd(int $titles, array $offerIds): float
    {
        return round(($titles ? app(RoleHistoryAssigner::class)->estimateSync($titles)['usd'] : 0)
            + ($offerIds ? RoleOfferAssigner::estimate($offerIds)['usd'] : 0), 3);
    }

    /** Encola la reclasificación en la cola default si hay algo pendiente. Devuelve el plan y si se encoló. */
    public static function dispatch(array $force = []): array
    {
        if (! self::ready()) {
            return ['titulos' => 0, 'ofertas' => 0, 'por_rol' => [], 'sin_rol' => 0, 'usd' => 0.0, 'encolado' => false, 'motivo' => 'sin asignación con IA'];
        }
        $plan = self::plan($force);
        $any = $plan['titulos'] + $plan['ofertas'] > 0;
        $enabled = AiSettings::enabled();
        if ($any && $enabled) {
            ReclassifyRolesJob::dispatch(self::STAGES[0], '', $force);
        }

        return $plan + ['encolado' => $any && $enabled, 'motivo' => $any && ! $enabled ? 'la IA está apagada' : null];
    }

    /**
     * Procesa UNA petición a la IA desde $after. Avanza por clave aunque la petición falle: lo fallido queda pendiente para
     * la próxima corrida y la cadena siempre termina.
     *
     * @return array{stage: string, after: string, hechos: int, cambiados: int, error: ?string, usd: float}|null null = terminó
     */
    public function step(string $stage, string $after, array $force = []): ?array
    {
        $key = self::key($stage);
        $rows = in_array($stage, self::stages(), true) ? self::query($stage, $force)
            ->when($after !== '', fn ($q) => $q->where("a.{$key}", '>', $stage === 'ofertas' ? (int) $after : $after))
            ->orderBy("a.{$key}")->limit($stage === 'titulos' ? RoleHistoryAssigner::TITLES_PER_REQUEST : RoleOfferAssigner::perRequest())
            ->get(["a.{$key} as id", 'a.title', 'a.job_role_id', 'a.level', 'a.other_role', 'a.assigned_at', 'r.name as role', 'r.active', 'r.review_note'])->keyBy('id') : collect();
        if ($rows->isEmpty()) {
            $next = self::STAGES[array_search($stage, self::STAGES, true) + 1] ?? null;

            return $next === null ? null : $this->step($next, '', $force);
        }
        $out = ['stage' => $stage, 'after' => (string) $rows->last()->id, 'hechos' => 0, 'cambiados' => 0, 'error' => null, 'usd' => 0.0];
        $changed = self::changedRoles();   // antes de preguntar: un rol creado mientras responde la IA queda para la próxima corrida
        $asked = now()->toDateTimeString();
        try {
            $res = $stage === 'titulos' ? $this->askTitles($rows->all(), self::notes($rows)) : $this->offers->ask($rows->keys()->all(), self::notes($rows, 1));
        } catch (\Throwable $e) {
            report($e);

            return ['error' => $e->getMessage()] + $out;
        }
        $save = [];
        foreach ($res['rows'] as $r) {
            $old = $rows[$r[$key]];
            if ($old->job_role_id === null) {
                $at = $changed[$r['job_role_id'] ?? 0] ?? null;
                if ($at === null || ($old->assigned_at !== null && $old->assigned_at >= $at)) {
                    // No encaja en lo nuevo: sigue sin rol
                    $r = ['job_role_id' => null, 'level' => $old->level, 'other_role' => $old->other_role] + $r;
                }
            }
            $out['cambiados'] += $r['job_role_id'] !== ($old->job_role_id === null ? null : (int) $old->job_role_id) ? 1 : 0;
            $save[] = ['title' => $old->title, 'assigned_at' => $asked] + $r;
        }
        $stage === 'titulos' ? RoleHistoryAssigner::upsert($save) : RoleOfferAssigner::save($save);
        $out['hechos'] = count($save);
        $out['usd'] = $res['usd'];

        return $out;
    }

    private function askTitles(array $rows, string $notes): array
    {
        $prompt = RolePrompt::build();
        $items = $lines = [];
        foreach ($rows as $r) {
            $lines[] = count($items) . '. ' . $r->title;
            $items[] = [$r->id, $r->title];
        }
        $res = $this->ai->chat(RoleHistoryAssigner::MODEL, $prompt['system'], $notes . implode("\n", $lines));

        return ['rows' => $this->assigner->rowsFor($res['rows'], $items, $prompt['numbers'], RoleHistoryAssigner::MODEL, null),
            'usd' => Cost::usd(RoleHistoryAssigner::MODEL, $res['in'], $res['cached'], $res['out'])];
    }

    /** Comentarios de I+D de los roles descartados que aparecen en la petición, con los elementos a los que se aplican. */
    private static function notes($rows, int $first = 0): string
    {
        $out = [];
        $i = $first;   // número de la primera línea (títulos: 0; ofertas: 1)
        $byNote = [];
        foreach ($rows as $r) {
            if ($r->job_role_id !== null && ! $r->active && trim((string) $r->review_note) !== '') {
                $byNote[$r->role . '" se descartó. Comentario de la revisión: "' . trim(preg_replace('/\s+/u', ' ', $r->review_note))][] = $i;
            }
            $i++;
        }
        foreach ($byNote as $text => $positions) {
            $out[] = '- El rol "' . $text . '". Aplica a: ' . implode(', ', $positions) . '.';
        }

        return $out ? "NOTAS DE LA REVISIÓN DEL CATÁLOGO (si dicen con qué rol se une, usa ese rol salvo que el título sea claramente de otro):\n"
            . implode("\n", $out) . "\n\nELEMENTOS:\n" : '';
    }

    /** Al terminar: recalcula lo que usa el rol. */
    public static function finish(): void
    {
        IndicatorScope::bumpCacheVersion();
        IndicatorRefresher::queue(['ofertas_validas', 'roles', 'requisitos', 'resumen']);
    }
}
