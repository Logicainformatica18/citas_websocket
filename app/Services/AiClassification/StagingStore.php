<?php

namespace App\Services\AiClassification;

use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Modo STAGING de ai:classify-history (PLAN_RANKINGS.md, Bloque 11): se clasifica el histórico de una copia local de
 * producción y los resultados se guardan SOLO en las tablas ai_staging_* (nunca se escriben job_offers ni
 * entity_trends, ni siquiera title_key: la clave se calcula en memoria).
 *
 * "Pendiente" en staging = pendiente en la base (ti_status / relevance_status 'pendiente', sin origen) y sin decisión en
 * staging. Lo que está en un lote de staging en curso se reconoce por ai_batch_requests (no hay en_proceso).
 */
class StagingStore
{
    public const TITLES = 'ai_staging_title_results';

    public const OFFERS = 'ai_staging_offer_results';

    public const TRENDS = 'ai_staging_trend_results';

    public const PROMPTS = 'ai_staging_prompt_versions';

    /** Revisión de las exclusiones por palabra clave (solo para detectar falsos positivos; no se aplica). */
    public const KEYWORDS = 'ai_staging_keyword_review';

    /* =================== en curso =================== */

    /**
     * Elementos de los lotes de staging en curso: claves de título (pasada por título y revisión de keywords), ids de
     * oferta e ids de tendencia.
     *
     * @return array{title: array<string, true>, offer: array<int, true>, trend: array<int, true>, keyword: array<string, true>}
     */
    public function busy(): array
    {
        $out = ['title' => [], 'offer' => [], 'trend' => [], 'keyword' => []];
        $batches = DB::table('ai_batches')->where('staging', true)->where('status', 'enviado')->pluck('pass', 'id');
        foreach ($batches as $bid => $pass) {
            foreach (DB::table('ai_batch_requests')->where('batch_id', $bid)->pluck('items') as $json) {
                foreach (json_decode($json, true) ?: [] as $item) {
                    if ($pass === 'title' || $pass === 'keyword') {
                        $out[$pass][$item[0]] = true;       // [clave, título, …]
                    } else {
                        $out[$pass][(int) $item] = true;
                    }
                }
            }
        }

        return $out;
    }

    /* =================== plan de ofertas =================== */

    public const STATUS_CODE = ['ti' => 0, 'no_ti' => 1, 'dudosa' => 2];

    /**
     * Decisiones por título de una tabla (staging o ai_title_classifications) como clave => entero
     * (estado + 4 si depende de la descripción): un arreglo de enteros ocupa mucho menos que uno de arreglos.
     */
    public static function titleCodes(string $table): array
    {
        $out = [];
        foreach (DB::table($table)->select('title_key', 'status', 'depends_on_description')->cursor() as $t) {
            $out[$t->title_key] = self::STATUS_CODE[$t->status] + ($t->depends_on_description ? 4 : 0);
        }

        return $out;
    }

    public static function codeStatus(int $code): string
    {
        return array_search($code & 3, self::STATUS_CODE, true);
    }

    /** La decisión del título se hereda aunque la oferta tenga descripción: ti / no_ti y no depende de ella. */
    public static function inheritsWithoutText(int $code): bool
    {
        return ($code & 3) !== 2 && ($code & 4) === 0;
    }

