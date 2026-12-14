<?php

namespace App\Services\JobOffers;

use App\Models\JobOffer;
use App\Services\Indicators\IndicatorScope;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exclusión de ofertas por empresa (job_offer_company_exclusions): academias y reclutadores de formación que
 * publican cursos (de pago o financiados) como si fueran vacantes.
 *
 *   - apply(): marca no_ti (ti_origin = manual) las ofertas de las empresas activas y guarda el estado anterior en
 *     job_offer_company_exclusion_marks; las marcas de exclusiones desactivadas, borradas o que ya no coinciden se
 *     revierten (vuelve el estado anterior si nadie lo cambió después). Nunca borra ofertas.
 *   - JobOffer::creating / created: una oferta NUEVA de una empresa excluida se guarda ya no_ti, con su marca.
 *   - suspects(): ofertas con 3 o más señales de curso en la descripción, de empresas que no están en la lista, para
 *     revisión manual en administración (nada automático).
 *
 * ti_origin = manual: la exclusión por título (que reabre las "keyword") y la IA (que solo escribe pendiente sin
 * origen) no la pisan; el módulo de IA tampoco la cambia al reclasificar un título (ver ModuleService).
 */
final class CompanyExclusionService
{
    public const TABLE = 'job_offer_company_exclusions';
    public const MARKS = 'job_offer_company_exclusion_marks';
    private const CACHE = 'job_offers:company_exclusions:active:v1';
    private const SUSPECTS_CACHE = 'job_offers:company_exclusions:suspects:v1';
    private const CHUNK = 1000;
    public const MIN_SIGNALS = 3;

