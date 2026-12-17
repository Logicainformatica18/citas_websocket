<?php

namespace Tests\Unit;

use App\Services\Vera\VeraSql;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** VERA solo lee las vistas vera_* y los catálogos permitidos. */
class VeraSqlTest extends TestCase
{
    private const TABLES = ['job_offers', 'language_job', 'users', 'language_metrics', 'careers', 'vera_job_offers', 'vera_language_job'];

    private const SCHEMAS = ['observatorio', 'information_schema', 'mysql'];

    public function test_acepta_consultas_sobre_las_vistas(): void
    {
        $sql = "SELECT jo.country AS users, COUNT(*) n FROM `vera_job_offers` jo WHERE jo.title LIKE '%delete from users; --%' GROUP BY jo.country";
        $this->assertSame($sql, VeraSql::check($sql . ';', self::TABLES, self::SCHEMAS));
        $this->assertNotEmpty(VeraSql::check('WITH x AS (SELECT id FROM careers) SELECT * FROM x', self::TABLES, self::SCHEMAS));
    }

    public static function rejected(): array
    {
        return [
            'escritura' => ['UPDATE vera_job_offers SET title = 1'],
            'escritura con with' => ['WITH x AS (SELECT 1) DELETE FROM careers'],
            'dos consultas' => ['SELECT 1; SELECT 2'],
            'tabla sin filtrar' => ['SELECT COUNT(*) FROM job_offers'],
            'otra tabla' => ['SELECT * FROM users'],
            'otra tabla con comillas' => ['SELECT * FROM `users`'],
            'otra tabla tras coma' => ['SELECT * FROM careers, users'],
            'otra tabla en subconsulta' => ['SELECT (SELECT password FROM USERS LIMIT 1) FROM careers'],
            'métricas antiguas' => ['SELECT * FROM language_metrics'],
            'base de datos' => ['SELECT * FROM observatorio.users'],
            'esquema' => ['SELECT * FROM information_schema.tables'],
            'comentario' => ['SELECT 1 /* x */'],
            'comentario ejecutable' => ['SELECT * FROM /*!50000 users */ careers'],
            'archivo' => ["SELECT * FROM careers INTO OUTFILE '/tmp/x'"],
            'función' => ["SELECT LOAD_FILE('/etc/passwd')"],
            'espera' => ['SELECT SLEEP(10)'],
            'variable' => ['SELECT @@version'],
        ];
    }

    #[DataProvider('rejected')]
    public function test_rechaza(string $sql): void
    {
        $this->expectException(InvalidArgumentException::class);
        VeraSql::check($sql, self::TABLES, self::SCHEMAS);
    }

    public function test_cambia_las_tablas_por_sus_vistas_una_sola_vez(): void
    {
        $sql = "SELECT job_offers.country FROM job_offers JOIN language_job lj ON lj.job_offer_id = job_offers.id WHERE job_offers.title = 'job_offers'";
        $new = "SELECT vera_job_offers.country FROM vera_job_offers JOIN vera_language_job lj ON lj.job_offer_id = vera_job_offers.id WHERE vera_job_offers.title = 'job_offers'";
        $this->assertSame($new, VeraSql::useViews($sql));
        $this->assertSame($new, VeraSql::useViews($new));
    }
}
