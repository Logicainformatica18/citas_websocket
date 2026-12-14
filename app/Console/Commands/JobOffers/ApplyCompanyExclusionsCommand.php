<?php

namespace App\Console\Commands\JobOffers;

use App\Services\JobOffers\CompanyExclusionService;
use Illuminate\Console\Command;

/**
 * Aplica la exclusión por empresa (job_offer_company_exclusions): marca no_ti las ofertas de las empresas activas
 * (cursos o programas de formación publicados como oferta) y revierte las marcas que ya no corresponden. No borra.
 *
 *   php artisan job-offers:apply-company-exclusions --dry-run     cuenta, sin cambiar nada
 *   php artisan job-offers:apply-company-exclusions               aplica
 *   php artisan job-offers:apply-company-exclusions --suspects    recalcula también la lista de sospechosas
 *   php artisan job-offers:apply-company-exclusions --revert-all  quita todas las marcas (vuelve el estado anterior)
 *
 * Después: indicators:refresh-all (los indicadores ya ignoran las no_ti).
 */
class ApplyCompanyExclusionsCommand extends Command
{
    protected $signature = 'job-offers:apply-company-exclusions
        {--dry-run : Solo cuenta}
        {--suspects : Recalcula la lista de sospechosas (3 o más señales de curso) para revisión manual}
        {--revert-all : Revierte todas las marcas vigentes}';

    protected $description = 'Marca no_ti (sin borrar) las ofertas de las empresas excluidas: cursos presentados como oferta';

    public function handle(CompanyExclusionService $service): int
    {
        if (! CompanyExclusionService::ready()) {
            $this->error('Faltan las tablas: php artisan migrate --path=database/migrations/2026_12_14_000001_create_company_exclusions.php --force');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        CompanyExclusionService::forget();

        if ($this->option('revert-all')) {
            $r = $service->revertAll($dry);
            $this->info(($dry ? '[simulación] ' : '') . "Marcas revertidas: {$r['reverted']} (de ellas, {$r['kept_changed']} ya habían cambiado y conservan su estado actual).");

            return self::SUCCESS;
        }

        $r = $service->apply($dry);
        $this->table(['id', 'Empresa', 'Modo', 'Fuente', 'Activa', 'Coinciden', 'Ya marcadas', 'A marcar', 'Estado actual de las nuevas', 'Revertidas'],
            array_map(fn ($e) => [
                $e['id'], $e['company'], $e['mode'], $e['source'] ?? 'todas', $e['active'] ? 'sí' : 'no', $e['match'], $e['already'], $e['new'],
                implode(', ', array_map(fn ($k, $v) => "{$k} {$v}", array_keys($e['by_status']), $e['by_status'])) ?: '—', $e['reverted'],
            ], $r['exclusions']));
        $this->info(($dry ? '[simulación] ' : '') . "Ofertas marcadas no_ti: {$r['marked']} · marcas revertidas: {$r['reverted']}"
            . ($r['kept_changed'] ? " ({$r['kept_changed']} ya habían cambiado y conservan su estado)" : ''));
        if (! $dry && $r['marked'] + $r['reverted'] > 0) {
            $this->line('Siguiente paso: php artisan indicators:refresh-all');
        }

        if ($this->option('suspects')) {
            $s = CompanyExclusionService::computeSuspects();
            $this->info("Sospechosas: {$s['offers']} ofertas de " . count($s['companies']) . " empresas no excluidas ({$s['seconds']} s).");
            $this->table(['Empresa', 'Ofertas', 'Cuentan', 'Fuentes', 'Señales máx.', 'Título más frecuente'],
                array_map(fn ($c) => [$c['company'], $c['offers'], $c['counting'], implode(', ', $c['sources']), $c['max_score'], $c['titles'][0]['title'] ?? ''],
                    array_slice($s['companies'], 0, 20)));
        }

        return self::SUCCESS;
    }
}
