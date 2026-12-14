<?php

namespace App\Console\Commands\AiClassification;

use App\Services\AiClassification\PromptTester;
use App\Services\AiClassification\RunLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ejecuta a mano las pruebas de versión pendientes (o una por id). ai:classify también las ejecuta.
 *
 * Con --draft crea y ejecuta una prueba nueva del borrador contra la versión activa (o --base):
 *   php artisan ai:prompt-test --draft=5 --offers=101,102,103            ofertas elegidas (en ese orden)
 *   php artisan ai:prompt-test --draft=5 --offers=101,102 --with-description   manda también la descripción
 *   php artisan ai:prompt-test --draft=5 --sample=50                     muestra al azar (como el módulo)
 */
class PromptTestCommand extends Command
{
    protected $signature = 'ai:prompt-test {id? : id de la prueba (por defecto, todas las pendientes)}
        {--draft= : id de la versión borrador: crea una prueba nueva y la ejecuta}
        {--base= : id de la versión de comparación (por defecto, la activa)}
        {--offers= : ids de ofertas separados por coma (en vez de una muestra al azar)}
        {--with-description : manda la descripción también en los títulos específicos}
        {--sample=50 : tamaño de la muestra al azar}
        {--details : muestra la respuesta de cada versión por elemento}';

    protected $description = 'Ejecuta las pruebas de versión de prompt registradas en el módulo Clasificación con IA';

    public function handle(PromptTester $tester): int
    {
        if ($this->option('draft')) {
            $id = $this->create();
            if ($id === null) {
                return self::FAILURE;
            }
            $tests = DB::table('ai_prompt_tests')->where('id', $id)->get();
        } else {
            $q = DB::table('ai_prompt_tests')->orderBy('id');
            $tests = $this->argument('id') ? $q->where('id', (int) $this->argument('id'))->get() : $q->where('status', 'pendiente')->get();
        }
        if ($tests->isEmpty()) {
            $this->info('No hay pruebas pendientes.');

            return self::SUCCESS;
        }
        $run = new RunLog('ai:prompt-test', null, ['id' => $this->argument('id'), 'draft' => $this->option('draft')], false);
        foreach ($tests as $test) {
            $this->line("Prueba #{$test->id} ({$test->kind}, {$test->sample_size} elementos)…");
            $tester->run($test, $run);
            $t = DB::table('ai_prompt_tests')->where('id', $test->id)->first();
            $this->info("  {$t->status}: concordancia " . ($t->agreement ?? '-') . " %, costo {$t->cost_usd} USD" . ($t->error ? " — {$t->error}" : ''));
            if ($this->option('details') && $t->status === 'terminada') {
                $items = json_decode((string) $t->result, true)['items'] ?? [];
                $this->table(['id', 'Título', 'Empresa', 'Vigente', 'Borrador', 'Motivo del borrador'], array_map(fn ($i) => [
                    $i['id'], mb_strimwidth((string) $i['title'], 0, 55, '…'), mb_strimwidth((string) $i['company'], 0, 26, '…'),
                    ($i['base']['c'] ?? '-') . ' / ' . ($i['base']['cat'] ?? ''), ($i['draft']['c'] ?? '-') . ' / ' . ($i['draft']['cat'] ?? ''),
                    mb_strimwidth((string) ($i['draft']['m'] ?? ''), 0, 60, '…'),
                ], $items));
            }
        }
        $run->finish();

        return self::SUCCESS;
    }

    private function create(): ?int
    {
        $draft = DB::table('ai_prompt_versions as v')->join('ai_prompts as p', 'p.id', '=', 'v.prompt_id')
            ->where('v.id', (int) $this->option('draft'))->first(['v.id', 'p.kind', 'p.active_version_id']);
        if (! $draft) {
            $this->error('No existe la versión ' . $this->option('draft'));

            return null;
        }
        $base = (int) ($this->option('base') ?: $draft->active_version_id);
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $this->option('offers')))));
        if ($ids !== [] && $draft->kind !== 'offers') {
            $this->error('--offers solo aplica al prompt de ofertas');

            return null;
        }

        return DB::table('ai_prompt_tests')->insertGetId([
            'kind' => $draft->kind, 'draft_version_id' => $draft->id, 'base_version_id' => $base,
            'sample_size' => $ids !== [] ? count($ids) : max(1, (int) $this->option('sample')), 'status' => 'pendiente',
            'result' => $ids !== [] ? json_encode(['offer_ids' => $ids, 'with_description' => (bool) $this->option('with-description')]) : null,
            'created_by' => 'consola: ai:prompt-test', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
