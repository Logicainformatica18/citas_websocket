<?php

namespace App\Services\JobRoles;

use App\Services\AiClassification\Cost;
use App\Services\AiClassification\OpenAiClient;
use App\Services\AiClassification\TitleKey;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Asignación de rol y nivel a los títulos TI del histórico con la Batch API (−50 %), en la copia local (staging,
 * como el Bloque 11). Resultado en job_role_title_assignments con origen "ia" (reemplaza la fila de validación del
 * mismo título). Después se exporta esa tabla a producción. Sin Jobs ni colas: lo corre el operador por consola
 * (roles:classify-history).
 *
 *   plan()     títulos TI (TiTitles: sin no_ti ni dudosas) sin asignación "ia" ni lote en curso. Los títulos genéricos
 *              ("Senior Engineer", TitleKey::isGeneric) no van: su rol depende de la descripción y lo decide
 *              RoleOfferAssigner por oferta (generic_offers).
 *   submit()   arma los lotes (50 títulos por petición) y los envía. Exige el catálogo aprobado.
 *   collect()  consulta los lotes enviados y guarda los resultados de los terminados (applyOutput()).
 */
class RoleHistoryAssigner
{
    public const MODEL = AssignmentEstimate::MODEL;

    public const TITLES_PER_REQUEST = AssignmentEstimate::TITLES_PER_REQUEST;

    private const LEVELS = ['practicante', 'junior', 'semi_senior', 'senior', 'lider', 'sin_dato'];

    public function __construct(private ?OpenAiClient $ai = null) {}

