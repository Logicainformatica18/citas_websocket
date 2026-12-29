<?php

namespace App\Services\JobRoles;

use App\Services\Indicators\IndicatorScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ofertas TI válidas (valid_ti_offers), con su rol y nivel: FUENTE ÚNICA de las tarjetas del dashboard y de las vistas
 * de VERA. Mismo criterio que Hallazgos por rol (TiTitles + RoleAssignments): ti_status = ti (las dudosas y las que
 * faltan clasificar no cuentan), sin duplicate_of_id. Los cursos de academias quedan fuera porque
 * job-offers:apply-company-exclusions los marca no_ti.
 *
 * Se recalcula en indicators:refresh-all (paso "ofertas_validas", el primero), por tramos de ids.
 */
final class ValidOffers
{
    public const TABLE = 'valid_ti_offers';

    /** Asociaciones oferta–entidad de las ofertas válidas, con los filtros de IndicatorScope (activas, sin excluidas). */
    public const ASSOCIATIONS = 'valid_ti_associations';

    private const CHUNK = 20000;

    public static function available(): bool
    {
        return Schema::hasTable(self::TABLE) && DB::table(self::TABLE)->exists();
    }

    public static function refresh(): array
    {
        $limit = (int) ini_get('memory_limit');   // como RoleFacts: mapas de títulos y roles en memoria
        if ($limit > 0 && $limit < 512 && stripos((string) ini_get('memory_limit'), 'G') === false) {
            ini_set('memory_limit', '512M');
        }
        $map = RoleAssignments::available() ? RoleAssignments::map() : [];
        TiTitles::usesStaging();
        $max = (int) DB::table('job_offers')->max('id');
        $valid = $withRole = $associations = 0;
        for ($from = 1; $from <= $max; $from += self::CHUNK) {
            $to = $from + self::CHUNK - 1;
            $rows = [];
            $offers = DB::table('job_offers')->whereBetween('id', [$from, $to])->whereNull('duplicate_of_id')
                ->whereNotIn('ti_status', ['no_ti', 'dudosa'])->get(['id', 'title', 'title_key', 'ti_status', 'published_at']);
            foreach ($offers as $o) {
                $key = TiTitles::key($o->title_key, $o->title);
                if (! TiTitles::isTi((int) $o->id, $o->ti_status, $key)) {
                    continue;
                }
                $role = RoleAssignments::match($map, $key, $o->title, (int) $o->id);
                $rows[] = ['job_offer_id' => (int) $o->id, 'job_role_id' => $role[0] ?? null, 'level' => $role[1] ?? null,
                    'semester' => $o->published_at ? substr($o->published_at, 0, 4) . ((int) substr($o->published_at, 5, 2) <= 6 ? '-s1' : '-s2') : null];
                $withRole += $role === null ? 0 : 1;
            }
            $valid += count($rows);
            DB::transaction(function () use ($from, $to, $rows, &$associations) {
                DB::table(self::TABLE)->whereBetween('job_offer_id', [$from, $to])->delete();
                foreach (array_chunk($rows, 2000) as $part) {
                    DB::table(self::TABLE)->insert($part);
                }
                DB::table(self::ASSOCIATIONS)->whereBetween('job_offer_id', [$from, $to])->delete();
                foreach (IndicatorScope::PIVOTS as $pivot => $type) {
                    $associations += DB::affectingStatement('INSERT INTO ' . self::ASSOCIATIONS . " (entity_type, pivot_id, job_offer_id, market_entity_id, catalog_id)
                        SELECT '{$type}', p.id, p.job_offer_id, p.market_entity_id, p.{$type}_id
                        FROM {$pivot} p JOIN " . self::TABLE . ' v ON v.job_offer_id = p.job_offer_id
                        WHERE p.job_offer_id BETWEEN ? AND ?' . IndicatorScope::associationsSql($pivot, 'p'), [$from, $to]);
                }
            });
        }
        DB::table(self::TABLE)->where('job_offer_id', '>', $max)->delete();
        DB::table(self::ASSOCIATIONS)->where('job_offer_id', '>', $max)->delete();

        return ['validas' => $valid, 'con_rol' => $withRole, 'asociaciones' => $associations];
    }
}
