<?php

namespace App\Services\Vera;

use App\Services\Indicators\Facts\GeoFacts;
use App\Services\Indicators\IndicatorScope;
use App\Services\JobRoles\ValidOffers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vistas que usa VERA en lugar de las tablas, con los filtros de los indicadores ya aplicados (ValidOffers los calcula en
 * indicators:refresh-all). Tienen las mismas columnas que la tabla, así que un SQL pasa de una a otra cambiando solo el nombre (VeraSql::useViews):
 *
 *   vera_job_offers                       ofertas válidas (valid_ti_offers), más year y semester ('2026-s2'); region con un solo nombre
 *   vera_language_job, technology, …      asociaciones de ofertas válidas con entidades activas, sin las excluidas
 *   vera_market_entities                  entidades activas
 *   vera_offer_roles                      oferta válida → rol del catálogo, nivel y carrera
 *
 * SQL SECURITY INVOKER: se ejecutan con los permisos de la aplicación, sin depender de quién las creó.
 */
final class VeraViews
{
    /** Tabla => vista que la reemplaza. */
    public const REPLACES = [
        'job_offers' => 'vera_job_offers',
        'language_job' => 'vera_language_job',
        'technology_job' => 'vera_technology_job',
        'certification_job' => 'vera_certification_job',
        'methodology_job' => 'vera_methodology_job',
        'market_entities' => 'vera_market_entities',
    ];

    /** Columnas internas que VERA no necesita. */
    private const HIDDEN = ['title_exclusion_id', 'ti_status', 'ti_origin', 'title_key', 'ti_result_id', 'ti_batch_id', 'duplicate_of_id'];

    /** @return list<string> */
    public static function names(): array
    {
        return [...array_values(self::REPLACES), 'vera_offer_roles'];
    }

    public static function create(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;   // pruebas con sqlite
        }
        foreach (self::definitions() as $name => $sql) {
            DB::statement("CREATE OR REPLACE SQL SECURITY INVOKER VIEW `{$name}` AS {$sql}");
        }
    }

    public static function drop(): void
    {
        foreach (self::names() as $name) {
            DB::statement("DROP VIEW IF EXISTS `{$name}`");
        }
    }

    /** @return array<string, string> */
    private static function definitions(): array
    {
        $valid = ValidOffers::TABLE;
        $columns = fn (string $table, string $alias, array $hidden = []) => implode(', ', array_map(
            fn ($c) => "{$alias}.`{$c}`", array_values(array_diff(Schema::getColumnListing($table), $hidden))));

        $views = ['vera_job_offers' => 'SELECT ' . $columns('job_offers', 'jo', [...self::HIDDEN, 'region'])
            . ', ' . GeoFacts::regionSql('jo.region') . ' COLLATE utf8mb4_unicode_ci AS region, YEAR(jo.published_at) AS year, v.semester'
            . " FROM job_offers jo JOIN {$valid} v ON v.job_offer_id = jo.id"];

        foreach (IndicatorScope::PIVOTS as $pivot => $type) {
            $views["vera_{$pivot}"] = "SELECT a.pivot_id AS id, a.catalog_id AS {$type}_id, a.market_entity_id, a.job_offer_id FROM "
                . ValidOffers::ASSOCIATIONS . " a WHERE a.entity_type = '{$type}'";
        }
        $views['vera_market_entities'] = 'SELECT ' . $columns('market_entities', 'me', ['inactive_reason', 'inactive_at'])
            . ' FROM market_entities me WHERE me.is_active = 1';
        if (Schema::hasTable('job_roles')) {
            $views['vera_offer_roles'] = "SELECT v.job_offer_id, r.id AS role_id, r.name AS role_name, r.family AS role_family, r.kind AS role_kind,
                v.level, r.career_id, c.name AS career_name
                FROM {$valid} v JOIN job_roles r ON r.id = v.job_role_id AND r.active = 1 LEFT JOIN careers c ON c.id = r.career_id";
        }

        return $views;
    }
}
