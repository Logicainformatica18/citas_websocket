<?php

namespace App\Console\Commands\AiClassification;

use App\Services\AiClassification\ModuleService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Carga un archivo de prompt (database/data/ai_prompts/…) como versión nueva en BORRADOR, igual que "Nueva versión"
 * del módulo Clasificación con IA. Idempotente: si ya existe una versión con el mismo texto (md5) no la duplica.
 * Sin --activate no cambia lo que usa la clasificación; para probarla: ai:prompt-test --draft=<id>.
 *
 *   php artisan ai:prompt-version offers database/data/ai_prompts/ofertas_v3_formacion.txt --note="…"
 *   php artisan ai:prompt-version offers --list
 */
class PromptVersionCommand extends Command
{
    protected $signature = 'ai:prompt-version
        {kind : offers | trends}
        {file? : archivo con el texto del prompt}
        {--note= : nota de la versión}
        {--model= : modelo (por defecto, el de la versión activa)}
        {--activate : activar la versión (la activa pasa a retirada)}
        {--list : solo lista las versiones}';

    protected $description = 'Carga un archivo de prompt como versión nueva (borrador) del módulo Clasificación con IA, sin duplicar';

    public function handle(ModuleService $module): int
    {
        $prompt = DB::table('ai_prompts')->where('kind', $this->argument('kind'))->first();
        if (! $prompt) {
            $this->error('Prompt desconocido: usa offers o trends');

            return self::FAILURE;
        }
        $versions = fn () => DB::table('ai_prompt_versions')->where('prompt_id', $prompt->id)->orderBy('version')
            ->get(['id', 'version', 'status', 'model', 'note', 'body', 'created_at']);

        if ($this->option('list') || ! $this->argument('file')) {
            $this->table(['id', 'Versión', 'Estado', 'Modelo', 'md5', 'Nota'], $versions()->map(fn ($v) => [
                $v->id, $v->version, $v->status, $v->model, substr(md5($v->body), 0, 8), mb_strimwidth((string) $v->note, 0, 70, '…'),
            ])->all());

            return self::SUCCESS;
        }

        $file = $this->argument('file');
        if (! is_file($file)) {
            $file = base_path($file);
        }
        if (! is_file($file)) {
            $this->error("No existe el archivo {$this->argument('file')}");

            return self::FAILURE;
        }
        $body = (string) file_get_contents($file);
        $md5 = md5($body);
        $existing = $versions()->first(fn ($v) => md5($v->body) === $md5);
        if ($existing) {
            $id = (int) $existing->id;
            $this->info("Ya existe: versión {$existing->version} (id {$id}, {$existing->status}). No se duplica.");
        } else {
            $active = DB::table('ai_prompt_versions')->where('id', $prompt->active_version_id)->first();
            $model = $this->option('model') ?: ($active->model ?? 'gpt-4.1-mini');
            $note = $this->option('note') ?: ('Archivo ' . basename($file));
            $id = $module->createVersion($prompt->kind, $body, $model, mb_substr($note, 0, 500), 'consola: ai:prompt-version');
            $v = DB::table('ai_prompt_versions')->where('id', $id)->first();
            $this->info("Cargada como versión {$v->version} (id {$id}), en borrador. Probar: php artisan ai:prompt-test --draft={$id}");
        }

        if ($this->option('activate')) {
            $module->activate($id, 'consola: ai:prompt-version');
            $this->info("Versión id {$id} activada.");
        }

        return self::SUCCESS;
    }
}
