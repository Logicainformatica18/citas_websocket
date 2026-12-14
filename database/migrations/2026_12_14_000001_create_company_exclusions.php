<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exclusión de ofertas por EMPRESA (academias y reclutadores de formación que publican cursos como si fueran
 * vacantes: "Trainee Cyber Security" de ITOL Recruit, "Trainee DevOps Engineer | No experience needed" de Qualify
 * Nation…). No borra: marca las ofertas no_ti (ti_origin = manual) y guarda el estado anterior para revertir.
 *
 *   job_offer_company_exclusions        lista editable desde administración (Empleos → Exclusión por empresa)
 *   job_offer_company_exclusion_marks   una fila por oferta marcada: estado anterior (ti_status, ti_origin,
 *                                       ti_result_id) y reverted_at si la marca se quitó
 *
 * Semilla (solo si la lista está vacía): ITOL Recruit, Qualify Nation, Newto Training, IT Career Switch, Netcom
 * Online Learning y HGV Training Network. Las ofertas existentes se marcan con
 * php artisan job-offers:apply-company-exclusions (--dry-run primero); las nuevas quedan no_ti al crearse.
 *
 * Idempotente. No modifica job_offers.
 * php artisan migrate --path=database/migrations/2026_12_14_000001_create_company_exclusions.php --force
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('job_offer_company_exclusions')) {
            Schema::create('job_offer_company_exclusions', function (Blueprint $t) {
                $t->id();
                $t->string('company', 255);
                $t->string('match_mode', 10)->default('exact');       // exact | contains (sin distinguir mayúsculas)
                $t->string('source', 100)->nullable();                // null = todas las fuentes
                $t->string('reason', 120)->default('curso/formación pagada');
                $t->text('notes')->nullable();
                $t->boolean('is_active')->default(true);
                $t->string('origin', 12)->default('manual');          // seed | manual | sospechosa
                $t->unsignedInteger('matches_count')->nullable();     // ofertas marcadas (última aplicación)
                $t->timestamp('counted_at')->nullable();
                $t->string('created_by', 150)->nullable();
                $t->timestamps();
                $t->index('is_active');
            });
        }

        if (! Schema::hasTable('job_offer_company_exclusion_marks')) {
            Schema::create('job_offer_company_exclusion_marks', function (Blueprint $t) {
                $t->unsignedBigInteger('job_offer_id')->primary();
                $t->unsignedBigInteger('exclusion_id');
                $t->string('prev_status', 12);
                $t->string('prev_origin', 10)->nullable();
                $t->unsignedBigInteger('prev_result_id')->nullable();
                $t->timestamp('marked_at')->nullable();
                $t->timestamp('reverted_at')->nullable();             // null = marca vigente
                $t->index(['exclusion_id', 'reverted_at']);
            });
        }

        if (! DB::table('job_offer_company_exclusions')->exists()) {
            $note = 'Cursos o programas de formación (de pago o financiados) publicados como oferta. Revisión reed 2026-12-14.';
            $rows = [
                ['ITOL Recruit', 'contains', 'Trainee Cyber Security / Business Analyst…: course fees, refund, job guarantee.'],
                ['Qualify Nation', 'contains', 'Trainee … | No experience needed (Ref: …): traineeship.'],
                ['Newto Training', 'exact', 'Trainee / Junior Network Admin, Helpdesk…: academia.'],
                ['IT Career Switch', 'exact', 'Trainee AI Engineer / Network / Web / Cyber: academia.'],
                ['Netcom Online Learning', 'exact', 'Cursos financiados (NCFE, Skills Bootcamp): gratuitos, pero no son vacantes.'],
                ['HGV Training Network', 'exact', 'Trainee HGV Driver: curso de conducción.'],
            ];
            foreach ($rows as [$company, $mode, $detail]) {
                DB::table('job_offer_company_exclusions')->insert([
                    'company' => $company, 'match_mode' => $mode, 'source' => null, 'reason' => 'curso/formación pagada',
                    'notes' => "{$note} {$detail}", 'is_active' => true, 'origin' => 'seed', 'created_by' => 'migración',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    /** Solo quita las tablas si ninguna marca está vigente (revertir antes con el comando: --revert-all). */
    public function down(): void
    {
        if (Schema::hasTable('job_offer_company_exclusion_marks')
            && DB::table('job_offer_company_exclusion_marks')->whereNull('reverted_at')->exists()) {
            throw new RuntimeException('Hay ofertas marcadas: primero php artisan job-offers:apply-company-exclusions --revert-all');
        }
        Schema::dropIfExists('job_offer_company_exclusion_marks');
        Schema::dropIfExists('job_offer_company_exclusions');
    }
};