    /**
     * Igual que OfferClassifier::plan(), pero contra las decisiones de staging y sin escribir nada:
     *   inherit  ofertas que heredarían la decisión de su título (se aplican en producción, no aquí)
     *   title    títulos específicos sin decisión: clave => [título, n ofertas]; companies: clave => "a; b; c"
     *   offer    ids para la pasada por oferta (genéricos con texto, o título dudoso / d = 1 con texto)
     *   rule     ids de genéricos sin descripción (→ dudosa por regla, sin llamada)
     *   done     ya tienen decisión individual en staging
     */
    public function planOffers(array $scope, ?int $limit = null): array
    {
        [$sql, $b] = $scope;
        $titles = self::titleCodes(self::TITLES);   // clave => código (memoria: ~120 mil títulos)
        $done = array_flip(DB::table(self::OFFERS)->pluck('job_offer_id')->map(fn ($v) => (int) $v)->all());
        $busy = $this->busy();
        $min = (int) config('ai_classification.min_description', 50);
        $chars = (int) config('ai_classification.description_chars', 2000);

        $plan = ['inherit' => 0, 'title' => [], 'companies' => [], 'offer' => [], 'rule' => [], 'busy' => 0, 'done' => 0,
            'considered' => 0, 'offer_desc_chars' => 0];
        $companies = [];
        $pdo = DB::connection()->getPdo();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $st = $pdo->prepare('SELECT jo.id, jo.title, jo.company, jo.title_key, CHAR_LENGTH(' . OfferClassifier::DESC . ") AS dl
                FROM job_offers jo WHERE jo.ti_status = 'pendiente' AND jo.ti_origin IS NULL AND {$sql}
                ORDER BY jo.id DESC" . ($limit ? ' LIMIT ' . (int) $limit : ''));
            $st->execute($b);
            while ($r = $st->fetch(PDO::FETCH_OBJ)) {
                $plan['considered']++;
                $id = (int) $r->id;
                if (isset($done[$id])) {
                    $plan['done']++;
                    continue;
                }
                $key = $r->title_key ?: (TitleKey::key($r->title) ?: OfferClassifier::EMPTY_KEY);
                $paren = str_contains((string) $r->title, '(') || str_contains((string) $r->title, '[');
                $hasText = (int) $r->dl >= $min;
                $toOffer = false;
                if (isset($titles[$key])) {
                    if (self::inheritsWithoutText($titles[$key]) || (! $hasText && ! $paren)) {
                        $plan['inherit']++;
                    } else {
                        $toOffer = true;            // segunda pasada con la descripción
                    }
                } elseif (TitleKey::isGeneric((string) $r->title)) {
                    if ($hasText || $paren) {
                        $toOffer = true;
                    } else {
                        $plan['rule'][] = $id;
                    }
                } elseif (isset($busy['title'][$key])) {
                    $plan['busy']++;
                } else {
                    if (isset($plan['title'][$key])) {
                        $plan['title'][$key][1]++;
                    } else {
                        $plan['title'][$key] = [(string) $r->title, 1];
                    }
                    // Hasta 3 empresas por título (las primeras en orden alfabético, como el GROUP_CONCAT del modo normal),
                    // guardadas como un solo texto para no agotar la memoria con 120 mil títulos
                    $c = OfferClassifier::clean($r->company, 80);
                    if ($c !== '') {
                        $names = isset($companies[$key]) ? explode("\x1F", $companies[$key]) : [];
                        if (! in_array($c, $names, true)) {
                            $names[] = $c;
                            if (count($names) > 3) {
                                usort($names, 'strcasecmp');
                                array_pop($names);
                            }
                            $companies[$key] = implode("\x1F", $names);
                        }
                    }
                }
                if ($toOffer) {
                    if (isset($busy['offer'][$id])) {
                        $plan['busy']++;
                    } else {
                        $plan['offer'][] = $id;
                        $plan['offer_desc_chars'] += min((int) $r->dl, $chars);
                    }
                }
            }
            $st->closeCursor();
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }
        foreach ($companies as $key => $joined) {
            $names = explode("\x1F", $joined);
            usort($names, 'strcasecmp');
            $plan['companies'][$key] = implode('; ', $names);
        }

        return $plan;
    }

    /**
     * Líneas de la pasada por título con las empresas del plan (title_key de job_offers puede estar vacío en la copia).
     *
     * @param  array<string, array{0: string, 1: int}>  $titles
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    public function titleLines(array $titles, array $companies): array
    {
        $map = [];
        $lines = [];
        $i = 0;
        foreach ($titles as $key => [$title]) {
            $map[++$i] = $key;
            $lines[$i] = $i . "\t" . OfferClassifier::clean($title, 200) . "\t" . OfferClassifier::clean($companies[$key] ?? '', 120) . "\t";
        }

        return [$map, $lines];
    }

    /** Genéricos sin descripción → dudosa por regla (origen regla, pasada 0). */
    public function saveGenericRule(array $ids): int
    {
        $n = 0;
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = DB::table('job_offers')->whereIn('id', $chunk)->get(['id', 'title']);
            $now = now();
            $n += DB::table(self::OFFERS)->insertOrIgnore($rows->map(fn ($r) => [
                'job_offer_id' => $r->id, 'title' => $r->title, 'title_key' => TitleKey::key($r->title) ?: OfferClassifier::EMPTY_KEY,
                'status' => 'dudosa', 'reason' => 'Título genérico sin descripción: revisión manual', 'origin' => 'regla', 'pass' => 0,
                'classified_at' => $now,
            ])->all());
        }

