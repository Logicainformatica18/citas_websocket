<?php

namespace App\Support;

use App\Helpers\CountryNormalizer;

/**
 * Nombre único de un país al CONTAR (job_offers.country guarda "United Kingdom", "GB", "Schweiz/Suisse…"). No modifica
 * los datos: solo agrupa las grafías. Parte de CountryNormalizer (que usan las fuentes) y añade las que faltan.
 * Devuelve null si el valor no es UN país (remoto, mundial, una región o varios países).
 */
final class CountryNames
{
    private const EXTRA = [
        'méxico' => 'México', 'perú' => 'Perú', 'panama' => 'Panamá', 'panamá' => 'Panamá', 'costa rica' => 'Costa Rica',
        'república dominicana' => 'República Dominicana', 'puerto rico' => 'Puerto Rico', 'el salvador' => 'El Salvador',
        'trinidad and tobago' => 'Trinidad y Tobago', 'curaçao' => 'Curazao', 'belize' => 'Belice',
        'turks and caicos islands' => 'Islas Turcas y Caicos', 'u.s.' => 'Estados Unidos', 'in usa' => 'Estados Unidos',
        'eligible-us' => 'Estados Unidos', 'los angeles or' => 'Estados Unidos', 'ak' => 'Estados Unidos', 'wy' => 'Estados Unidos',
        'la' => 'Estados Unidos',
        'schweiz' => 'Suiza', 'schweiz/suisse/svizzera/svizra' => 'Suiza', 'schweiz / suisse / svizzera / svizra' => 'Suiza',
        'nederland' => 'Países Bajos', 'países bajos' => 'Países Bajos', 'ie' => 'Irlanda', 'ireland' => 'Irlanda',
        'at' => 'Austria', 'österreich' => 'Austria', 'norway' => 'Noruega', 'norge' => 'Noruega', 'sverige' => 'Suecia',
        'finland' => 'Finlandia', 'suomi / finland' => 'Finlandia', 'denmark' => 'Dinamarca', 'greece' => 'Grecia',
        'hungary' => 'Hungría', 'hungría' => 'Hungría', 'magyarország' => 'Hungría', 'romania' => 'Rumanía', 'rumania' => 'Rumanía',
        'rumanía' => 'Rumanía', 'българия' => 'Bulgaria', 'србија' => 'Serbia', 'slovensko' => 'Eslovaquia', 'slovakia' => 'Eslovaquia',
        'česko' => 'Chequia', 'czech republic' => 'Chequia', 'lithuania' => 'Lituania', 'lietuva' => 'Lituania', 'croatia' => 'Croacia',
        'estonia' => 'Estonia', 'ukraine' => 'Ucrania', 'russia' => 'Rusia', 'belarus' => 'Bielorrusia', 'moldova' => 'Moldavia',
        'cyprus' => 'Chipre', 'turkey' => 'Turquía', 'new zealand / aotearoa' => 'Nueva Zelanda', 'korea, south' => 'Corea del Sur',
        'united arab emirates' => 'Emiratos Árabes Unidos', 'emiratos árabes unidos' => 'Emiratos Árabes Unidos',
        'saudi arabia' => 'Arabia Saudita', 'malaysia' => 'Malasia', 'taiwan' => 'Taiwán', 'thailand' => 'Tailandia',
        'kazakhstan' => 'Kazajistán', 'uzbekistan' => 'Uzbekistán', 'pakistan' => 'Pakistán', 'bahrain' => 'Baréin',
        'kenya' => 'Kenia', 'الأراضي الفلسطينية' => 'Palestina', 'me' => null,
        'hk' => 'Hong Kong', 'hong kong' => 'Hong Kong', 'corea del sur' => 'Corea del Sur', 'wv' => 'Estados Unidos',
        'us home office' => 'Estados Unidos', 'پاکستان' => 'Pakistán', 'lëtzebuerg' => 'Luxemburgo', 'luxembourg' => 'Luxemburgo',
        'lebanon' => 'Líbano', 'saint vincent and the grenadines' => 'San Vicente y las Granadinas',
    ];

    private const NOT_A_COUNTRY = ['', 'remote', 'remoto', 'anywhere', 'worldwide', 'mundial', 'global', 'ww', 'desconocido', 'unknown',
        'latam', 'latinoamérica', 'latinoamerica', 'americas', 'north america', 'northern america', 'europe', 'europa', 'eu', 'emea',
        'áfrica', 'africa', 'asia', 'flexible', 'flexibility', 'home office', 'locations', ')'];

    public static function canonical(?string $country): ?string
    {
        $c = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $country)));
        if (array_key_exists($c, self::EXTRA)) {
            return self::EXTRA[$c];
        }
        // Varios países ("Canada, usa"), husos horarios ("CET +/- 3 hours") y listas de regiones ("Canada - latam")
        if (in_array($c, self::NOT_A_COUNTRY, true) || str_contains($c, ',') || preg_match('~[\d+]|latam|remote~u', $c)) {
            return null;
        }
        $name = CountryNormalizer::normalize($c);

        return mb_strtolower($name) === $c ? mb_convert_case($c, MB_CASE_TITLE) : $name;
    }
}
