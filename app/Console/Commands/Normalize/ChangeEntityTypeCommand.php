<?php

namespace App\Console\Commands\Normalize;

use App\Services\Indicators\IndicatorScope;
use App\Services\Matching\EntityTextMatcher;
use App\Services\Ranking\ExclusionSettings;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cambia el tipo de una entidad de mercado (market_entities.entity_type) SIN borrar nada. Idempotente.
 *
 *   1. Asegura su fila en el catálogo del tipo nuevo (languages, technologies, methodologies o certifications),
 *      que es lo que usan los scrapers y el pivote.
 *   2. Copia al pivote del tipo nuevo las asociaciones del pivote viejo que NO están excluidas
 *      (entity_association_exclusions vigente), con su fecha original: así entities:exclude-associations las vuelve
 *      a revisar con las reglas del tipo nuevo. Las filas del pivote viejo se quedan (dejan de contar, porque los
 *      indicadores filtran por tipo).
 *   3. Cambia entity_type (y category si era el nombre del tipo viejo) y desactiva (enabled = 0) la fila del
 *      catálogo viejo.
 *
 * Después: php artisan ranking:refresh-{languages,technologies,certifications}, cache:refresh-entities-active e
 * indicators:refresh-all.
 *
 * Decisiones 2026-12-02 (revisión de Hallazgos por rol): ISO 27001, CompTIA y SANS → certification; JSON y XML →
 * technology. Ver docs/produccion/nuevos_indicadores/02_tipos_de_entidad.md.
 */
class ChangeEntityTypeCommand extends Command
{
    protected $signature = 'entities:change-type
        {slug : market_entities.slug}
        {type : tipo nuevo: language, technology, methodology o certification}
        {--from= : tipo actual (si el slug existe en varios tipos)}
        {--dry-run : solo informa}';

    protected $description = 'Cambia el tipo de una entidad (sin borrar): catálogo, copia de asociaciones vigentes y entity_type';

    /** tipo => [pivote, catálogo, columna del catálogo en el pivote] */
    private const TYPES = [
        'language' => ['language_job', 'languages', 'language_id'],
        'technology' => ['technology_job', 'technologies', 'technology_id'],
        'methodology' => ['methodology_job', 'methodologies', 'methodology_id'],
        'certification' => ['certification_job', 'certifications', 'certification_id'],
    ];

