<?php

namespace App\Console\Commands\JobSources;

use App\Services\JobSources\JobSourceProbe;
use App\Services\JobSources\JobSourceRegistry;
use Illuminate\Console\Command;

/**
 * Prueba una fuente candidata de ofertas SIN escribir en la base.
 *
 *   php artisan jobs:test-source lever --query="developer" --limit=20 --show=3
 *   php artisan jobs:test-source --list
 */
class TestJobSourceCommand extends Command
{
    protected $signature = 'jobs:test-source
        {fuente? : Clave de la fuente (ver --list)}
        {--query=developer : Palabra de búsqueda}
        {--country= : Código de país ISO-2 (pe, mx, cl…), si la fuente lo admite}
        {--limit=20 : Máximo de ofertas a traer}
        {--show=3 : Ejemplos a mostrar}
        {--list : Lista las fuentes candidatas}';

    protected $description = 'Prueba una fuente de ofertas (conexión, campos, descripción completa, funciones y requisitos) sin guardar nada';

    public function handle(JobSourceProbe $probe): int
    {
        if ($this->option('list') || ! $this->argument('fuente')) {
            $this->table(['Clave', 'Fuente', 'Región', 'Acceso'], collect(JobSourceRegistry::all())
                ->map(fn ($s) => [$s->key(), $s->name(), $s->region(), $s->access()['type']])->values()->all());

            return self::SUCCESS;
        }

        $source = JobSourceRegistry::find($this->argument('fuente'));
        if (! $source) {
            $this->error('Fuente desconocida. Usa --list para ver las claves.');

            return self::FAILURE;
        }

        $country = $this->option('country') ?: null;
        $r = $probe->run($source, (string) $this->option('query'), $country, max(1, (int) $this->option('limit')));

        self::print($this, $r, max(0, (int) $this->option('show')));

        return self::SUCCESS;
    }

    /** Salida legible de una corrida (la usa también jobs:test-sources). */
    public static function print(Command $cmd, array $r, int $show): void
    {
        $cmd->newLine();
        $cmd->line("<options=bold>{$r['name']}</> · {$r['region']} · consulta «{$r['query']}»" . ($r['country'] ? " · país {$r['country']}" : ''));

        $conn = $r['connected'] ? '<info>conectó</info>' : '<error>no conectó</error>';
        $cmd->line("  Conexión: {$conn} · HTTP {$r['first_status']} · {$r['first_ms']} ms la primera petición · {$r['requests']} peticiones en {$r['seconds']} s"
            . ($r['blocked'] ? " · <error>bloqueo: {$r['blocked']}</error>" : '')
            . ' · códigos ' . json_encode($r['statuses']));
        if ($r['error']) {
            $cmd->line("  <error>Error: {$r['error']}</error>");
        }

        $cmd->line("  Ofertas: <options=bold>{$r['offers']}</> · TI por título (filtro de palabras clave actual): <options=bold>{$r['tech']}</>"
            . " · con palabra TI explícita: {$r['tech_strict']}");

        if ($r['offers'] > 0) {
            $cmd->table(array_values(JobSourceProbe::FIELDS), [array_map(fn ($p) => "{$p} %", array_values($r['fields_pct']))]);
            $cmd->line("  Descripción: largo promedio {$r['desc_avg']} caracteres · completa en {$r['full_pct']} % · modo: " . self::mode($r['description_mode']));
            $cmd->line("  Secciones: funciones {$r['functions_pct']} % (heurística estricta del importador: {$r['functions_strict_pct']} %) · requisitos {$r['requirements_pct']} % · ambas {$r['both_pct']} %");
        }

        $a = $r['access'];
        $cmd->line("  Acceso: {$a['type']} · key: {$a['key']}");
        $cmd->line("  Límites: {$a['limits']}");
        $cmd->line("  Paginación: {$a['pagination']} · docs: {$a['docs']}");
        foreach ($r['notes'] as $note) {
            $cmd->line("  · {$note}");
        }

        foreach (array_slice($r['samples'], 0, $show) as $i => $o) {
            $cmd->newLine();
            $cmd->line('  <comment>Ejemplo ' . ($i + 1) . ':</comment> ' . ($o['title'] ?? '—') . ' · ' . ($o['company'] ?? '—') . ' · ' . ($o['country'] ?? $o['location'] ?? '—'));
            $text = JobSourceProbe::plain($o['description'] ?? null);
            $cmd->line('  ' . ($text === null ? '(sin descripción)' : str_replace("\n", ' ⏎ ', mb_substr($text, 0, 400))));
        }
    }

    public static function mode(string $mode): string
    {
        return match ($mode) {
            'listing' => 'completa en el listado',
            'detail' => 'requiere entrar al detalle (la prueba ya lo hace)',
            'excerpt' => 'solo extracto',
            default => 'no disponible',
        };
    }
}
