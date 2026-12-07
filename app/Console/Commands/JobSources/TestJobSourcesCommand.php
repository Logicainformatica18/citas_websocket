<?php

namespace App\Console\Commands\JobSources;

use App\Services\JobSources\JobSourceProbe;
use App\Services\JobSources\JobSourceRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Prueba todas las fuentes candidatas sin escribir en la base y deja el resumen en
 * docs/produccion/fuentes/prueba_fuentes.md (y el detalle en storage/app/job-sources/prueba.json).
 *
 *   php artisan jobs:test-sources --all
 *   php artisan jobs:test-sources --only=lever,ashby --query=python
 */
class TestJobSourcesCommand extends Command
{
    protected $signature = 'jobs:test-sources
        {--all : Prueba todas las fuentes candidatas}
        {--only= : Claves separadas por coma}
        {--query=developer : Palabra de búsqueda}
        {--country= : Código de país ISO-2, si la fuente lo admite}
        {--limit=20 : Máximo de ofertas por fuente}
        {--show=0 : Ejemplos a mostrar en consola por fuente}
        {--out=docs/produccion/fuentes/prueba_fuentes.md : Archivo del resumen}';

    protected $description = 'Prueba todas las fuentes de ofertas candidatas y escribe la tabla resumen (sin guardar ofertas)';

    public function handle(JobSourceProbe $probe): int
    {
        $sources = JobSourceRegistry::all();
        if ($only = $this->option('only')) {
            $sources = array_intersect_key($sources, array_flip(array_map('trim', explode(',', strtolower($only)))));
        } elseif (! $this->option('all')) {
            $this->error('Indica --all o --only=clave1,clave2');

            return self::FAILURE;
        }

        $results = [];
        foreach ($sources as $source) {
            $this->line(str_repeat('─', 70));
            $r = $probe->run($source, (string) $this->option('query'), $this->option('country') ?: null, max(1, (int) $this->option('limit')));
            TestJobSourceCommand::print($this, $r, (int) $this->option('show'));
            $results[] = $r;
        }

        $out = base_path($this->option('out'));
        File::ensureDirectoryExists(dirname($out));
        File::put($out, $this->markdown($results));
        File::ensureDirectoryExists(storage_path('app/job-sources'));
        File::put(storage_path('app/job-sources/prueba.json'), json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $this->newLine();
        $this->info('Resumen: ' . $this->option('out') . ' · detalle: storage/app/job-sources/prueba.json');

        return self::SUCCESS;
    }

    private function markdown(array $results): string
    {
        $q = $this->option('query');
        $c = $this->option('country') ?: '—';
        $md = "# Prueba de fuentes de ofertas laborales\n\n"
            . 'Generado por `php artisan jobs:test-sources` el ' . now()->format('Y-m-d H:i') . " (hora del servidor). No escribe en la base.\n\n"
            . "Consulta «{$q}», país {$c}, hasta {$this->option('limit')} ofertas por fuente. «TI» = título que pasa el filtro de palabras clave "
            . "actual (lista negra de `JobFilterTrait` + exclusiones por título activas), sin IA; entre paréntesis, los que además tienen una palabra TI "
            . 'explícita. «Completa» = el texto completo del aviso (no un extracto; se entra al detalle si hace falta). «Funciones» y «Requisitos» = '
            . 'la descripción tiene un encabezado de esa sección (o la fuente las trae en un campo propio); entre paréntesis, funciones con la '
            . "heurística estricta que usa hoy el importador (`FunctionsSection`).\n\n"
            . "| Fuente | Región | Acceso | HTTP / bloqueo | Ofertas | TI | Desc. completa | Largo prom. | Funciones | Requisitos | Ambas | Key |\n"
            . "|---|---|---|---|---|---|---|---|---|---|---|---|\n";

        foreach ($results as $r) {
            $http = $r['first_status'] . ($r['blocked'] ? " · {$r['blocked']}" : '') . " · {$r['first_ms']} ms";
            $md .= sprintf("| %s | %s | %s | %s | %d | %d (%d) | %d %% | %s | %d %% (%d %%) | %d %% | %d %% | %s |\n",
                $r['name'], $r['region'], $r['access']['type'], $http, $r['offers'], $r['tech'], $r['tech_strict'],
                $r['full_pct'], number_format($r['desc_avg']), $r['functions_pct'], $r['functions_strict_pct'], $r['requirements_pct'], $r['both_pct'],
                str_starts_with($r['access']['key'], 'No') ? 'No' : 'Sí / ver detalle');
        }

        $md .= "\n## Detalle por fuente\n";
        foreach ($results as $r) {
            $a = $r['access'];
            $md .= "\n### {$r['name']} (`{$r['key']}`)\n\n"
                . "- Acceso: {$a['type']} · key: {$a['key']}\n- Límites: {$a['limits']}\n- Paginación: {$a['pagination']}\n- Documentación: {$a['docs']}\n"
                . '- Descripción: ' . TestJobSourceCommand::mode($r['description_mode']) . "\n"
                . "- Peticiones: {$r['requests']} en {$r['seconds']} s, códigos " . json_encode($r['statuses']) . ($r['error'] ? " · error: {$r['error']}" : '') . "\n";
            if ($r['offers'] > 0) {
                $md .= '- Campos llenos: ' . collect(JobSourceProbe::FIELDS)->map(fn ($label, $f) => "{$label} {$r['fields_pct'][$f]} %")->implode(' · ') . "\n";
            }
            foreach ($r['notes'] as $note) {
                $md .= '- ' . str_replace('|', '/', $note) . "\n";
            }
            foreach (array_slice($r['samples'], 0, 3) as $i => $o) {
                $text = JobSourceProbe::plain($o['description'] ?? null);
                $md .= "\n> **Ejemplo " . ($i + 1) . ':** ' . str_replace('|', '/', ($o['title'] ?? '—') . ' · ' . ($o['company'] ?? '—') . ' · ' . ($o['country'] ?? $o['location'] ?? '—')) . "  \n> "
                    . ($text === null ? '_(sin descripción)_' : str_replace(["\n", '|'], [' ', '/'], mb_substr($text, 0, 400)) . (mb_strlen($text) > 400 ? '…' : '')) . "\n";
            }
        }

        return $md;
    }
}