    /**
     * @return array{titles: array<string, string>, generic: int, generic_offers: list<int>, offers: int, assigned: int, in_flight: int}
     *         titles: title_key => título (el primero que se ve) de lo pendiente
     */
    public function plan(?int $limit = null): array
    {
        $done = DB::table(RoleAssignments::TABLE)->where('source', 'ia')->pluck('title_key')->flip()->all();
        $inFlight = [];
        $batches = DB::table('job_role_batches')->whereIn('status', ['preparando', 'enviado'])->pluck('id');
        foreach (DB::table('job_role_batch_requests')->whereIn('batch_id', $batches)->pluck('items') as $json) {
            foreach (json_decode($json, true) as [$key]) {
                $inFlight[$key] = true;
            }
        }

        TiTitles::usesStaging();
        $titles = [];
        $generic = [];
        $genericOffers = [];
        $dup = \Illuminate\Support\Facades\Schema::hasColumn('job_offers', 'duplicate_of_id') ? 'duplicate_of_id' : 'NULL AS duplicate_of_id';
        $offers = 0;
        $pdo = DB::connection()->getPdo();
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $st = $pdo->query("SELECT id, title, title_key, ti_status, {$dup} FROM job_offers WHERE ti_status NOT IN ('no_ti', 'dudosa') ORDER BY id");
            while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                $key = TiTitles::key($r['title_key'], $r['title']);
                if ($key === '' || ! TiTitles::isTi((int) $r['id'], $r['ti_status'], $key)) {
                    continue;
                }
                $offers++;
                if (isset($done[$key]) || isset($inFlight[$key]) || isset($titles[$key])) {
                    continue;
                }
                if (isset($generic[$key]) || TitleKey::isGeneric((string) $r['title'])) {
                    $generic[$key] = true;
                    if ($r['duplicate_of_id'] === null) {
                        $genericOffers[] = (int) $r['id'];
                    }
                    continue;
                }
                // Sin el texto entre paréntesis o corchetes: la clave lo ignora y el rol vale para todas sus variantes
                // (si se enviara "Software Engineer (MATLAB/Simulink)", "Software Engineer" heredaría ese rol).
                $base = preg_replace(['/\([^()]*\)|\[[^\]]*\]/u', '/\s+/u'], [' ', ' '], mb_substr((string) $r['title'], 0, 300));
                $titles[$key] = trim($base) !== '' ? trim($base) : trim(preg_replace('/\s+/u', ' ', mb_substr((string) $r['title'], 0, 300)));
            }
            $st->closeCursor();
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }
        if ($limit !== null) {
            $titles = array_slice($titles, 0, $limit, true);
        }

        return ['titles' => $titles, 'generic' => count($generic), 'generic_offers' => $genericOffers, 'offers' => $offers, 'assigned' => count($done), 'in_flight' => count($inFlight)];
    }

    /** Costo estimado del plan (mismo cálculo que AssignmentEstimate). */
    public function estimate(int $titles): array
    {
        $prompt = RolePrompt::build();
        $requests = (int) ceil($titles / self::TITLES_PER_REQUEST);
        $in = $requests * Cost::tokens($prompt['system']) + $titles * AssignmentEstimate::IN_TOKENS_PER_TITLE;
        $out = $titles * AssignmentEstimate::OUT_TOKENS_PER_TITLE;

        return ['titulos' => $titles, 'peticiones' => $requests, 'tokens_entrada' => $in, 'tokens_salida' => $out,
            'usd' => round(Cost::usd(self::MODEL, $in, 0, $out, true), 2)];
    }

    /**
     * Envía lo pendiente en lotes de hasta $maxRequests peticiones, con un tope de lotes en curso.
     *
     * $catalogInReview: envío autorizado expresamente con el catálogo aún en revisión (2026-12-02). Los resultados se
     * guardan con origen "ia" y la página los usa (RoleAssignments::scope()) con un aviso de catálogo en revisión.
     * Si después cambia un rol, se reasignan solo sus títulos.
     */
    public function submit(array $titles, int $maxRequests, int $maxInFlight, bool $catalogInReview = false): array
    {
        if (! $catalogInReview && ! RoleAssignments::catalogApproved()) {
            throw new RuntimeException('El catálogo de roles no está aprobado: primero la revisión del área usuaria.');
        }
        $prompt = RolePrompt::build();
        $hash = sha1($prompt['system']);
        $requests = array_chunk($titles, self::TITLES_PER_REQUEST, true);
        $out = [];
        foreach (array_chunk($requests, $maxRequests) as $group) {
            if (DB::table('job_role_batches')->where('status', 'enviado')->count() >= $maxInFlight) {
                $out[] = ['detenido' => "{$maxInFlight} lotes en curso; el resto se envía en el siguiente --submit"];
                break;
            }
            $out[] = $this->create($group, $prompt, $hash);
        }

        return $out;
    }

    private function create(array $group, array $prompt, string $hash): array
    {
        $items = array_sum(array_map('count', $group));
        $bid = DB::table('job_role_batches')->insertGetId([
            'status' => 'preparando', 'requests' => count($group), 'items' => $items, 'model' => self::MODEL,
            'prompt_hash' => $hash, 'role_numbers' => json_encode($prompt['numbers']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $dir = storage_path('app/role_batches');
        @mkdir($dir, 0775, true);
        $path = "{$dir}/{$bid}_input.jsonl";
        $fh = fopen($path, 'w');
        $rows = [];
        foreach ($group as $n => $chunk) {
            $custom = "r{$bid}-" . ($n + 1);
            $list = [];
            $lines = [];
            foreach ($chunk as $key => $title) {
                $lines[] = count($list) . '. ' . $title;
                $list[] = [$key, $title];
            }
            fwrite($fh, json_encode(['custom_id' => $custom, 'method' => 'POST', 'url' => '/v1/chat/completions',
                'body' => OpenAiClient::body(self::MODEL, $prompt['system'], implode("\n", $lines))], JSON_UNESCAPED_UNICODE) . "\n");
            $rows[] = ['batch_id' => $bid, 'custom_id' => $custom, 'items' => json_encode($list, JSON_UNESCAPED_UNICODE)];
        }
        fclose($fh);
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('job_role_batch_requests')->insert($chunk);
        }
        try {
            $fileId = $this->ai()->uploadBatchFile($path);
            $b = $this->ai()->createBatch($fileId, ['observatorio' => "job_role_batches.{$bid}"]);
            DB::table('job_role_batches')->where('id', $bid)->update([
                'status' => 'enviado', 'provider_status' => $b['status'] ?? null, 'provider_batch_id' => $b['id'] ?? null,
                'input_file_id' => $fileId, 'submitted_at' => now(), 'updated_at' => now(),
            ]);

            return ['lote' => $bid, 'peticiones' => count($group), 'titulos' => $items];
        } catch (\Throwable $e) {
            // Los títulos de un lote fallido vuelven a quedar pendientes (plan() solo excluye los lotes en curso)
            DB::table('job_role_batches')->where('id', $bid)->update(['status' => 'fallido', 'error' => mb_substr($e->getMessage(), 0, 2000), 'updated_at' => now()]);

            return ['lote' => $bid, 'error' => $e->getMessage()];
        }
    }

    /** Consulta los lotes enviados y guarda los terminados. */
    public function collect(): array
    {
        $out = [];
        foreach (DB::table('job_role_batches')->where('status', 'enviado')->orderBy('id')->get() as $row) {
            $b = $this->ai()->batch($row->provider_batch_id);
            $status = $b['status'] ?? 'desconocido';
            DB::table('job_role_batches')->where('id', $row->id)->update(['provider_status' => $status, 'updated_at' => now()]);
            if ($status === 'completed' && ! empty($b['output_file_id'])) {
                $path = storage_path("app/role_batches/{$row->id}_output.jsonl");
                $this->ai()->download($b['output_file_id'], $path);
                $out[$row->id] = $this->applyOutput($row, $path);
            } elseif (in_array($status, ['completed', 'failed', 'expired', 'cancelled'], true)) {
                $final = ['completed' => 'fallido', 'failed' => 'fallido', 'expired' => 'expirado', 'cancelled' => 'cancelado'][$status];
                DB::table('job_role_batches')->where('id', $row->id)->update(['status' => $final,
                    'error' => mb_substr(json_encode($b['errors'] ?? null, JSON_UNESCAPED_UNICODE), 0, 2000), 'updated_at' => now()]);
                $out[$row->id] = $final;
            } else {
                $out[$row->id] = $status;
            }
        }

        return $out;
    }

    /**
     * Guarda las respuestas de un lote (archivo de salida de la Batch API). Rol 0 o fuera del catálogo del lote =
     * sin rol (con el rol propuesto en other_role). Idempotente: reemplaza la asignación del título.
     */
    public function applyOutput(object $batch, string $path): array
    {
        $numbers = json_decode($batch->role_numbers, true);
        $requests = DB::table('job_role_batch_requests')->where('batch_id', $batch->id)->pluck('items', 'custom_id')
            ->map(fn ($j) => json_decode($j, true))->all();
        $tokens = ['in' => 0, 'cached' => 0, 'out' => 0];
        $saved = 0;
        $errors = 0;
        $fh = fopen($path, 'r');
        while (($line = fgets($fh)) !== false) {
            $j = json_decode($line, true);
            $items = $requests[$j['custom_id'] ?? ''] ?? null;
            if ($items === null) {
                continue;
            }
            if ((int) data_get($j, 'response.status_code') !== 200) {
                $errors++;
                DB::table('job_role_batch_requests')->where('batch_id', $batch->id)->where('custom_id', $j['custom_id'])->update(['status' => 'error']);
                continue;
            }
            $res = OpenAiClient::parseCompletion(data_get($j, 'response.body', []));
            foreach (['in', 'cached', 'out'] as $k) {
                $tokens[$k] += $res[$k];
            }
            $rows = $this->rowsFor($res['rows'], $items, $numbers, $batch->model, $batch->id);
            DB::transaction(function () use ($rows, $batch, $j, &$saved) {
                self::upsert($rows);
                DB::table('job_role_batch_requests')->where('batch_id', $batch->id)->where('custom_id', $j['custom_id'])->update(['status' => 'aplicado']);
                $saved += count($rows);
            });
        }
        fclose($fh);
        $usd = Cost::usd($batch->model, $tokens['in'], $tokens['cached'], $tokens['out'], true);
        DB::table('job_role_batches')->where('id', $batch->id)->update([
            'status' => 'completado', 'applied' => $saved, 'tokens_in' => $tokens['in'], 'tokens_cached' => $tokens['cached'],
            'tokens_out' => $tokens['out'], 'cost_usd' => $usd, 'completed_at' => now(), 'updated_at' => now(),
        ]);

        return ['guardados' => $saved, 'peticiones_con_error' => $errors, 'usd' => round($usd, 4)];
    }

    /**
     * Títulos nuevos sin rol con llamadas directas (roles:classify, a diario en jobs:run-all). Mismo prompt y mismo
     * guardado que el histórico (origen "ia", sin lote). Una petición fallida deja sus títulos pendientes.
     *
     * @param  array<string, string>  $titles  title_key => título (plan())
     * @return array{titulos: int, guardados: int, peticiones: int, errores: int, in: int, cached: int, out: int, usd: float}
     */
    public function classifySync(array $titles): array
    {
        $prompt = RolePrompt::build();
        $out = ['titulos' => count($titles), 'guardados' => 0, 'peticiones' => 0, 'errores' => 0, 'in' => 0, 'cached' => 0, 'out' => 0, 'usd' => 0.0];
        foreach (array_chunk($titles, self::TITLES_PER_REQUEST, true) as $chunk) {
            $items = [];
            $lines = [];
            foreach ($chunk as $key => $title) {
                $lines[] = count($items) . '. ' . $title;
                $items[] = [$key, $title];
            }
            $out['peticiones']++;
            try {
                $res = $this->ai()->chat(self::MODEL, $prompt['system'], implode("\n", $lines));
            } catch (\Throwable $e) {
                $out['errores']++;
                continue;
            }
            foreach (['in', 'cached', 'out'] as $k) {
                $out[$k] += $res[$k];
            }
            $rows = $this->rowsFor($res['rows'], $items, $prompt['numbers'], self::MODEL, null);
            self::upsert($rows);
            $out['guardados'] += count($rows);
        }
        $out['usd'] = round(Cost::usd(self::MODEL, $out['in'], $out['cached'], $out['out'], false), 4);

        return $out;
    }

    /** Costo estimado con llamadas directas (sin el descuento de la Batch API). */
    public function estimateSync(int $titles): array
    {
        $e = $this->estimate($titles);
        $e['usd'] = round(Cost::usd(self::MODEL, $e['tokens_entrada'], 0, $e['tokens_salida'], false), 2);

        return $e;
    }

    /** Filas de job_role_title_assignments a partir de la respuesta ({"i","r","n","c","o"} por título). */
    public function rowsFor(array $resRows, array $items, array $numbers, string $model, ?int $batchId): array
    {
        $rows = [];
        foreach ($resRows as $x) {
            $i = $x['i'] ?? null;
            if (! is_numeric($i) || ! isset($items[(int) $i])) {
                continue;
            }
            [$key, $title] = $items[(int) $i];
            $number = (int) ($x['r'] ?? 0);
            $level = in_array($x['n'] ?? null, self::LEVELS, true) ? $x['n'] : 'sin_dato';
            $rows[] = [
                'title_key' => $key, 'title' => mb_substr($title, 0, 500), 'job_role_id' => $numbers[$number] ?? null,
                'level' => $level, 'confidence' => isset($x['c']) && is_numeric($x['c']) ? max(0, min(100, (int) $x['c'])) : null,
                'other_role' => ($numbers[$number] ?? null) === null && ! empty($x['o']) ? mb_substr((string) $x['o'], 0, 150) : null,
                'source' => 'ia', 'model' => $model, 'batch_id' => $batchId, 'assigned_at' => now(),
            ];
        }

        return $rows;
    }

    public static function upsert(array $rows): void
    {
        if ($rows) {
            DB::table(RoleAssignments::TABLE)->upsert($rows, ['title_key'],
                ['title', 'job_role_id', 'level', 'confidence', 'other_role', 'source', 'model', 'batch_id', 'assigned_at']);
        }
    }

    private function ai(): OpenAiClient
    {
        return $this->ai ??= app(OpenAiClient::class);
    }
}