    public function handle(): int
    {
        $slug = (string) $this->argument('slug');
        $to = (string) $this->argument('type');
        $dry = (bool) $this->option('dry-run');
        if (! isset(self::TYPES[$to])) {
            $this->error('Tipo inválido: ' . implode(', ', array_keys(self::TYPES)));

            return self::INVALID;
        }

        $q = DB::table('market_entities')->where('slug', $slug);
        $q = $this->option('from') ? $q->where('entity_type', $this->option('from')) : $q->where('entity_type', '<>', $to);
        $found = $q->get();
        if ($found->count() > 1) {
            $this->error("El slug {$slug} existe en varios tipos: indica --from=");

            return self::INVALID;
        }
        $entity = $found->first();
        if (! $entity) {
            $already = DB::table('market_entities')->where('slug', $slug)->where('entity_type', $to)->first();
            $this->line($already ? "{$slug}: ya es {$to} (id {$already->id}); nada que hacer." : "No existe {$slug}.");

            return $already ? self::SUCCESS : self::FAILURE;
        }
        $from = $entity->entity_type;
        if (! isset(self::TYPES[$from])) {
            $this->error("{$slug} es {$from}: solo se cambian lenguajes, tecnologías, metodologías y certificaciones.");

            return self::INVALID;
        }
        [$oldPivot, $oldCatalog] = self::TYPES[$from];
        [$newPivot, $newCatalog, $newFk] = self::TYPES[$to];

        $excluded = $this->excludedSql($oldPivot, 'p');
        $total = DB::table($oldPivot)->where('market_entity_id', $entity->id)->distinct()->count('job_offer_id');
        $valid = (int) DB::selectOne("SELECT COUNT(DISTINCT p.job_offer_id) AS n FROM {$oldPivot} p WHERE p.market_entity_id = ?{$excluded}", [$entity->id])->n;
        $this->line(sprintf('%s "%s" (id %d): %s → %s. Ofertas asociadas en %s: %d; vigentes (sin exclusión): %d.',
            $dry ? '[DRY-RUN]' : '', $entity->name, $entity->id, $from, $to, $oldPivot, $total, $valid));
        if ($dry) {
            return self::SUCCESS;
        }

        // 1. Catálogo del tipo nuevo
        $catalogId = DB::table($newCatalog)->where('market_entity_id', $entity->id)->value('id')
            ?? DB::table($newCatalog)->where('name', $entity->name)->value('id');
        if ($catalogId) {
            DB::table($newCatalog)->where('id', $catalogId)->whereNull('market_entity_id')->update(['market_entity_id' => $entity->id]);
        } else {
            $catalogId = DB::table($newCatalog)->insertGetId(['name' => $entity->name, 'enabled' => 1, 'market_entity_id' => $entity->id,
                'created_at' => now(), 'updated_at' => now()]);
        }

        // 2. Copia de las asociaciones vigentes, por bloques de ofertas (reintento ante deadlock)
        $copied = 0;
        $offers = DB::select("SELECT DISTINCT p.job_offer_id AS id FROM {$oldPivot} p WHERE p.market_entity_id = ?{$excluded} ORDER BY 1", [$entity->id]);
        foreach (array_chunk(array_map(fn ($r) => (int) $r->id, $offers), 1000) as $chunk) {
            $in = implode(',', $chunk);
            $copied += $this->retry(fn () => DB::affectingStatement(
                "INSERT INTO {$newPivot} ({$newFk}, market_entity_id, job_offer_id, created_at, updated_at)
                 SELECT ?, ?, p.job_offer_id, MIN(p.created_at), MIN(p.updated_at) FROM {$oldPivot} p
                  WHERE p.market_entity_id = ? AND p.job_offer_id IN ({$in})
                    AND NOT EXISTS (SELECT 1 FROM {$newPivot} n WHERE n.job_offer_id = p.job_offer_id AND n.{$newFk} = ?)
                  GROUP BY p.job_offer_id", [$catalogId, $entity->id, $entity->id, $catalogId]));
        }

        // 3. Tipo, categoría y catálogo viejo
        DB::table('market_entities')->where('id', $entity->id)->update([
            'entity_type' => $to,
            'category' => in_array($entity->category, [$from, $from . 's'], true) ? null : $entity->category,
            'updated_at' => now(),
        ]);
        DB::table($oldCatalog)->where('market_entity_id', $entity->id)->update(['enabled' => 0, 'updated_at' => now()]);

        EntityTextMatcher::flush();
        IndicatorScope::bumpCacheVersion();
        $this->info("Listo: catálogo {$newCatalog}.id {$catalogId}; {$copied} asociaciones copiadas a {$newPivot}; {$oldCatalog} desactivado.");

        return self::SUCCESS;
    }

    /** " AND NOT EXISTS (exclusión vigente)" si la tabla de exclusiones existe. */
    private function excludedSql(string $pivot, string $alias): string
    {
        $table = ExclusionSettings::TABLE;
        if (! Schema::hasTable($table)) {
            return '';
        }

        return " AND NOT EXISTS (SELECT 1 FROM `{$table}` x WHERE x.pivot_table = '{$pivot}'"
            . " AND x.job_offer_id = {$alias}.job_offer_id AND x.market_entity_id = {$alias}.market_entity_id AND x.vigente = 1)";
    }

    private function retry(callable $fn, int $tries = 5): int
    {
        for ($i = 1; ; $i++) {
            try {
                return (int) $fn();
            } catch (QueryException $e) {
                if ($i >= $tries || ! in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true)) {   // lock wait / deadlock
                    throw $e;
                }
                usleep(200000 * $i);
            }
        }
    }
}
