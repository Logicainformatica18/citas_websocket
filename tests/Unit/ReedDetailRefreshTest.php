<?php

namespace Tests\Unit;

use App\Models\JobOffer;
use App\Support\ReedDetail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Scrapers de reed: al reencontrar una oferta sin texto completo se pide el detalle /api/1.0/jobs/{id}. */
class ReedDetailRefreshTest extends TestCase
{
    private string $full;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['REED_API_KEY'] = $_ENV['REED_API_KEY'] = 'clave-de-prueba';
        Schema::create('job_offers', function (Blueprint $t) {
            $t->id();
            $t->string('title')->nullable();
            $t->string('source')->nullable();
            $t->string('external_id')->nullable();
            $t->text('description')->nullable();
            $t->text('functions')->nullable();
            $t->string('functions_origin')->nullable();
            $t->string('ti_status')->nullable();
            $t->timestamps();
        });
        $this->full = '<p>' . str_repeat('Build and run CI/CD pipelines with Terraform and Kubernetes. ', 30) . '</p>';
    }

    protected function tearDown(): void
    {
        unset($_SERVER['REED_API_KEY'], $_ENV['REED_API_KEY']);
        parent::tearDown();
    }

    private function offer(array $attrs): JobOffer
    {
        $id = DB::table('job_offers')->insertGetId($attrs + ['title' => 'DevOps Engineer', 'source' => 'reed', 'ti_status' => 'ti']);

        return JobOffer::findOrFail($id);
    }

    public function test_extracto_se_reemplaza_por_el_detalle(): void
    {
        Http::fake(['www.reed.co.uk/api/1.0/jobs/123' => Http::response(['jobDescription' => $this->full])]);
        $o = $this->offer(['external_id' => 'reed-123', 'description' => 'Extracto corto de la búsqueda…']);

        $this->assertSame('completa', ReedDetail::refresh($o, 'Extracto corto de la búsqueda…'));
        $this->assertGreaterThan(1000, mb_strlen(DB::table('job_offers')->where('id', $o->id)->value('description')));
        Http::assertSentCount(1);

        // Ya completa: no vuelve a pedir
        $this->assertSame('ya_completa', ReedDetail::refresh($o->fresh(), 'otro extracto'));
        Http::assertSentCount(1);
    }

    public function test_aviso_retirado_deja_el_extracto_y_no_se_vuelve_a_pedir(): void
    {
        Http::fake(['www.reed.co.uk/api/1.0/jobs/*' => Http::response([], 404)]);
        $o = $this->offer(['external_id' => 'reed-456', 'description' => null]);

        $this->assertSame('sin_detalle', ReedDetail::refresh($o, 'Extracto de la búsqueda'));
        $this->assertSame('Extracto de la búsqueda', DB::table('job_offers')->where('id', $o->id)->value('description'));
        $this->assertSame('404', Cache::get(ReedDetail::skipKey($o->id)));

        $this->assertSame('omitida', ReedDetail::refresh($o->fresh(), 'Extracto de la búsqueda'));
        Http::assertSentCount(1);
    }

    public function test_no_ti_no_pide_el_detalle(): void
    {
        Http::fake();
        $o = $this->offer(['external_id' => 'reed-789', 'description' => null, 'ti_status' => 'no_ti']);

        $this->assertSame('omitida', ReedDetail::refresh($o, 'Extracto'));
        $this->assertSame('Extracto', DB::table('job_offers')->where('id', $o->id)->value('description'));
        Http::assertNothingSent();
        $this->assertSame('omitida', ReedDetail::refresh(null, 'x'));
    }
}
