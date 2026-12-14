<?php

namespace Tests\Unit;

use App\Models\JobOffer;
use App\Services\JobOffers\CompanyExclusionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Exclusión por empresa (cursos presentados como oferta): coincidencia y oferta nueva no_ti con su marca. */
class CompanyExclusionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require base_path('database/migrations/2026_12_14_000001_create_company_exclusions.php'))->up();
        Schema::create('job_offers', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('company')->nullable();
            $t->string('source')->nullable();
            $t->string('url')->nullable();
            $t->string('ti_status')->default('pendiente');
            $t->string('ti_origin')->nullable();
            $t->unsignedBigInteger('ti_result_id')->nullable();
            $t->char('title_key', 32)->nullable();
            $t->timestamps();
        });
        CompanyExclusionService::forget();
    }

    public function test_semilla_y_coincidencia(): void
    {
        $this->assertSame(6, DB::table(CompanyExclusionService::TABLE)->where('origin', 'seed')->count());
        // contiene, sin distinguir mayúsculas
        $this->assertNotNull(CompanyExclusionService::match('Coding Jobs at ITOL Recruit', 'Adzuna'));
        $this->assertNotNull(CompanyExclusionService::match('qualify nation recruitment', 'reed'));
        // exacta: el nombre parecido no coincide
        $this->assertNotNull(CompanyExclusionService::match('Newto Training', 'reed'));
        $this->assertNull(CompanyExclusionService::match('Newton Colmore Consulting Ltd', 'reed'));
        $this->assertNull(CompanyExclusionService::match('Netcompany', 'Adzuna'));
        $this->assertNull(CompanyExclusionService::match(null, 'reed'));

        // fuente: solo en esa fuente; inactiva: no cuenta
        DB::table(CompanyExclusionService::TABLE)->insert(['company' => 'Acme Academy', 'match_mode' => 'exact', 'source' => 'reed', 'is_active' => true]);
        DB::table(CompanyExclusionService::TABLE)->where('company', 'HGV Training Network')->update(['is_active' => false]);
        CompanyExclusionService::forget();
        $this->assertNotNull(CompanyExclusionService::match('Acme Academy', 'reed'));
        $this->assertNull(CompanyExclusionService::match('Acme Academy', 'Adzuna'));
        $this->assertNull(CompanyExclusionService::match('HGV Training Network', 'reed'));
    }

    public function test_oferta_nueva_de_empresa_excluida_queda_no_ti_con_marca(): void
    {
        $course = JobOffer::create(['title' => 'Trainee Cyber Security', 'company' => 'ITOL Recruit', 'source' => 'reed', 'url' => 'https://x/1']);
        $job = JobOffer::create(['title' => 'Trainee Cyber Security', 'company' => 'BAE Systems', 'source' => 'reed', 'url' => 'https://x/2']);

        $this->assertSame(['no_ti', 'manual'], [$course->fresh()->ti_status, $course->fresh()->ti_origin]);
        $this->assertSame('pendiente', $job->fresh()->ti_status);
        $mark = DB::table(CompanyExclusionService::MARKS)->where('job_offer_id', $course->id)->first();
        $this->assertSame('pendiente', $mark->prev_status);
        $this->assertNull($mark->reverted_at);
        $this->assertFalse(DB::table(CompanyExclusionService::MARKS)->where('job_offer_id', $job->id)->exists());
    }
}
