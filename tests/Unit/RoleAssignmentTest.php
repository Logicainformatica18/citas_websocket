<?php

namespace Tests\Unit;

use App\Services\AiClassification\OpenAiClient;
use App\Services\AiClassification\TitleKey;
use App\Services\JobRoles\RoleAssignments;
use App\Services\JobRoles\RoleHistoryAssigner;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Hallazgos por rol: muestra de validación, guardado de la Batch API y candado del catálogo (sin llamar a la IA). */
class RoleAssignmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('job_roles', function (Blueprint $t) {
            $t->id();
            $t->string('slug');
            $t->string('name');
            $t->string('status')->default('propuesto');
            $t->boolean('active')->default(true);
        });
        DB::table('job_roles')->insert([
            ['id' => 1, 'slug' => 'desarrollador-backend', 'name' => 'Desarrollador Backend', 'status' => 'propuesto', 'active' => true],
            ['id' => 6, 'slug' => 'ingeniero-de-software', 'name' => 'Ingeniero / Desarrollador de Software', 'status' => 'propuesto', 'active' => true],
            ['id' => 9, 'slug' => 'rol-rechazado', 'name' => 'Rechazado', 'status' => 'rechazado', 'active' => false],
        ]);
        (require base_path('database/migrations/2026_12_02_000001_create_job_role_assignment_tables.php'))->up();
    }

    public function test_carga_la_muestra_de_validacion_una_sola_vez(): void
    {
        $n = DB::table(RoleAssignments::TABLE)->count();
        $this->assertGreaterThan(900, $n);
        $net = DB::table(RoleAssignments::TABLE)->where('title_key', '403a2fa8b4eb17ef0f6a97df804f9f91')->first();
        $this->assertSame('.NET Developer', $net->title);
        $this->assertSame(6, (int) $net->job_role_id);
        $this->assertSame('validacion', $net->source);
        $this->assertSame(0, RoleAssignments::loadValidation(base_path(RoleAssignments::VALIDATION_FILE)));
        $this->assertSame($n, DB::table(RoleAssignments::TABLE)->count());
        $this->assertSame('validacion', RoleAssignments::scope());
    }

    public function test_guarda_la_salida_de_un_lote(): void
    {
        $bid = DB::table('job_role_batches')->insertGetId([
            'status' => 'enviado', 'model' => 'gpt-4.1-mini', 'prompt_hash' => str_repeat('a', 40),
            'role_numbers' => json_encode([1 => 1, 2 => 6]), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('job_role_batch_requests')->insert([
            ['batch_id' => $bid, 'custom_id' => "r{$bid}-1", 'items' => json_encode([['403a2fa8b4eb17ef0f6a97df804f9f91', '.NET Developer'], ['k2', 'Backend Java Sr'], ['k3', 'Ingeniero EDI']])],
            ['batch_id' => $bid, 'custom_id' => "r{$bid}-2", 'items' => json_encode([['k4', 'Otro']])],
        ]);
        $content = json_encode(['r' => [
            ['i' => 0, 'r' => 2, 'n' => 'sin_dato', 'c' => 90],
            ['i' => 1, 'r' => 1, 'n' => 'senior', 'c' => 95],
            ['i' => 2, 'r' => 0, 'n' => 'raro', 'c' => 40, 'o' => 'Especialista EDI'],
            ['i' => 7, 'r' => 1, 'n' => 'junior', 'c' => 80],   // fuera de la petición: se ignora
        ]]);
        $path = tempnam(sys_get_temp_dir(), 'rol');
        file_put_contents($path, json_encode(['custom_id' => "r{$bid}-1", 'response' => ['status_code' => 200, 'body' => [
            'choices' => [['message' => ['content' => $content]]], 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 60],
        ]]]) . "\n" . json_encode(['custom_id' => "r{$bid}-2", 'response' => ['status_code' => 500, 'body' => []]]) . "\n");

        $res = (new RoleHistoryAssigner(new OpenAiClient))->applyOutput(DB::table('job_role_batches')->find($bid), $path);
        @unlink($path);

        $this->assertSame(3, $res['guardados']);
        $this->assertSame(1, $res['peticiones_con_error']);
        $net = DB::table(RoleAssignments::TABLE)->where('title_key', '403a2fa8b4eb17ef0f6a97df804f9f91')->first();
        $this->assertSame('ia', $net->source);                       // reemplaza la fila de validación
        $this->assertSame(6, (int) $net->job_role_id);
        $k2 = DB::table(RoleAssignments::TABLE)->where('title_key', 'k2')->first();
        $this->assertSame([1, 'senior'], [(int) $k2->job_role_id, $k2->level]);
        $k3 = DB::table(RoleAssignments::TABLE)->where('title_key', 'k3')->first();
        $this->assertNull($k3->job_role_id);
        $this->assertSame(['sin_dato', 'Especialista EDI'], [$k3->level, $k3->other_role]);
        $this->assertFalse(DB::table(RoleAssignments::TABLE)->where('title_key', 'k4')->exists());
        $this->assertSame('completado', DB::table('job_role_batches')->where('id', $bid)->value('status'));
        $this->assertSame(['aplicado', 'error'], DB::table('job_role_batch_requests')->orderBy('id')->pluck('status')->all());
        // Con filas "ia" la página usa todo el histórico aunque el catálogo siga en revisión (lo avisa aparte)
        $this->assertFalse(RoleAssignments::catalogApproved());
        $this->assertSame('todo', RoleAssignments::scope());
    }

    public function test_no_envia_con_el_catalogo_en_revision(): void
    {
        $this->assertFalse(RoleAssignments::catalogApproved());
        $this->expectExceptionMessage('no está aprobado');
        (new RoleHistoryAssigner(new OpenAiClient))->submit(['k' => 'Java Developer'], 10, 1);
    }

    public function test_un_titulo_con_parentesis_solo_asigna_su_variante(): void
    {
        DB::table(RoleAssignments::TABLE)->whereIn('title_key', [TitleKey::key('Software Engineer'), TitleKey::key('DevOps Engineer'), TitleKey::key('Senior DevOps Engineer')])->delete();   // si están en la muestra
        DB::table(RoleAssignments::TABLE)->insert([
            ['title_key' => TitleKey::key('Software Engineer'), 'title' => 'Software Engineer (MATLAB/Simulink) (CPT Centurion)', 'job_role_id' => 1, 'level' => 'sin_dato', 'source' => 'validacion'],
            ['title_key' => TitleKey::key('DevOps Engineer'), 'title' => 'DevOps Engineer (m/w/d)', 'job_role_id' => 6, 'level' => 'sin_dato', 'source' => 'validacion'],
            ['title_key' => TitleKey::key('Senior DevOps Engineer'), 'title' => 'Senior Devops Engineer (100% Remote, Worldwide)', 'job_role_id' => 6, 'level' => 'senior', 'source' => 'validacion'],
        ]);
        $map = RoleAssignments::map();
        $match = fn (string $t) => RoleAssignments::match($map, TitleKey::key($t), $t);

        // La variante clasificada sí; el título genérico de la misma clave no hereda ese rol
        $this->assertSame([1, 'sin_dato'], $match('Software Engineer (MATLAB/Simulink) (CPT Centurion)'));
        $this->assertNull($match('Software Engineer'));
        $this->assertNull($match('Software Engineer (Backend)'));
        // La marca de género no hace variante: vale para toda la clave
        $this->assertSame([6, 'sin_dato'], $match('DevOps Engineer'));
        $this->assertSame([6, 'sin_dato'], $match('DevOps Engineer (w/m/d)'));
        // Ni un paréntesis de solo modalidad o porcentaje
        $this->assertSame([6, 'senior'], $match('Senior DevOps Engineer'));
        $this->assertSame([6, 'senior'], $match('Senior DevOps Engineer (Hybrid)'));
    }

    public function test_importa_por_title_key_sin_pisar_lo_de_la_ia(): void
    {
        $key = '403a2fa8b4eb17ef0f6a97df804f9f91';   // .NET Developer, en la muestra de validación (rol 6)
        $file = tempnam(sys_get_temp_dir(), 'rol') . '.json.gz';
        $write = fn (array $filas) => file_put_contents($file, gzencode(json_encode(['filas' => $filas])));   // formato anterior
        $writeLines = fn (array $filas) => file_put_contents($file, gzencode(json_encode(['generado' => 'x', 'origen' => 'ia', 'columnas' => []]) . "\n"
            . implode("\n", array_map('json_encode', $filas)) . "\n"));

        // Formato por líneas: "ia" reemplaza a "validacion"; un slug que no existe aquí se omite
        $writeLines([[$key, '.NET Developer', 'desarrollador-backend', 'senior', 88, null, 'ia', 'gpt-4.1-mini', '2026-12-03 00:00:00'],
            ['kx', 'Rol raro', 'no-existe', 'junior', 50, null, 'ia', 'gpt-4.1-mini', null]]);
        $this->artisan('roles:import-assignments', ['file' => $file])->assertSuccessful();
        $row = DB::table(RoleAssignments::TABLE)->where('title_key', $key)->first();
        $this->assertSame([1, 'senior', 'ia'], [(int) $row->job_role_id, $row->level, $row->source]);
        $this->assertFalse(DB::table(RoleAssignments::TABLE)->where('title_key', 'kx')->exists());

        // "validacion" no pisa a "ia"; las filas nuevas sí entran
        $write([[$key, '.NET Developer', 'ingeniero-de-software', 'sin_dato', 90, null, 'validacion', null, null],
            ['k-nueva', 'Backend Dev', 'desarrollador-backend', 'sin_dato', 90, null, 'validacion', null, null]]);
        $this->artisan('roles:import-assignments', ['file' => $file])->assertSuccessful();
        $this->assertSame('ia', DB::table(RoleAssignments::TABLE)->where('title_key', $key)->value('source'));
        $this->assertSame(1, (int) DB::table(RoleAssignments::TABLE)->where('title_key', 'k-nueva')->value('job_role_id'));
        @unlink($file);
    }

    public function test_aprobado_cuando_todos_los_roles_activos_lo_estan(): void
    {
        DB::table('job_roles')->where('active', true)->update(['status' => 'aprobado']);
        $this->assertTrue(RoleAssignments::catalogApproved());
        // Aprobado pero sin el histórico asignado: sigue siendo la muestra
        $this->assertSame('validacion', RoleAssignments::scope());
    }
}
