<?php

namespace App\Services\AiClassification;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Cruce de los resultados de staging con la base EN VIVO (ai:apply-staging, PLAN_RANKINGS.md, Bloque 11). En producción
 * solo se importan las tablas ai_staging_*; job_offers y entity_trends nunca se restauran desde local.
 *
 * Orden: 1) versiones de prompt (se cargan si no existen, por cuerpo y modelo; la que estaba activa en local se activa)
 *        2) title_key de las ofertas pendientes (OfferClassifier::fillTitleKeys)
 *        3) decisiones por título → ai_title_classifications (solo títulos SIN decisión en producción)
 *        4) decisiones por oferta → job_offers, solo si el id y el título exacto coinciden y la oferta sigue pendiente
 *        5) herencia por título (OfferClassifier::inherit) sobre TODAS las pendientes, incluidas las que entraron
 *           después del respaldo
 *        6) tendencias → entity_trends, solo si el id y la URL coinciden y el reporte sigue pendiente
 * Nunca se pisa lo manual, lo de keyword ni lo ya clasificado (ti_status / relevance_status 'pendiente' y origen NULL).
 * Idempotente: una segunda ejecución no cambia nada. Por tramos de $chunk filas (memoria acotada).
 */
class StagingApplier
{
    public const IMPACT_KEY = 'ai_staging:impact';

    public function __construct(private OfferClassifier $offers, private ModuleService $module)
    {
    }

    /* =================== efecto (dry-run y pestaña del módulo) =================== */