        return $n;
    }

    /* =================== revisión de las exclusiones por palabra clave =================== */

    public static function keywordReviewAvailable(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasTable(self::KEYWORDS);
    }

    /**
     * Ofertas no_ti / keyword agrupadas por título (clave normalizada) que aún no se revisaron ni están en un lote:
     *   titles     clave => [título de ejemplo (el más reciente), n ofertas, id de la keyword más frecuente]
     *   companies  clave => "a; b; c"
     */
    public function planKeywordReview(?int $limit = null): array
    {
        $reviewed = array_flip(DB::table(self::KEYWORDS)->pluck('title_key')->all());
        $busy = $this->busy()['keyword'];
        $titles = [];
        $excl = [];
        $companies = [];
        $plan = ['considered' => 0, 'reviewed' => 0, 'busy' => 0];
        $pdo = DB::connection()->getPdo();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $st = $pdo->prepare("SELECT jo.title, jo.company, jo.title_key, jo.title_exclusion_id FROM job_offers jo
                WHERE jo.ti_status = 'no_ti' AND jo.ti_origin = 'keyword' ORDER BY jo.id DESC");
            $st->execute();
            while ($r = $st->fetch(PDO::FETCH_OBJ)) {
                $plan['considered']++;
                $key = $r->title_key ?: (TitleKey::key($r->title) ?: OfferClassifier::EMPTY_KEY);
                if (isset($reviewed[$key])) {
                    $plan['reviewed']++;
                    continue;
                }
                if (isset($busy[$key])) {
                    $plan['busy']++;
                    continue;
                }
                if (! isset($titles[$key])) {
                    if ($limit && count($titles) >= $limit) {
                        continue;
                    }
                    $titles[$key] = [(string) $r->title, 0, null];
                }
                $titles[$key][1]++;
                $e = (int) $r->title_exclusion_id;
                $excl[$key][$e] = ($excl[$key][$e] ?? 0) + 1;
                $c = OfferClassifier::clean($r->company, 80);
                if ($c !== '') {
                    $names = isset($companies[$key]) ? explode("\x1F", $companies[$key]) : [];
                    if (! in_array($c, $names, true)) {
                        $names[] = $c;
                        if (count($names) > 3) {
                            usort($names, 'strcasecmp');
                            array_pop($names);
                        }
                        $companies[$key] = implode("\x1F", $names);
                    }
                }
            }
            $st->closeCursor();
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }
        foreach ($excl as $key => $counts) {
            arsort($counts);
            $titles[$key][2] = array_key_first($counts) ?: null;
        }
        $plan['titles'] = $titles;
        $plan['companies'] = [];
        foreach ($companies as $key => $joined) {
            $names = explode("\x1F", $joined);
            usort($names, 'strcasecmp');
            $plan['companies'][$key] = implode('; ', $names);
        }

        return $plan;
    }

    /** Costo estimado de la revisión (pasada por título, 50 por llamada, Batch API). */
    public function estimateKeywordReview(array $plan, object $version): array
    {
        $per = (int) config('ai_classification.per_request.title', 50);
        $n = count($plan['titles']);
        $chars = 0;
        foreach ($plan['titles'] as [$t]) {
            $chars += mb_strlen($t) + 45;
        }
        $calls = (int) ceil($n / $per);
        $in = (int) ($calls * Cost::tokens($version->body) + $chars / 3.5);
        $out = $n * 32;

        return ['calls' => $calls, 'tokens_in' => $in, 'tokens_out' => $out, 'cost_usd' => round(Cost::usd($version->model, $in, 0, $out, true), 2)];
    }

    /** @param  array{0: string, 1: string, 2: int|null, 3: int}  $item  [clave, título, id de keyword, n ofertas] */
    public function saveKeywordReview(array $item, array $x, object $version, ?int $batchId): void
    {
        static $patterns = null;
        $patterns ??= DB::table('job_title_exclusion_keywords')->pluck('pattern', 'id')->all();
        [$key, $title, $exclusionId, $n] = $item + [null, '', null, 0];
        DB::table(self::KEYWORDS)->upsert([[
            'title_key' => $key, 'title' => mb_substr((string) $title, 0, 500), 'exclusion_id' => $exclusionId,
            'pattern' => $exclusionId ? mb_substr((string) ($patterns[$exclusionId] ?? ''), 0, 255) : null, 'offers' => (int) $n,
            'status' => OfferClassifier::cls($x['c'] ?? null), 'depends_on_description' => (int) ($x['d'] ?? 0) === 1,
            'category' => OfferClassifier::str($x['cat'] ?? null, 60), 'reason' => OfferClassifier::str($x['m'] ?? null, 300),
            'confidence' => OfferClassifier::conf($x['p'] ?? null), 'prompt_version_id' => $version->id, 'model' => $version->model,
            'batch_id' => $batchId, 'classified_at' => now(),
        ]], ['title_key'], ['title', 'exclusion_id', 'pattern', 'offers', 'status', 'depends_on_description', 'category', 'reason',
            'confidence', 'prompt_version_id', 'model', 'batch_id', 'classified_at']);
    }

    /* =================== tendencias =================== */

    /** Reglas sin IA sobre las tendencias pendientes del alcance (sin decisión en staging). Con $dry solo cuenta. */
    public function saveTrendRules(array $scope, bool $dry): int
    {
        [$sql, $b] = $scope;
        $cursor = 0;
        $n = 0;
        while (true) {
            $rows = DB::select("SELECT et.id, et.market_entity_id, et.discovered_by, et.source_url FROM entity_trends et
                LEFT JOIN " . self::TRENDS . " s ON s.entity_trend_id = et.id
                WHERE et.id > ? AND et.relevance_status = 'pendiente' AND et.relevance_origin IS NULL AND s.entity_trend_id IS NULL AND {$sql}
                ORDER BY et.id LIMIT 5000", array_merge([$cursor], $b));
            if (! $rows) {
                return $n;
            }
            $insert = [];
            $now = now();
            foreach ($rows as $r) {
                if ($cat = TrendClassifier::ruleFor($r->discovered_by, $r->source_url)) {
                    $insert[] = ['entity_trend_id' => $r->id, 'market_entity_id' => $r->market_entity_id, 'source_url' => $r->source_url,
                        'status' => 'ruido', 'category' => $cat, 'origin' => 'regla', 'classified_at' => $now,
                        'reason' => $cat === 'generado_por_ia' ? 'Generado por GPT sin búsqueda web (fuente no verificable)' : "Regla de URL: {$cat}"];
                }
            }
            $n += count($insert);
            if (! $dry) {
                foreach (array_chunk($insert, 1000) as $chunk) {
                    DB::table(self::TRENDS)->insertOrIgnore($chunk);
                }
            }
            $cursor = end($rows)->id;
        }
    }

    /** Tendencias pendientes del alcance sin decisión en staging, sin regla y fuera de lotes en curso (más nuevas primero). */
    public function pendingTrendIds(array $scope, ?int $limit = null): array
    {
        [$sql, $b] = $scope;
        $busy = $this->busy()['trend'];
        $ids = [];
        $rows = DB::select("SELECT et.id, et.discovered_by, et.source_url FROM entity_trends et
            LEFT JOIN " . self::TRENDS . " s ON s.entity_trend_id = et.id
            WHERE et.relevance_status = 'pendiente' AND et.relevance_origin IS NULL AND s.entity_trend_id IS NULL AND {$sql}
            ORDER BY et.id DESC", $b);
        foreach ($rows as $r) {
            if (isset($busy[(int) $r->id]) || TrendClassifier::ruleFor($r->discovered_by, $r->source_url) !== null) {
                continue;
            }
            $ids[] = (int) $r->id;
            if ($limit && count($ids) >= $limit) {
                break;
            }
        }

        return $ids;
    }

    /* =================== guardar respuestas de la IA =================== */

    public function saveTitle(string $key, string $title, array $x, object $version, ?int $batchId): void
    {
        DB::table(self::TITLES)->upsert([[
            'title_key' => $key, 'title' => mb_substr($title, 0, 500), 'status' => OfferClassifier::cls($x['c'] ?? null),
            'depends_on_description' => (int) ($x['d'] ?? 0) === 1, 'category' => OfferClassifier::str($x['cat'] ?? null, 60),
            'reason' => OfferClassifier::str($x['m'] ?? null, 300), 'confidence' => OfferClassifier::conf($x['p'] ?? null),
            'prompt_version_id' => $version->id, 'model' => $version->model, 'pass' => 1, 'batch_id' => $batchId, 'classified_at' => now(),
        ]], ['title_key'], ['title', 'status', 'depends_on_description', 'category', 'reason', 'confidence', 'prompt_version_id', 'model', 'pass', 'batch_id', 'classified_at']);
    }

    /**
     * Respuestas de la pasada por oferta. pass = 2 si el título ya tenía decisión en staging (segunda pasada),
     * 1 si es un título genérico.
     *
     * @param  array<int, array>  $decisions  id de oferta => fila de la IA
     */
    public function saveOffers(array $decisions, object $version, ?int $batchId): int
    {
        if (! $decisions) {
            return 0;
        }
        $offers = DB::table('job_offers')->whereIn('id', array_keys($decisions))->get(['id', 'title'])->keyBy('id');
        $keys = $offers->map(fn ($o) => TitleKey::key($o->title) ?: OfferClassifier::EMPTY_KEY);
        $second = array_flip(DB::table(self::TITLES)->whereIn('title_key', $keys->unique()->values()->all())->pluck('title_key')->all());
        $rows = [];
        foreach ($decisions as $id => $x) {
            if (! isset($offers[$id])) {
                continue;
            }
            $rows[] = ['job_offer_id' => $id, 'title' => $offers[$id]->title, 'title_key' => $keys[$id],
                'status' => OfferClassifier::cls($x['c'] ?? null), 'category' => OfferClassifier::str($x['cat'] ?? null, 60),
                'reason' => OfferClassifier::str($x['m'] ?? null, 300), 'confidence' => OfferClassifier::conf($x['p'] ?? null),
                'prompt_version_id' => $version->id, 'model' => $version->model, 'origin' => 'ia',
                'pass' => isset($second[$keys[$id]]) ? 2 : 1, 'batch_id' => $batchId, 'classified_at' => now()];
        }
        DB::table(self::OFFERS)->upsert($rows, ['job_offer_id'],
            ['title', 'title_key', 'status', 'category', 'reason', 'confidence', 'prompt_version_id', 'model', 'origin', 'pass', 'batch_id', 'classified_at']);

        return count($rows);
    }

    /** @param  array<int, array>  $decisions  id de tendencia => fila de la IA */
    public function saveTrends(array $decisions, object $version, ?int $batchId): int
    {
        if (! $decisions) {
            return 0;
        }
        $trends = DB::table('entity_trends')->whereIn('id', array_keys($decisions))->get(['id', 'market_entity_id', 'source_url'])->keyBy('id');
        $rows = [];
        foreach ($decisions as $id => $x) {
            if (! isset($trends[$id])) {
                continue;
            }
            $cat = OfferClassifier::str($x['cat'] ?? null, 60);
            $rows[] = ['entity_trend_id' => $id, 'market_entity_id' => $trends[$id]->market_entity_id, 'source_url' => $trends[$id]->source_url,
                'status' => TrendClassifier::cls($x['c'] ?? null, $cat), 'category' => $cat,
                'reason' => OfferClassifier::str($x['m'] ?? null, 300), 'confidence' => OfferClassifier::conf($x['p'] ?? null),
                'prompt_version_id' => $version->id, 'model' => $version->model, 'origin' => 'ia', 'batch_id' => $batchId, 'classified_at' => now()];
        }
        DB::table(self::TRENDS)->upsert($rows, ['entity_trend_id'],
            ['market_entity_id', 'source_url', 'status', 'category', 'reason', 'confidence', 'prompt_version_id', 'model', 'origin', 'batch_id', 'classified_at']);

        return count($rows);
    }

    /**
     * Copia la versión de prompt usada (para llevarla a producción) y actualiza qué versión está activa en local.
     */
    public function copyPromptVersion(int $versionId): void
    {
        $v = DB::table('ai_prompt_versions as v')->join('ai_prompts as p', 'p.id', '=', 'v.prompt_id')->where('v.id', $versionId)
            ->first(['v.id', 'p.kind', 'v.version', 'v.body', 'v.model', 'v.note']);
        if (! $v) {
            return;
        }
        DB::table(self::PROMPTS)->insertOrIgnore([
            'id' => $v->id, 'kind' => $v->kind, 'version' => $v->version, 'body' => $v->body, 'body_md5' => md5($v->body),
            'model' => $v->model, 'note' => $v->note, 'copied_at' => now(),
        ]);
        $active = DB::table('ai_prompts')->pluck('active_version_id')->filter()->map(fn ($id) => (int) $id)->all();
        DB::table(self::PROMPTS)->update(['was_active' => DB::raw($active ? 'id IN (' . implode(',', $active) . ')' : '0')]);
    }
}
