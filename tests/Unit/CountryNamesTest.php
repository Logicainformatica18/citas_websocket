<?php

namespace Tests\Unit;

use App\Support\CountryNames;
use PHPUnit\Framework\TestCase;

class CountryNamesTest extends TestCase
{
    public function test_agrupa_las_grafias_de_un_pais(): void
    {
        foreach (['Peru', 'Perú', 'PE', ' perú '] as $c) {
            $this->assertSame('Perú', CountryNames::canonical($c));
        }
        foreach (['United Kingdom', 'GB', 'uk'] as $c) {
            $this->assertSame('Reino Unido', CountryNames::canonical($c));
        }
        foreach (['SCHWEIZ', 'Schweiz / Suisse / Svizzera / Svizra', 'ch', 'Suiza'] as $c) {
            $this->assertSame('Suiza', CountryNames::canonical($c));
        }
        $this->assertSame('Sierra Leone', CountryNames::canonical('Sierra Leone'));
        $this->assertSame('Países Bajos', CountryNames::canonical('Países Bajos'));
    }

    public function test_lo_que_no_es_un_pais_no_cuenta(): void
    {
        foreach ([null, '', 'Remote', 'Mundial', 'Latinoamérica', 'Latam,  canada,  usa', 'Cet +/- 3 hours', 'Canada - latam', ')', 'Desconocido'] as $c) {
            $this->assertNull(CountryNames::canonical($c), (string) $c);
        }
    }
}