    /**
     * Qué cambiaría al aplicar, sin escribir nada: ofertas por estado (por título y por oferta), tendencias por estado,
     * lo que no coincide o ya está clasificado, lo que seguiría pendiente y las versiones de prompt.
     */
    public function impact(bool $store = false): array
    {
        $min = (int) config('ai_classification.min_description', 50);
        // clave => código entero (StagingStore::titleCodes): memoria acotada con ~120 mil títulos en cada mapa
        $existing = StagingStore::titleCodes('ai_title_classifications');
        $staged = StagingStore::titleCodes(StagingStore::TITLES);
        $single = [];
        foreach (DB::table(StagingStore::OFFERS)->select('job_offer_id', 'title', 'status')->cursor() as $o) {
            $single[(int) $o->job_offer_id] = [$o->title, $o->status];
        }

        $offers = ['by_title' => ['ti' => 0, 'no_ti' => 0, 'dudosa' => 0], 'by_offer' => ['ti' => 0, 'no_ti' => 0, 'dudosa' => 0],
            'title_existing_decision' => 0, 'pending_now' => 0, 'pending_after' => 0];
        $pdo = DB::connection()->getPdo();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $st = $pdo->prepare('SELECT jo.id, jo.title, jo.title_key, CHAR_LENGTH(' . OfferClassifier::DESC . ") AS dl
                FROM job_offers jo WHERE jo.ti_status = 'pendiente' AND jo.ti_origin IS NULL");
            $st->execute();
            while ($r = $st->fetch(PDO::FETCH_OBJ)) {
                $offers['pending_now']++;
                $id = (int) $r->id;
                if (isset($single[$id]) && $single[$id][0] === $r->title) {
                    $offers['by_offer'][$single[$id][1]]++;
                    continue;
                }
                $key = $r->title_key ?: (TitleKey::key($r->title) ?: OfferClassifier::EMPTY_KEY);
                $d = $existing[$key] ?? $staged[$key] ?? null;
                $paren = str_contains((string) $r->title, '(') || str_contains((string) $r->title, '[');
                if ($d !== null && (StagingStore::inheritsWithoutText($d) || ((int) $r->dl < $min && ! $paren))) {
                    $offers['by_title'][StagingStore::codeStatus($d)]++;
                    if (isset($existing[$key])) {
                        $offers['title_existing_decision']++;
                    }
                } else {
                    $offers['pending_after']++;
                }
            }
            $st->closeCursor();
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }
        $o = DB::selectOne('SELECT COUNT(*) total,
                SUM(jo.id IS NULL OR jo.title COLLATE utf8mb4_bin <> s.title) no_match,
                SUM(jo.id IS NOT NULL AND jo.title COLLATE utf8mb4_bin = s.title AND NOT (jo.ti_status = \'pendiente\' AND jo.ti_origin IS NULL)) classified
            FROM ' . StagingStore::OFFERS . ' s LEFT JOIN job_offers jo ON jo.id = s.job_offer_id');
        $offers['staged_offers'] = (int) $o->total;
        $offers['staged_offers_no_match'] = (int) $o->no_match;
        $offers['staged_offers_already_classified'] = (int) $o->classified;
        $offers['staged_titles'] = count($staged);
        $offers['staged_titles_with_existing_decision'] = count(array_intersect_key($staged, $existing));

        $trends = ['by_status' => ['relevante' => 0, 'ruido' => 0, 'dudosa' => 0], 'by_origin' => ['regla' => 0, 'ia' => 0]];
        foreach (DB::select('SELECT s.status, s.origin, COUNT(*) n FROM ' . StagingStore::TRENDS . ' s
                JOIN entity_trends et ON et.id = s.entity_trend_id AND ' . self::URL_MATCH . "
                WHERE et.relevance_status = 'pendiente' AND et.relevance_origin IS NULL GROUP BY s.status, s.origin") as $r) {
            $trends['by_status'][$r->status] += (int) $r->n;
            $trends['by_origin'][$r->origin] += (int) $r->n;
        }
        $t = DB::selectOne('SELECT COUNT(*) total,
                SUM(et.id IS NULL OR NOT (' . self::URL_MATCH . ")) no_match,
                SUM(et.id IS NOT NULL AND " . self::URL_MATCH . " AND NOT (et.relevance_status = 'pendiente' AND et.relevance_origin IS NULL)) classified
            FROM " . StagingStore::TRENDS . ' s LEFT JOIN entity_trends et ON et.id = s.entity_trend_id');
        $trends['staged'] = (int) $t->total;
        $trends['no_match'] = (int) $t->no_match;
        $trends['already_classified'] = (int) $t->classified;
        $trends['pending_now'] = (int) DB::table('entity_trends')->where('relevance_status', 'pendiente')->whereNull('relevance_origin')->count();
        $trends['pending_after'] = $trends['pending_now'] - array_sum($trends['by_status']);

        $out = [
            'at' => now()->toDateTimeString(),
            'prompts' => $this->loadPrompts(true),
            'offers' => $offers,
            'trends' => $trends,
            'totals' => [
                'offers' => ['ti' => $offers['by_title']['ti'] + $offers['by_offer']['ti'], 'no_ti' => $offers['by_title']['no_ti'] + $offers['by_offer']['no_ti'],
                    'dudosa' => $offers['by_title']['dudosa'] + $offers['by_offer']['dudosa'], 'pending_after' => $offers['pending_after']],
                'trends' => $trends['by_status'] + ['pending_after' => $trends['pending_after']],
            ],
        ];
        if ($store) {
            Cache::forever(self::IMPACT_KEY, $out);
        }

        return $out;
    }

    /** Misma URL (exacta; las dos NULL también cuenta). */
    private const URL_MATCH = 'et.source_url COLLATE utf8mb4_bin <=> s.source_url COLLATE utf8mb4_bin';

    /* =================== versiones de prompt =================== */

    /**
     * Carga en ai_prompt_versions las versiones usadas en staging que no existan (mismo tipo, cuerpo y modelo), como
     * versión siguiente; la que estaba activa en local queda activa. Con $dry solo informa.
     */
    public function loadPrompts(bool $dry): array
    {
        $out = [];
        foreach (DB::table(StagingStore::PROMPTS)->orderBy('id')->get() as $sv) {
            $p = DB::table('ai_prompts')->where('kind', $sv->kind)->first();
            if (! $p) {
                throw new RuntimeException("No existe el prompt '{$sv->kind}' en esta base (falta la migración 2026_11_25_000006)");
            }
            $match = DB::table('ai_prompt_versions')->where('prompt_id', $p->id)->where('model', $sv->model)
                ->whereRaw('MD5(body) = ?', [$sv->body_md5])->orderBy('id')->first(['id', 'version']);
            $row = ['local_version' => (int) $sv->version, 'kind' => $sv->kind, 'model' => $sv->model];
            if ($match) {
                $id = (int) $match->id;
                $row['action'] = 'ya existe (versión ' . $match->version . ')';
            } elseif ($dry) {
                $id = null;
                $row['action'] = 'se cargaría como versión ' . ((int) DB::table('ai_prompt_versions')->where('prompt_id', $p->id)->max('version') + 1);
            } else {
                $id = DB::transaction(function () use ($p, $sv) {
                    $n = (int) DB::table('ai_prompt_versions')->where('prompt_id', $p->id)->lockForUpdate()->max('version') + 1;

                    return DB::table('ai_prompt_versions')->insertGetId([
                        'prompt_id' => $p->id, 'version' => $n, 'body' => $sv->body, 'model' => $sv->model,
                        'note' => mb_substr("Cargada desde staging (versión local {$sv->version})" . ($sv->note ? ". {$sv->note}" : ''), 0, 500),
                        'status' => 'borrador', 'created_by' => 'ai:apply-staging', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                });
                $row['action'] = 'cargada como versión ' . DB::table('ai_prompt_versions')->where('id', $id)->value('version');
            }
            if ($sv->was_active && (int) $p->active_version_id !== (int) $id) {
                if ($dry) {
                    $row['action'] .= '; se activaría (era la activa en local)';
                } else {
                    $this->module->activate($id, 'ai:apply-staging');
                    $row['action'] .= '; activada (era la activa en local)';
                }
            }
            if (! $dry) {
                DB::table(StagingStore::PROMPTS)->where('id', $sv->id)->update(['production_version_id' => $id, 'loaded_at' => now()]);
            }
            $out[] = $row;
        }

        return $out;
    }

    /* =================== aplicar =================== */

    public function apply(RunLog $run, int $chunk = 5000, array $kinds = ['offers', 'trends']): array
    {
        $before = $this->statusCounts();
        $out = ['prompts' => $this->loadPrompts(false)];
        if (DB::table(StagingStore::PROMPTS)->whereNull('production_version_id')->exists()) {
            throw new RuntimeException('Hay versiones de prompt de staging sin cargar');
        }

        if (in_array('offers', $kinds, true)) {
            $out['title_keys_filled'] = $this->offers->fillTitleKeys(['1 = 1', []]);
            $out['titles_loaded'] = $this->applyTitles($run->id, $chunk);
            $out['offers_single'] = $this->applyOffers($run->id, $chunk);
            $out['offers_inherited'] = $this->offers->inherit(['1 = 1', []]);
            $run->add('inherited', $out['offers_inherited']);
        }
        if (in_array('trends', $kinds, true)) {
            $out['trends'] = $this->applyTrends($run->id, $chunk);
        }

        $after = $this->statusCounts();
        foreach (['offers', 'trends'] as $k) {
            foreach ($after[$k] as $s => $n) {
                $out['changes'][$k][$s] = $n - ($before[$k][$s] ?? 0);
            }
        }
        $out['pending_after'] = ['offers' => $after['offers']['pendiente'] ?? 0, 'trends' => $after['trends']['pendiente'] ?? 0];
        $run->add('processed', max(0, ($before['offers']['pendiente'] ?? 0) - ($after['offers']['pendiente'] ?? 0))
            + max(0, ($before['trends']['pendiente'] ?? 0) - ($after['trends']['pendiente'] ?? 0)));

        return $out;
    }

    /** Ofertas y tendencias por estado (índices (ti_status, ti_origin) y (relevance_status, relevance_origin)). */
    public function statusCounts(): array
    {
        return [
            'offers' => DB::table('job_offers')->groupBy('ti_status')->pluck(DB::raw('COUNT(*)'), 'ti_status')->map(fn ($n) => (int) $n)->all(),
            'trends' => DB::table('entity_trends')->groupBy('relevance_status')->pluck(DB::raw('COUNT(*)'), 'relevance_status')->map(fn ($n) => (int) $n)->all(),
        ];
    }

    /** Decisiones por título → ai_title_classifications (con su fila de historial), solo títulos sin decisión. */
    private function applyTitles(int $runId, int $chunk): array
    {
        $T = StagingStore::TITLES;
        $P = StagingStore::PROMPTS;
        $loaded = 0;
        $skipped = 0;
        $cursor = '';
        while (true) {
            $keys = DB::table($T)->where('title_key', '>', $cursor)->orderBy('title_key')->limit($chunk)->pluck('title_key')->all();
            if (! $keys) {
                break;
            }
            $in = implode(',', array_fill(0, count($keys), '?'));
            DB::transaction(function () use ($T, $P, $in, $keys, $runId, &$loaded) {
                DB::insert("INSERT INTO ai_classification_results
                        (kind, item_key, status, category, reason, confidence, depends_on_description, prompt_version_id, model, origin, pass, run_id, created_at)
                    SELECT 'offer_title', s.title_key, s.status, s.category, s.reason, s.confidence, s.depends_on_description,
                           spv.production_version_id, s.model, 'ia', 'title', ?, NOW()
                    FROM {$T} s
                    LEFT JOIN ai_title_classifications tc ON tc.title_key = s.title_key
                    LEFT JOIN {$P} spv ON spv.id = s.prompt_version_id
                    WHERE s.title_key IN ({$in}) AND tc.title_key IS NULL", array_merge([$runId], $keys));
                $loaded += DB::affectingStatement("INSERT INTO ai_title_classifications
                        (title_key, title, status, depends_on_description, category, reason, confidence, prompt_version_id, model, origin, result_id, created_at, updated_at)
                    SELECT s.title_key, s.title, s.status, s.depends_on_description, s.category, s.reason, s.confidence,
                           r.prompt_version_id, s.model, 'ia', r.id, NOW(), NOW()
                    FROM {$T} s
                    JOIN ai_classification_results r ON r.kind = 'offer_title' AND r.run_id = ?
                         AND r.item_key = CONVERT(s.title_key USING utf8mb4) COLLATE utf8mb4_unicode_ci
                    LEFT JOIN ai_title_classifications tc ON tc.title_key = s.title_key
                    WHERE s.title_key IN ({$in}) AND tc.title_key IS NULL", array_merge([$runId], $keys));
                DB::update("UPDATE {$T} s JOIN ai_title_classifications tc ON tc.title_key = s.title_key
                    JOIN ai_classification_results r ON r.id = tc.result_id AND r.run_id = ?
                    SET s.applied_at = NOW() WHERE s.title_key IN ({$in})", array_merge([$runId], $keys));
            });
            $skipped += count($keys);
            $cursor = end($keys);
        }

        return ['loaded' => $loaded, 'already_decided' => $skipped - $loaded];
    }

    /** Decisiones por oferta: id + título exacto + oferta pendiente sin origen. */
    private function applyOffers(int $runId, int $chunk): array
    {
        $S = StagingStore::OFFERS;
        $P = StagingStore::PROMPTS;
        $match = "jo.title COLLATE utf8mb4_bin = s.title AND jo.ti_status = 'pendiente' AND jo.ti_origin IS NULL";
        $applied = 0;
        $cursor = 0;
        while (true) {
            $ids = DB::table($S)->where('job_offer_id', '>', $cursor)->orderBy('job_offer_id')->limit($chunk)->pluck('job_offer_id')->all();
            if (! $ids) {
                break;
            }
            $in = implode(',', array_map('intval', $ids));
            DB::transaction(function () use ($S, $P, $match, $in, $runId, &$applied) {
                DB::insert("INSERT INTO ai_classification_results
                        (kind, item_key, status, category, reason, confidence, prompt_version_id, model, origin, pass, run_id, created_at)
                    SELECT 'offer', s.job_offer_id, s.status, s.category, s.reason, s.confidence, spv.production_version_id, s.model, 'ia',
                           IF(s.origin = 'regla', 'sin_descripcion', 'offer'), ?, NOW()
                    FROM {$S} s JOIN job_offers jo ON jo.id = s.job_offer_id AND {$match}
                    LEFT JOIN {$P} spv ON spv.id = s.prompt_version_id
                    WHERE s.job_offer_id IN ({$in})", [$runId]);
                $applied += DB::update("UPDATE job_offers jo
                    JOIN {$S} s ON s.job_offer_id = jo.id
                    JOIN ai_classification_results r ON r.kind = 'offer' AND r.run_id = ? AND r.item_key = CAST(s.job_offer_id AS CHAR)
                    SET jo.ti_status = s.status, jo.ti_origin = 'ia', jo.ti_result_id = r.id, jo.ti_batch_id = NULL
                    WHERE s.job_offer_id IN ({$in}) AND {$match}", [$runId]);
                $this->markApplied($S, 'job_offer_id', $in, 'job_offers', 'ti_result_id', $runId,
                    "jo.id IS NULL OR jo.title COLLATE utf8mb4_bin <> s.title", 'jo');
            });
            $cursor = end($ids);
        }

        return ['applied' => $applied] + $this->applyStatusCounts($S);
    }

    /** Tendencias: id + URL exacta + reporte pendiente sin origen. Reglas: una fila de historial por categoría. */
    private function applyTrends(int $runId, int $chunk): array
    {
        $S = StagingStore::TRENDS;
        $P = StagingStore::PROMPTS;
        $match = 'et.id = s.entity_trend_id AND ' . self::URL_MATCH . " AND et.relevance_status = 'pendiente' AND et.relevance_origin IS NULL";
        $ruleIds = [];
        foreach (DB::table($S)->where('origin', 'regla')->distinct()->pluck('category') as $cat) {
            $ruleIds[$cat] = DB::table('ai_classification_results')->insertGetId([
                'kind' => 'trend', 'item_key' => "regla:{$cat}", 'status' => 'ruido', 'category' => $cat,
                'reason' => $cat === 'generado_por_ia' ? 'Generado por GPT sin búsqueda web (fuente no verificable)' : "Regla de URL: {$cat}",
                'origin' => 'regla', 'pass' => 'rule', 'run_id' => $runId, 'items_affected' => 0, 'created_at' => now(),
            ]);
        }
        $byRule = array_fill_keys(array_keys($ruleIds), 0);
        $byAi = 0;
        $cursor = 0;
        while (true) {
            $ids = DB::table($S)->where('entity_trend_id', '>', $cursor)->orderBy('entity_trend_id')->limit($chunk)->pluck('entity_trend_id')->all();
            if (! $ids) {
                break;
            }
            $in = implode(',', array_map('intval', $ids));
            DB::transaction(function () use ($S, $P, $match, $in, $runId, $ruleIds, &$byRule, &$byAi) {
                DB::insert("INSERT INTO ai_classification_results
                        (kind, item_key, status, category, reason, confidence, prompt_version_id, model, origin, pass, run_id, created_at)
                    SELECT 'trend', s.entity_trend_id, s.status, s.category, s.reason, s.confidence, spv.production_version_id, s.model, 'ia', 'trend', ?, NOW()
                    FROM {$S} s JOIN entity_trends et ON {$match}
                    LEFT JOIN {$P} spv ON spv.id = s.prompt_version_id
                    WHERE s.origin = 'ia' AND s.entity_trend_id IN ({$in})", [$runId]);
                $byAi += DB::update("UPDATE entity_trends et
                    JOIN {$S} s ON s.entity_trend_id = et.id
                    JOIN ai_classification_results r ON r.kind = 'trend' AND r.run_id = ? AND r.item_key = CAST(s.entity_trend_id AS CHAR)
                    SET et.relevance_status = s.status, et.relevance_origin = 'ia', et.ai_result_id = r.id, et.ai_batch_id = NULL
                    WHERE s.origin = 'ia' AND s.entity_trend_id IN ({$in}) AND {$match}", [$runId]);
                foreach ($ruleIds as $cat => $rid) {
                    $byRule[$cat] += DB::update("UPDATE entity_trends et JOIN {$S} s ON s.entity_trend_id = et.id
                        SET et.relevance_status = s.status, et.relevance_origin = 'regla', et.ai_result_id = ?
                        WHERE s.origin = 'regla' AND s.category = ? AND s.entity_trend_id IN ({$in}) AND {$match}", [$rid, $cat]);
                }
                $this->markApplied($S, 'entity_trend_id', $in, 'entity_trends', 'ai_result_id', $runId,
                    'et.id IS NULL OR NOT (' . self::URL_MATCH . ')', 'et');
            });
            $cursor = end($ids);
        }
        foreach ($ruleIds as $cat => $rid) {
            $byRule[$cat]
                ? DB::table('ai_classification_results')->where('id', $rid)->update(['items_affected' => $byRule[$cat]])
                : DB::table('ai_classification_results')->where('id', $rid)->delete();
        }

        return ['by_ai' => $byAi, 'by_rule' => $byRule] + $this->applyStatusCounts($S);
    }

    /**
     * Registra en la tabla de staging qué pasó con cada fila del tramo: aplicada (este cruce la escribió),
     * no_coincide (no existe o cambió el título / la URL) o ya_clasificada (estaba decidida en producción).
     */
    private function markApplied(string $S, string $pk, string $in, string $target, string $resultCol, int $runId, string $noMatch, string $alias): void
    {
        DB::update("UPDATE {$S} s JOIN {$target} {$alias} ON {$alias}.id = s.{$pk}
            JOIN ai_classification_results r ON r.id = {$alias}.{$resultCol} AND r.run_id = ?
            SET s.apply_status = 'aplicada', s.applied_at = NOW() WHERE s.{$pk} IN ({$in})", [$runId]);
        DB::update("UPDATE {$S} s LEFT JOIN {$target} {$alias} ON {$alias}.id = s.{$pk}
            SET s.apply_status = IF({$noMatch}, 'no_coincide', 'ya_clasificada'), s.applied_at = NOW()
            WHERE s.{$pk} IN ({$in}) AND (s.apply_status IS NULL OR s.apply_status <> 'aplicada')");
    }

    private function applyStatusCounts(string $table): array
    {
        return DB::table($table)->groupBy('apply_status')->pluck(DB::raw('COUNT(*)'), 'apply_status')
            ->mapWithKeys(fn ($n, $k) => [($k ?: 'sin_aplicar') => (int) $n])->all();
    }
}
