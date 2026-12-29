<?php

namespace Tests\Unit;

use App\Services\AiClassification\AiSettings;
use App\Services\AiClassification\TitleKey;
use App\Services\JobRoles\RoleAssignments;
use App\Services\JobRoles\RoleCatalog;
use App\Services\JobRoles\RoleOfferAssigner;
use App\Services\JobRoles\RoleReclassifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Cambios del catálogo de roles: reclasifica solo lo afectado, por la cola database (con queue:work), y rol por oferta de
 * los títulos genéricos. La IA está simulada: responde según el texto de cada línea y se guarda lo que se le envió.
 */
class RoleReclassifierTest extends TestCase
{
    /** @var list<array{system: string, user: string}> */
    private array $sent = [];

    /** Texto de la línea => nombre del rol que "elige" la IA (sin coincidencia: ninguno). */
    private array $brain = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Funciones de MySQL que no tiene SQLite
        DB::connection()->getPdo()->sqliteCreateFunction('CHAR_LENGTH', fn ($s) => $s === null ? null : mb_strlen((string) $s), 1);
        DB::connection()->getPdo()->sqliteCreateFunction('LEAST', fn (...$a) => min($a));

        Schema::create('careers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('active')->default(true);
        });
        Schema::create('job_offers', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('title_key')->nullable();
            $t->string('company')->nullable();
            $t->string('ti_status')->default('ti');
            $t->unsignedBigInteger('duplicate_of_id')->nullable();
            $t->text('description')->nullable();
            $t->text('functions')->nullable();
            $t->text('requirements')->nullable();
        });
        Schema::create('ai_classification_settings', function (Blueprint $t) {
            $t->id();
            $t->boolean('enabled');
        });
        DB::table('ai_classification_settings')->insert(['enabled' => 1]);
        AiSettings::flush();
        (require base_path('database/migrations/0001_01_01_000002_create_jobs_table.php'))->up();
        (require base_path('database/migrations/2026_12_01_000001_create_job_roles_tables.php'))->up();
        (require base_path('database/migrations/2026_12_02_000001_create_job_role_assignment_tables.php'))->up();
        (require base_path('database/migrations/2026_12_29_000001_create_job_role_offer_assignments.php'))->up();
        DB::table('job_role_changes')->delete();
        DB::table('job_roles')->delete();
        DB::table(RoleAssignments::TABLE)->delete();
        foreach ([1 => 'Desarrollador Backend', 2 => 'Desarrollador de APIs', 3 => 'Ingeniero DevOps'] as $id => $name) {
            DB::table('job_roles')->insert(['id' => $id, 'slug' => "r{$id}", 'name' => $name, 'family' => 'F', 'kind' => 'transversal', 'description' => "Hace {$name}", 'sort' => $id]);
        }
        $this->title('Backend Dev', 1);
        $this->title('API Developer', 2);
        $this->title('API DevOps', 2);
        $this->title('DevOps Engineer', 3);
        $this->title('Prompt Engineer', null, 'Ingeniero de prompts');
        $this->title('Quant Developer', null, 'Quant');

        config(['queue.default' => 'database', 'services.openai.key' => 'x']);
        Http::preventStrayRequests();
        Http::fake(function (Request $r) {
            [$system, $user] = array_column($r['messages'], 'content');
            $this->sent[] = compact('system', 'user');
            $out = [];
            foreach (explode("\n", $user) as $line) {
                if (! preg_match('/^(\d+)(?:\. |\t)(.+)$/u', $line, $m)) {
                    continue;
                }
                $n = 0;
                foreach ($this->brain as $text => $role) {
                    if (str_contains($line, $text) && preg_match('/^(\d+) \| ' . preg_quote($role, '/') . ' \|/mu', $system, $x)) {
                        $n = (int) $x[1];
                    }
                }
                $out[] = ['i' => (int) $m[1], 'r' => $n, 'n' => 'sin_dato', 'c' => 90];
            }

            return Http::response(['choices' => [['message' => ['content' => json_encode(['r' => $out])]]], 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 20]]);
        });
        Carbon::setTestNow('2026-12-29 10:00:00');
    }

    protected function tearDown(): void
    {
        AiSettings::flush();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function title(string $title, ?int $role, ?string $other = null): void
    {
        DB::table(RoleAssignments::TABLE)->insert(['title_key' => TitleKey::key($title), 'title' => $title, 'job_role_id' => $role, 'other_role' => $other,
            'level' => 'senior', 'source' => 'ia', 'assigned_at' => '2026-12-03 00:00:00']);
    }

    private function roleOf(string $title): ?int
    {
        $id = DB::table(RoleAssignments::TABLE)->where('title_key', TitleKey::key($title))->value('job_role_id');

        return $id === null ? null : (int) $id;
    }

    /** Fila del catálogo como llega del Excel, con cambios. */
    private function row(int $id, array $over): array
    {
        $r = (array) DB::table('job_roles')->find($id);

        return ['row' => $id, 'id' => $id] + $over + array_intersect_key($r, array_flip(RoleCatalog::EDITABLE));
    }

    /** Worker de verdad sobre la cola default hasta que no queden Jobs de reclasificación. */
    private function work(): int
    {
        for ($n = 0; DB::table('jobs')->where('payload', 'like', '%ReclassifyRolesJob%')->exists() && $n < 20; $n++) {
            Artisan::call('queue:work', ['--once' => true, '--queue' => 'default', '--sleep' => 0]);
        }
        $this->assertSame(0, DB::table('failed_jobs')->count());

        return $n;
    }

    public function test_fusionar_un_rol_reclasifica_solo_sus_titulos_por_la_cola(): void
    {
        $this->brain = ['API Developer' => 'Desarrollador Backend', 'API DevOps' => 'Ingeniero DevOps'];
        $diff = RoleCatalog::diff([$this->row(2, ['status' => 'rechazado', 'review_note' => 'Se une con Desarrollador Backend'])]);
        $this->assertSame(2, RoleReclassifier::planFor($diff)['titulos']);   // vista previa, antes de aplicar

        $res = RoleCatalog::apply($diff, 'excel', 'I+D');
        $this->assertTrue($res['reclasificar']['encolado']);
        $this->assertSame(['Desarrollador de APIs' => 2], $res['reclasificar']['por_rol']);
        $this->assertSame(['default'], DB::table('jobs')->pluck('queue')->all());
        $this->assertSame([], $this->sent);                                    // guardar no llama a la IA: lo hace el worker

        $this->work();
        $this->assertCount(1, $this->sent);
        $this->assertStringContainsString('Se une con Desarrollador Backend', $this->sent[0]['user']);
        $this->assertStringNotContainsString('Backend Dev', $this->sent[0]['user']);
        $this->assertStringNotContainsString('Prompt Engineer', $this->sent[0]['user']);
        $this->assertStringNotContainsString('| Desarrollador de APIs |', $this->sent[0]['system']);
        $this->assertSame([1, 3, 1, 3, null], array_map($this->roleOf(...), ['API Developer', 'API DevOps', 'Backend Dev', 'DevOps Engineer', 'Prompt Engineer']));
        // Al final encola el recálculo de los indicadores, y repetir no gasta nada
        $this->assertSame(1, DB::table('jobs')->where('payload', 'like', '%RefreshIndicatorsJob%')->count());
        $this->assertSame(0, RoleReclassifier::plan()['titulos']);
        $this->artisan('roles:reclassify')->assertSuccessful();
        $this->assertCount(1, $this->sent);
    }

    public function test_un_rol_nuevo_solo_revisa_los_sin_rol(): void
    {
        // La IA querría mover "Quant Developer" a un rol que ya existía: no es lo que cambió, así que sigue sin rol
        $this->brain = ['Prompt Engineer' => 'Ingeniero de Prompts', 'Quant' => 'Desarrollador Backend'];
        RoleCatalog::apply(RoleCatalog::diff([['row' => 9, 'id' => null, 'name' => 'Ingeniero de Prompts', 'family' => 'IA', 'kind' => 'emergente',
            'description' => 'Diseña prompts', 'status' => 'propuesto']]), 'excel', 'I+D');
        Carbon::setTestNow('2026-12-29 10:01:00');
        $this->work();

        $new = (int) DB::table('job_roles')->where('name', 'Ingeniero de Prompts')->value('id');
        $this->assertSame([$new, null, 1, 2], array_map($this->roleOf(...), ['Prompt Engineer', 'Quant Developer', 'Backend Dev', 'API Developer']));
        $this->assertSame('Quant', DB::table(RoleAssignments::TABLE)->where('title', 'Quant Developer')->value('other_role'));
        $this->assertStringNotContainsString('Backend Dev', $this->sent[0]['user']);
        $this->assertSame(0, RoleReclassifier::plan()['titulos']);           // ya revisado: no se vuelve a enviar
    }

    public function test_renombrar_o_aprobar_no_envia_nada_y_role_lo_fuerza(): void
    {
        $res = RoleCatalog::apply(RoleCatalog::diff([$this->row(1, ['name' => 'Programador Backend', 'status' => 'aprobado'])]), 'excel', 'I+D');
        $this->assertFalse($res['reclasificar']['encolado']);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(1, $this->roleOf('Backend Dev'));

        $this->brain = ['Backend Dev' => 'Ingeniero DevOps'];
        $this->artisan('roles:reclassify', ['--role' => ['r1'], '--dry-run' => true])->assertSuccessful();
        $this->assertSame([], $this->sent);
        $this->artisan('roles:reclassify', ['--role' => ['r1']])->assertSuccessful();
        $this->work();
        $this->assertSame(3, $this->roleOf('Backend Dev'));
        $this->artisan('roles:reclassify', ['--role' => ['no-existe']])->assertFailed();
    }

    public function test_con_la_ia_apagada_o_con_error_queda_pendiente(): void
    {
        DB::table('ai_classification_settings')->update(['enabled' => 0]);
        AiSettings::flush();
        $res = RoleCatalog::apply(RoleCatalog::diff([$this->row(2, ['status' => 'rechazado'])]), 'excel', 'I+D');
        $this->assertSame([false, 'la IA está apagada'], [$res['reclasificar']['encolado'], $res['reclasificar']['motivo']]);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(2, RoleReclassifier::plan()['titulos']);

        // La IA no devuelve nada útil: la cadena termina y los títulos siguen pendientes
        DB::table('ai_classification_settings')->update(['enabled' => 1]);
        AiSettings::flush();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response('x', 400)]);
        $this->artisan('roles:reclassify')->assertSuccessful();
        $this->assertLessThan(5, $this->work());
        $this->assertSame(2, RoleReclassifier::plan()['titulos']);
        $this->assertSame(2, $this->roleOf('API Developer'));
    }

    public function test_titulo_generico_usa_la_descripcion_y_sin_ella_queda_sin_rol(): void
    {
        $long = str_repeat('Mantiene pipelines de despliegue. ', 5);
        $add = fn (int $id, string $title, ?string $d, ?int $dup = null) => DB::table('job_offers')->insert(['id' => $id, 'title' => $title,
            'title_key' => TitleKey::key($title), 'description' => $d, 'duplicate_of_id' => $dup]);
        $add(1, 'Senior Engineer', $long);
        $add(2, 'Senior Engineer', null);
        $add(3, 'Senior Engineer', $long, 1);                                   // duplicada
        $add(4, 'Senior Engineer', 'Somos una empresa líder con grandes beneficios para ti y tu familia.');
        $add(5, 'Backend Dev', $long);                                          // no genérico: va por título
        $this->brain = ['pipelines' => 'Ingeniero DevOps'];

        $this->artisan('roles:classify')->assertSuccessful();
        $this->assertCount(1, $this->sent);
        $this->assertStringContainsString('título general', $this->sent[0]['system']);
        $this->assertSame([1 => 3, 4 => null], DB::table(RoleOfferAssigner::TABLE)->orderBy('job_offer_id')->pluck('job_role_id', 'job_offer_id')->all());

        $map = RoleAssignments::map();
        $match = fn (int $id, string $t) => RoleAssignments::match($map, TitleKey::key($t), $t, $id);
        $this->assertSame([3, 'sin_dato'], $match(1, 'Senior Engineer'));
        $this->assertNull($match(2, 'Senior Engineer'));
        $this->assertNull($match(4, 'Senior Engineer'));
        $this->assertSame([1, 'senior'], $match(5, 'Backend Dev'));

        // Repetir no reenvía; al descartar el rol, la oferta vuelve a la IA con su descripción
        $this->artisan('roles:classify')->assertSuccessful();
        $this->assertCount(1, $this->sent);
        $this->brain = ['pipelines' => 'Desarrollador Backend'];
        $res = RoleCatalog::apply(RoleCatalog::diff([$this->row(3, ['status' => 'rechazado', 'review_note' => 'Unir con Backend'])]), 'excel', 'I+D');
        $this->assertSame([1, 1], [$res['reclasificar']['titulos'], $res['reclasificar']['ofertas']]);
        $this->work();
        $this->assertSame(1, (int) DB::table(RoleOfferAssigner::TABLE)->where('job_offer_id', 1)->value('job_role_id'));
        $this->assertStringContainsString('Aplica a: 1.', end($this->sent)['user']);
    }

    /** Requisitos y funciones: las ofertas ya leídas siguen al rol vigente cuando I+D fusiona o descarta uno. */
    public function test_ofertas_leidas_siguen_al_rol_vigente(): void
    {
        Schema::create('job_offer_extractions', function (Blueprint $t) {
            $t->unsignedBigInteger('job_offer_id');
            $t->unsignedBigInteger('role_id')->nullable();
        });
        foreach ([1 => ['API Developer', 2], 2 => ['Sin asignar', 2], 3 => ['Otro sin asignar', 1], 4 => ['DevOps Engineer', 3]] as $id => [$title, $role]) {
            DB::table('job_offers')->insert(['id' => $id, 'title' => $title, 'title_key' => TitleKey::key($title)]);
            DB::table('job_offer_extractions')->insert(['job_offer_id' => $id, 'role_id' => $role]);
        }
        DB::table('job_roles')->where('id', 2)->update(['active' => false]);   // fusionado con el 1
        DB::table(RoleAssignments::TABLE)->where('title_key', TitleKey::key('API Developer'))->update(['job_role_id' => 1]);

        $roles = \App\Services\Requirements\RequirementLevels::roles([1, 2, 3, 4]);
        $this->assertSame([1 => 1, 2 => null, 3 => 1, 4 => 3], array_map(fn ($r) => $r[0], $roles));
        $this->assertSame([1, null, 1, 3], DB::table('job_offer_extractions')->orderBy('job_offer_id')->pluck('role_id')->all());
    }
}
