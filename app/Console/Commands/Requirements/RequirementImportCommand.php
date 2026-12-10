<?php

namespace App\Console\Commands\Requirements;

use App\Services\Requirements\RequirementExtractor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Importa el archivo de requirements:export-extractions. Idempotente: no hace nada con una oferta que ya tiene la
 * extracción de esa misma versión del prompt; si tiene una de otra versión, la archiva y la reemplaza (como al extraer).
 *
 * Cruce de la oferta, en este orden:
 *   1. url (única en job_offers, con índice);
 *   2. fuente + external_id (todas las fuentes lo tienen salvo Computrabajo, que va solo por url).
 * Sin coincidencia, la fila se omite y se cuenta por fuente (la oferta no existe en este entorno).
 *
 * El texto de la oferta puede ser distinto en este entorno (en local se recuperó texto de reed y de Computrabajo):
 * se informa cuántas tienen el mismo texto. Por defecto se importan igual (es la misma vacante y la extracción salió
 * del texto más completo); con --same-text solo se importan las de texto idéntico.
 * Rol por slug: si no existe aquí, queda sin rol (se informa).
 *
 *   php artisan requirements:import-extractions storage/app/requirements/extracciones_<fecha>.jsonl.gz --dry-run
 *   php artisan requirements:import-extractions storage/app/requirements/extracciones_<fecha>.jsonl.gz
 */
class RequirementImportCommand extends Command
{
    protected $signature = 'requirements:import-extractions
        {file : archivo .jsonl.gz de requirements:export-extractions}
        {--dry-run : solo cruza y cuenta}
        {--same-text : solo las ofertas cuyo texto es idéntico al del entorno de origen}
        {--chunk=500 : filas por bloque de cruce}';

    protected $description = 'Requisitos y funciones: importa extracciones por oferta (cruce por url y fuente + id externo)';

    public function handle(): int
    {
        if (! Schema::hasTable('job_offer_extractions')) {
            $this->error('Faltan las tablas: php artisan migrate --path=database/migrations/2026_12_09_000001_create_requirement_catalog_tables.php --force'
                . ' y --path=database/migrations/2026_12_09_000002_create_job_offer_extraction_tables.php --force');

            return self::FAILURE;
        }
        $file = (string) $this->argument('file');
        $gz = is_file($file) ? gzopen($file, 'rb') : false;
        if ($gz === false) {
            $this->error("No se pudo leer {$file}");

            return self::FAILURE;
        }
        $header = json_decode((string) gzgets($gz), true);
        $this->line('Archivo: ' . json_encode($header));

        $roles = DB::table('job_roles')->pluck('id', 'slug')->all();
        $dry = (bool) $this->option('dry-run');
        $size = max(1, (int) $this->option('chunk'));
        $s = ['filas' => 0, 'por_url' => 0, 'por_id_externo' => 0, 'sin_oferta' => 0, 'mismo_texto' => 0, 'texto_distinto' => 0,
            'rol_inexistente' => 0, 'ya_estaban' => 0, 'importadas' => 0, 'omitidas_por_texto' => 0];
        $missingBySource = [];
        $chunk = [];

        $flush = function () use (&$chunk, &$s, &$missingBySource, $roles, $dry) {
            if (! $chunk) {
                return;
            }
            $found = $this->match($chunk);
            $ids = array_values(array_filter(array_column($found, 'id')));
            $texts = DB::table('job_offers')->whereIn('id', $ids)->get(['id', 'description', 'requirements', 'functions'])->keyBy('id');
            $current = DB::table('job_offer_extractions')->whereIn('job_offer_id', $ids)->pluck('prompt_version', 'job_offer_id')->all();
            foreach ($chunk as $i => $r) {
                $m = $found[$i] ?? null;
                if ($m === null) {
                    $s['sin_oferta']++;
                    $src = $r['ref']['source'] ?? '?';
                    $missingBySource[$src] = ($missingBySource[$src] ?? 0) + 1;
                    continue;
                }
                $s[$m['via']]++;
                $o = $texts[$m['id']];
                $same = RequirementExtractor::textHash(RequirementExtractor::inputText($o->description, $o->requirements, $o->functions)) === $r['text_hash'];
                $s[$same ? 'mismo_texto' : 'texto_distinto']++;
                if (! $same && $this->option('same-text')) {
                    $s['omitidas_por_texto']++;
                    continue;
                }
                // Nunca se reemplaza una extracción de una versión igual o más nueva que la del archivo
                $have = $current[$m['id']] ?? null;
                if ($have !== null && version_compare(ltrim($have, 'v'), ltrim((string) $r['prompt_version'], 'v'), '>=')) {
                    $s['ya_estaban']++;
                    continue;
                }
                $roleId = $r['rol'] !== null ? ($roles[$r['rol']] ?? null) : null;
                if ($r['rol'] !== null && $roleId === null) {
                    $s['rol_inexistente']++;
                }
                if ($dry) {
                    continue;
                }
                $ok = RequirementExtractor::save($m['id'], $r['payload'],
                    ['text_hash' => $r['text_hash'], 'role_id' => $roleId, 'chars' => $r['text_chars'], 'model' => $r['model'], 'prompt_version' => $r['prompt_version']],
                    $r['origin']);
                $s[$ok ? 'importadas' : 'ya_estaban']++;
            }
            $chunk = [];
        };

        while (($line = gzgets($gz)) !== false) {
            if (trim($line) === '' || ! is_array($r = json_decode($line, true)) || ! isset($r['ref'], $r['payload'])) {
                continue;
            }
            $s['filas']++;
            $chunk[] = $r;
            if (count($chunk) >= $size) {
                $flush();
            }
        }
        $flush();
        gzclose($gz);

        $this->table(array_keys($s), [array_values($s)]);
        if ($missingBySource) {
            arsort($missingBySource);
            $this->line('Sin la oferta en este entorno, por fuente: ' . json_encode($missingBySource, JSON_UNESCAPED_UNICODE));
        }
        if ($dry) {
            $this->warn('dry-run: no se escribió nada.');
        }

        return self::SUCCESS;
    }

    /**
     * Cruza un bloque de filas con job_offers: primero por url, luego por fuente + external_id.
     *
     * @return array<int, array{id: int, via: string}> índice de la fila → oferta
     */
    private function match(array $chunk): array
    {
        $out = [];
        $urls = array_values(array_filter(array_map(fn ($r) => $r['ref']['url'] ?? null, $chunk)));
        $byUrl = $urls ? DB::table('job_offers')->whereIn('url', $urls)->pluck('id', 'url')->all() : [];
        $pending = [];
        foreach ($chunk as $i => $r) {
            $url = $r['ref']['url'] ?? null;
            if ($url !== null && isset($byUrl[$url])) {
                $out[$i] = ['id' => (int) $byUrl[$url], 'via' => 'por_url'];
            } elseif (($r['ref']['external_id'] ?? '') !== '' && ($r['ref']['source'] ?? '') !== '') {
                $pending[$r['ref']['source']][(string) $r['ref']['external_id']][] = $i;
            }
        }
        foreach ($pending as $source => $ids) {
            $rows = DB::table('job_offers')->where('source', $source)->whereIn('external_id', array_map('strval', array_keys($ids)))
                ->whereNull('duplicate_of_id')->orderBy('id')->get(['id', 'external_id']);
            foreach ($rows as $row) {
                foreach ($ids[(string) $row->external_id] ?? [] as $i) {
                    $out[$i] ??= ['id' => (int) $row->id, 'via' => 'por_id_externo'];
                }
            }
        }

        return $out;
    }
}
