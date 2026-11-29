<?php

namespace App\Services\AiClassification;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pestaña "Resultados en staging" del módulo (solo lectura): totales, ejemplos al azar, listados y el efecto estimado
 * de aplicar (lo calcula la consola: ai:classify-history --staging --collect o ai:apply-staging --dry-run, porque
 * recorre todas las ofertas pendientes y no cabe en una petición web).
 */
class StagingReport
{
    public const KINDS = ['titles', 'offers', 'trends'];

    public static function available(): bool
    {
        return Schema::hasTable(StagingStore::TITLES);
    }

    public function overview(): array
    {
        if (! self::available()) {
            return ['available' => false];
        }
        $group = fn (string $table, string $by) => DB::table($table)->groupBy($by)->pluck(DB::raw('COUNT(*)'), $by)->map(fn ($n) => (int) $n)->all();
        $byStatusOrigin = fn (string $table) => DB::table($table)->groupBy('status', 'origin')->get(['status', 'origin', DB::raw('COUNT(*) n')])
            ->map(fn ($r) => ['s' => $r->status, 'o' => $r->origin, 'n' => (int) $r->n])->all();

        $runs = DB::table('ai_runs')->where('command', 'ai:classify-history')->where('dry_run', false)
            ->whereRaw("JSON_EXTRACT(options, '$.staging') = true");
        $last = (clone $runs)->orderByDesc('id')->first(['finished_at', 'status']);

        return [
            'available' => true,
            'titles' => $group(StagingStore::TITLES, 'status'),
            'titles_depend' => (int) DB::table(StagingStore::TITLES)->where('depends_on_description', true)->count(),
            'offers' => $byStatusOrigin(StagingStore::OFFERS),
            'offers_second_pass' => (int) DB::table(StagingStore::OFFERS)->where('pass', 2)->count(),
            'trends' => $byStatusOrigin(StagingStore::TRENDS),
            'examples' => $this->examples(),
            'impact' => Cache::get(StagingApplier::IMPACT_KEY),
            'prompts' => DB::table(StagingStore::PROMPTS)->orderBy('id')->get(['kind', 'version', 'model', 'was_active', 'copied_at']),
            'batches_in_flight' => BatchRunner::hasStagingColumn() ? DB::table('ai_batches')->where('staging', true)->where('status', 'enviado')->count() : 0,
            'batches_done' => BatchRunner::hasStagingColumn() ? DB::table('ai_batches')->where('staging', true)->where('status', 'aplicado')->count() : 0,
            'cost' => BatchRunner::hasStagingColumn() ? (float) DB::table('ai_batches')->where('staging', true)->sum('cost_usd') : 0.0,
            'submitted_at' => ModuleService::peru(AiSettings::stagingSubmittedAt()),
            'last_run_label' => ModuleService::peru($last->finished_at ?? null),
        ];
    }

    /** 5 ejemplos al azar de cada estado: títulos, ofertas clasificadas una por una y tendencias. */
    private function examples(): array
    {
        $out = [];
        foreach (['ti', 'no_ti', 'dudosa'] as $s) {
            $out['titles'][$s] = DB::table(StagingStore::TITLES)->where('status', $s)->inRandomOrder()->limit(5)
                ->get(['title', 'reason', 'confidence', 'depends_on_description as d']);
            $out['offers'][$s] = $this->offerQuery()->where('s.status', $s)->inRandomOrder()->limit(5)->get();
        }
        foreach (['relevante', 'ruido', 'dudosa'] as $s) {
            $out['trends'][$s] = $this->trendQuery()->where('s.status', $s)->inRandomOrder()->limit(5)->get();
        }

        return $out;
    }

    public function list(string $kind, ?string $status, ?string $search, int $page, int $per = 25): array
    {
        if (! self::available()) {
            return ['rows' => [], 'total' => 0, 'per' => $per];
        }
        $q = match ($kind) {
            'titles' => DB::table(StagingStore::TITLES . ' as s')
                ->select('s.title', 's.status', 's.reason', 's.confidence', 's.category', 's.depends_on_description as d')
                ->orderBy('s.confidence')->orderBy('s.title'),
            'offers' => $this->offerQuery()->orderBy('s.confidence')->orderBy('s.job_offer_id'),
            default => $this->trendQuery()->orderBy('s.confidence')->orderBy('s.entity_trend_id'),
        };
        if ($status) {
            $q->where('s.status', $status);
        }
        if ($search !== null && trim($search) !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], trim($search)) . '%';
            match ($kind) {
                'titles', 'offers' => $q->where('s.title', 'like', $like),
                default => $q->where(fn ($w) => $w->where('et.source_title', 'like', $like)->orWhere('me.name', 'like', $like)),
            };
        }
        $total = (clone $q)->reorder()->count();

        return ['rows' => $q->forPage($page, $per)->get(), 'total' => $total, 'per' => $per, 'page' => $page];
    }

    private function offerQuery()
    {
        return DB::table(StagingStore::OFFERS . ' as s')->leftJoin('job_offers as jo', 'jo.id', '=', 's.job_offer_id')
            ->select('s.job_offer_id as id', 's.title', 's.status', 's.origin', 's.pass', 's.reason', 's.confidence', 's.category',
                'jo.company', 'jo.source', 'jo.url');
    }

    private function trendQuery()
    {
        return DB::table(StagingStore::TRENDS . ' as s')->leftJoin('entity_trends as et', 'et.id', '=', 's.entity_trend_id')
            ->leftJoin('market_entities as me', 'me.id', '=', 's.market_entity_id')
            ->select('s.entity_trend_id as id', 's.status', 's.origin', 's.reason', 's.confidence', 's.category', 's.source_url',
                DB::raw('COALESCE(et.source_title, et.trend_name) as title'), 'me.name as entity', 'me.entity_type');
    }
}