    /** Señales de "curso presentado como oferta" en la descripción (o el título), en minúsculas. */
    public const SIGNALS = [
        'fees' => "course fee|tuition fee|programme fee|program fee|cost of the course|course cost",
        'refund' => 'refund',
        'guarantee' => 'job guarantee|guaranteed job|guarantee you will secure|guaranteed interview|job placement guarantee|money.back',
        'programme' => 'training programme|training program|career development programme|career change programme|study programme|traineeship',
        'payment' => 'finance options|payment plan|pay monthly|interest.free|deposit|elcas|enhanced learning credits',
        'no_experience' => 'no (previous |prior )?(it |tech |industry )?experience (is )?(required|needed|necessary)',
    ];

    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable(self::TABLE) && Schema::hasTable(self::MARKS);
    }

    /** Lista activa (en caché; se limpia al editar la lista). */
    public static function active(): array
    {
        if (! self::ready()) {
            return [];
        }

        return Cache::rememberForever(self::CACHE, fn () => DB::table(self::TABLE)->where('is_active', true)->orderBy('id')
            ->get(['id', 'company', 'match_mode', 'source'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'company' => mb_strtolower(trim($r->company)), 'mode' => $r->match_mode,
                'source' => $r->source !== null && $r->source !== '' ? mb_strtolower($r->source) : null])
            ->all());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }

    /** id de la exclusión que corresponde a la empresa (y fuente), o null. */
    public static function match(?string $company, ?string $source = null): ?int
    {
        $c = mb_strtolower(trim((string) $company));
        if ($c === '') {
            return null;
        }
        $s = mb_strtolower((string) $source);
        foreach (self::active() as $e) {
            if ($e['source'] !== null && $e['source'] !== $s) {
                continue;
            }
            if ($e['mode'] === 'contains' ? str_contains($c, $e['company']) : $c === $e['company']) {
                return $e['id'];
            }
        }

        return null;
    }

    /** JobOffer::creating: si la empresa está excluida, la oferta nueva queda no_ti. Devuelve el id de la exclusión. */
    public static function excludeNew(JobOffer $offer): ?int
    {
        $id = self::match($offer->company, $offer->source);
        if ($id !== null) {
            $offer->ti_status = 'no_ti';
            $offer->ti_origin = 'manual';
            $offer->ti_result_id = null;
        }

        return $id;
    }

    /** JobOffer::created: guarda la marca de la oferta nueva excluida (estado anterior = pendiente). */
    public static function markNew(int $offerId, int $exclusionId): void
    {
        DB::table(self::MARKS)->upsert([[
            'job_offer_id' => $offerId, 'exclusion_id' => $exclusionId, 'prev_status' => 'pendiente', 'prev_origin' => null,
            'prev_result_id' => null, 'marked_at' => now(), 'reverted_at' => null,
        ]], ['job_offer_id'], ['exclusion_id', 'prev_status', 'prev_origin', 'prev_result_id', 'marked_at', 'reverted_at']);
    }

    /** Condición SQL (alias jo) de una exclusión. */
    private static function condition(object $e): array
    {
        $company = trim($e->company);
        [$sql, $b] = $e->match_mode === 'contains'
            ? ['jo.company LIKE ?', ['%' . addcslashes($company, '%_\\') . '%']]
            : ['jo.company = ?', [$company]];
        if ($e->source !== null && $e->source !== '') {
            $sql .= ' AND jo.source = ?';
            $b[] = $e->source;
        }

        return [$sql, $b];
    }

    /**
     * Aplica la lista: marca lo que falta y revierte lo que ya no corresponde.
     *
     * @return array{exclusions: array, marked: int, reverted: int, kept_changed: int}
     */
    public function apply(bool $dry = false): array
    {
        $out = ['exclusions' => [], 'marked' => 0, 'reverted' => 0, 'kept_changed' => 0];
        $all = DB::table(self::TABLE)->orderBy('id')->get();

        foreach ($all as $e) {
            [$cond, $b] = self::condition($e);
            $row = ['id' => (int) $e->id, 'company' => $e->company, 'mode' => $e->match_mode, 'source' => $e->source,
                'active' => (bool) $e->is_active, 'match' => 0, 'new' => 0, 'already' => 0, 'reverted' => 0, 'by_status' => []];

            if ($e->is_active) {
                $row['match'] = (int) DB::selectOne("SELECT COUNT(*) n FROM job_offers jo WHERE {$cond}", $b)->n;
                foreach (DB::select("SELECT jo.ti_status s, COUNT(*) n FROM job_offers jo
                        WHERE {$cond} AND NOT EXISTS (SELECT 1 FROM " . self::MARKS . " m WHERE m.job_offer_id = jo.id AND m.reverted_at IS NULL)
                        GROUP BY jo.ti_status", $b) as $s) {
                    $row['by_status'][$s->s] = (int) $s->n;
                    $row['new'] += (int) $s->n;
                }
                $row['already'] = $row['match'] - $row['new'];
                if (! $dry && $row['new'] > 0) {
                    $this->mark((int) $e->id, $cond, $b);
                }
                // Marcas de esta exclusión cuya oferta ya no coincide (se editó la empresa o la fuente)
                $stale = "m.exclusion_id = ? AND NOT ({$cond})";
                $row['reverted'] = $this->revert($stale, array_merge([(int) $e->id], $b), $dry, $out);
            } else {
                $row['reverted'] = $this->revert('m.exclusion_id = ?', [(int) $e->id], $dry, $out);
            }
            if (! $dry) {
                DB::table(self::TABLE)->where('id', $e->id)->update([
                    'matches_count' => $e->is_active ? $row['match'] : 0, 'counted_at' => now(),
                ]);
            }
            $out['marked'] += $row['new'];
            $out['exclusions'][] = $row;
        }

        // Marcas de exclusiones borradas
        $orphans = 'NOT EXISTS (SELECT 1 FROM ' . self::TABLE . ' e WHERE e.id = m.exclusion_id)';
        $this->revert($orphans, [], $dry, $out);

        if (! $dry && ($out['marked'] || $out['reverted'])) {
            IndicatorScope::bumpCacheVersion();
        }

        return $out;
    }

    /** Revierte todas las marcas vigentes (para quitar la funcionalidad o rehacer la lista). */
    public function revertAll(bool $dry = false): array
    {
        $out = ['exclusions' => [], 'marked' => 0, 'reverted' => 0, 'kept_changed' => 0];
        $this->revert('1 = 1', [], $dry, $out);
        if (! $dry && $out['reverted']) {
            IndicatorScope::bumpCacheVersion();
        }

        return $out;
    }

    private function mark(int $exclusionId, string $cond, array $b): void
    {
        $lastId = 0;
        while (true) {
            $ids = array_map(fn ($r) => (int) $r->id, DB::select("SELECT jo.id FROM job_offers jo
                WHERE jo.id > ? AND {$cond}
                  AND NOT EXISTS (SELECT 1 FROM " . self::MARKS . " m WHERE m.job_offer_id = jo.id AND m.reverted_at IS NULL)
                ORDER BY jo.id LIMIT " . self::CHUNK, array_merge([$lastId], $b)));
            if ($ids === []) {
                break;
            }
            $lastId = end($ids);
            $in = implode(',', $ids);
            DB::transaction(function () use ($in, $exclusionId) {
                DB::statement('INSERT INTO ' . self::MARKS . " (job_offer_id, exclusion_id, prev_status, prev_origin, prev_result_id, marked_at, reverted_at)
                    SELECT id, ?, ti_status, ti_origin, ti_result_id, NOW(), NULL FROM job_offers WHERE id IN ({$in})
                    ON DUPLICATE KEY UPDATE exclusion_id = VALUES(exclusion_id), prev_status = VALUES(prev_status),
                        prev_origin = VALUES(prev_origin), prev_result_id = VALUES(prev_result_id), marked_at = VALUES(marked_at), reverted_at = NULL",
                    [$exclusionId]);
                DB::update("UPDATE job_offers SET ti_status = 'no_ti', ti_origin = 'manual', ti_result_id = NULL, ti_batch_id = NULL WHERE id IN ({$in})");
            });
        }
    }

    /**
     * Revierte las marcas vigentes que cumplen $where (alias m; jo disponible): vuelve el estado anterior si la
     * oferta sigue no_ti/manual (si alguien la cambió después, solo se cierra la marca). Devuelve las revertidas.
     */
    private function revert(string $where, array $b, bool $dry, array &$out): int
    {
        $base = 'FROM ' . self::MARKS . " m JOIN job_offers jo ON jo.id = m.job_offer_id WHERE m.reverted_at IS NULL AND ({$where})";
        $n = (int) DB::selectOne("SELECT COUNT(*) n {$base}", $b)->n;
        if ($dry || $n === 0) {
            $out['reverted'] += $n;

            return $n;
        }
        DB::update('UPDATE ' . self::MARKS . " m JOIN job_offers jo ON jo.id = m.job_offer_id
            SET jo.ti_status = IF(m.prev_status = 'en_proceso', 'pendiente', m.prev_status),
                jo.ti_origin = IF(m.prev_status = 'en_proceso', NULL, m.prev_origin),
                jo.ti_result_id = m.prev_result_id, m.reverted_at = NOW()
            WHERE m.reverted_at IS NULL AND ({$where}) AND jo.ti_status = 'no_ti' AND jo.ti_origin = 'manual'", $b);
        // MySQL cuenta las filas cambiadas de las dos tablas: las marcas restantes solo se cierran
        $closed = DB::update('UPDATE ' . self::MARKS . " m JOIN job_offers jo ON jo.id = m.job_offer_id
            SET m.reverted_at = NOW() WHERE m.reverted_at IS NULL AND ({$where})", $b);
        $out['reverted'] += $n;
        $out['kept_changed'] += $closed;

        return $n;
    }

    /** Resumen para administración. */
    public static function summary(): array
    {
        if (! self::ready()) {
            return ['marked' => 0, 'last_applied' => null, 'pending_changes' => false];
        }
        $last = DB::table(self::TABLE)->max('counted_at');
        $changed = DB::table(self::TABLE)->where(fn ($q) => $q->whereNull('counted_at')->orWhereColumn('updated_at', '>', 'counted_at'))->exists();

        return [
            'marked' => DB::table(self::MARKS)->whereNull('reverted_at')->count(),
            'last_applied' => $last,
            'pending_changes' => $changed,
        ];
    }

    /** Ofertas de la empresa (para "ejemplos"). */
    public static function examples(object $e, int $limit = 15): array
    {
        [$cond, $b] = self::condition($e);

        return DB::select("SELECT jo.title, jo.source, COUNT(*) n, MAX(DATE(jo.published_at)) last
            FROM job_offers jo WHERE {$cond} GROUP BY jo.title, jo.source ORDER BY n DESC LIMIT " . (int) $limit, $b);
    }

    /* =================== sospechosas (revisión manual) =================== */

    /** Último cálculo de sospechosas (en caché); null si nunca se calculó. */
    public static function suspects(): ?array
    {
        return Cache::get(self::SUSPECTS_CACHE);
    }

    /**
     * Recalcula las sospechosas: ofertas con descripción y MIN_SIGNALS o más señales, agrupadas por empresa, de
     * empresas que no están en la lista activa. Recorre las ofertas con descripción (en local, ≈ 10-30 s).
     */
    public static function computeSuspects(): array
    {
        $t = microtime(true);
        $flags = [];
        foreach (self::SIGNALS as $k => $re) {
            $flags[] = $k === 'no_experience'
                ? "(LOWER(jo.description) REGEXP '{$re}' OR LOWER(jo.title) REGEXP 'no experience')"
                : "(LOWER(jo.description) REGEXP '{$re}')";
        }
        $cols = implode(', ', array_map(fn ($k, $f) => "{$f} AS s_{$k}", array_keys(self::SIGNALS), $flags));
        $score = implode(' + ', array_map(fn ($k) => "s_{$k}", array_keys(self::SIGNALS)));
        $rows = DB::select("SELECT company, source, title, published_at, ti_status, {$score} AS score, "
            . implode(', ', array_map(fn ($k) => "s_{$k}", array_keys(self::SIGNALS))) . "
            FROM (SELECT jo.company, jo.source, jo.title, jo.published_at, jo.ti_status, {$cols}
                  FROM job_offers jo WHERE jo.description IS NOT NULL AND jo.description <> '' AND jo.company IS NOT NULL AND jo.company <> '') x
            WHERE {$score} >= " . self::MIN_SIGNALS);

        $groups = [];
        foreach ($rows as $r) {
            if (self::match($r->company, $r->source) !== null) {
                continue;
            }
            $key = mb_strtolower(trim($r->company));
            $g = &$groups[$key];
            $g ??= ['company' => $r->company, 'offers' => 0, 'counting' => 0, 'sources' => [], 'titles' => [], 'signals' => array_fill_keys(array_keys(self::SIGNALS), 0), 'max_score' => 0, 'last' => null];
            $g['offers']++;
            $g['counting'] += $r->ti_status !== 'no_ti' ? 1 : 0;
            $g['sources'][$r->source] = true;
            $g['titles'][$r->title] = ($g['titles'][$r->title] ?? 0) + 1;
            foreach (array_keys(self::SIGNALS) as $k) {
                $g['signals'][$k] += (int) $r->{"s_{$k}"};
            }
            $g['max_score'] = max($g['max_score'], (int) $r->score);
            $g['last'] = max($g['last'] ?? '', substr((string) $r->published_at, 0, 10));
            unset($g);
        }
        $list = array_values(array_map(function ($g) {
            arsort($g['titles']);
            $g['titles'] = array_map(fn ($t, $n) => ['title' => $t, 'n' => $n], array_keys(array_slice($g['titles'], 0, 5, true)), array_slice($g['titles'], 0, 5, true));
            $g['sources'] = array_keys($g['sources']);

            return $g;
        }, $groups));
        usort($list, fn ($a, $b) => $b['offers'] <=> $a['offers']);

        $result = ['computed_at' => now()->toDateTimeString(), 'seconds' => round(microtime(true) - $t, 1), 'min_signals' => self::MIN_SIGNALS,
            'companies' => $list, 'offers' => array_sum(array_column($list, 'offers'))];
        Cache::forever(self::SUSPECTS_CACHE, $result);

        return $result;
    }

    /** Empresa con marcas vigentes: el módulo de IA no la reclasifica por título. */
    public static function markedSubquery(): ?string
    {
        return self::ready()
            ? 'NOT EXISTS (SELECT 1 FROM ' . self::MARKS . ' cem WHERE cem.job_offer_id = job_offers.id AND cem.reverted_at IS NULL)'
            : null;
    }
}
