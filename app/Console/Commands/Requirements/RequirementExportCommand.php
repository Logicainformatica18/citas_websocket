<?php

namespace App\Console\Commands\Requirements;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exporta las extracciones de requisitos y funciones (job_offer_extractions) a un JSON por líneas (gzip) para llevarlas
 * a otro entorno con requirements:import-extractions, como roles:export-assignments.
 *
 * La oferta no va por id (los ids difieren entre entornos) sino por una clave estable: url (única en job_offers) y,
 * de respaldo, fuente + external_id. El rol va por slug. Las frases (job_offer_requirements) no se exportan: se
 * reconstruyen del payload al importar, igual que al extraer.
 *
 * Primera línea: cabecera {generado, filas, versiones}; luego una extracción por línea.
 *
 *   php artisan requirements:export-extractions                         → storage/app/requirements/extracciones_<fecha>.jsonl.gz
 *   php artisan requirements:export-extractions --prompt-version=v2.2 --origin=historico --file=/ruta/archivo.jsonl.gz
 */
class RequirementExportCommand extends Command
{
    protected $signature = 'requirements:export-extractions
        {--prompt-version= : solo esta versión del prompt (por defecto, todas)}
        {--origin=* : solo estos orígenes (muestra, historico, diario, reutilizada)}
        {--file= : ruta del archivo (.jsonl.gz)}';

    protected $description = 'Requisitos y funciones: exporta las extracciones por oferta (clave url / fuente + id externo) para importarlas en otro entorno';

    public function handle(): int
    {
        if (! Schema::hasTable('job_offer_extractions')) {
            $this->error('No existe job_offer_extractions en este entorno.');

            return self::FAILURE;
        }
        $file = $this->option('file') ?: storage_path('app/requirements/extracciones_' . now()->format('Ymd_His') . '.jsonl.gz');
        @mkdir(dirname($file), 0775, true);
        $slugs = DB::table('job_roles')->pluck('slug', 'id')->all();

        $q = DB::table('job_offer_extractions as e')->join('job_offers as o', 'o.id', '=', 'e.job_offer_id');
        if ($v = $this->option('prompt-version')) {
            $q->where('e.prompt_version', $v);
        }
        if ($origins = array_filter((array) $this->option('origin'))) {
            $q->whereIn('e.origin', $origins);
        }
        $total = (clone $q)->count();
        $versions = (clone $q)->selectRaw('e.prompt_version, count(*) n')->groupBy('e.prompt_version')->pluck('n', 'prompt_version')->all();
        $q->select('e.*', 'o.source', 'o.external_id', 'o.url');

        $gz = gzopen($file, 'wb6');
        gzwrite($gz, json_encode(['generado' => now()->toDateTimeString(), 'filas' => $total, 'versiones' => $versions]) . "\n");
        $n = 0;
        foreach ($q->orderBy('e.job_offer_id')->lazyById(1000, 'e.job_offer_id', 'job_offer_id') as $r) {
            gzwrite($gz, json_encode([
                'ref' => ['source' => $r->source, 'external_id' => $r->external_id, 'url' => $r->url],
                'text_hash' => $r->text_hash,
                'rol' => $r->role_id ? ($slugs[$r->role_id] ?? null) : null,
                'text_chars' => (int) $r->text_chars,
                'payload' => json_decode($r->payload, true),
                'origin' => $r->origin,
                'model' => $r->model,
                'prompt_version' => $r->prompt_version,
            ], JSON_UNESCAPED_UNICODE) . "\n");
            $n++;
        }
        gzclose($gz);
        $this->info(sprintf('%d extracciones %s → %s (%.1f MB)', $n, json_encode($versions), $file, filesize($file) / 1048576));

        return self::SUCCESS;
    }
}
