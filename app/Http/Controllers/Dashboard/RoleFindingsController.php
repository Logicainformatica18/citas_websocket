<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\AiClassification\AiSettings;
use App\Services\Indicators\Facts\RoleDetail;
use App\Services\Indicators\Facts\RoleFacts;
use App\Services\Indicators\IndicatorFacts;
use App\Services\JobRoles\RoleAiDetail;
use App\Services\JobRoles\RoleAssignments;
use App\Support\CurrentSemester;
use App\Support\Xlsx\StreamingXlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Indicador "Hallazgos por rol" (PLAN_RANKINGS.md, Bloque 12; mockup docs/produccion/nuevos_indicadores/mockups/
 * 01_hallazgos_por_rol.png). Roles que pide el mercado agrupados por carrera ISIL; los que no encajan en ninguna son
 * "Oportunidad emergente". Lee el precálculo "roles" (RoleFacts, indicators:refresh-all). La carrera se filtra en la
 * página (los datos de un semestre son pocos: ≈ 90 roles).
 *
 * Panel de detalle de un rol (?role=slug, o ?role=sin-rol): prop "roleDetail" (RoleDetail), con búsqueda (?rq=) y
 * página (?rp=) de los títulos. La página la pide con recargas parciales (only: roleDetail, filters), así abrir el
 * panel no vuelve a calcular el resto. Catálogo completo: ?catalogo=1 (prop "catalog", ≈ 93 roles).
 */
class RoleFindingsController extends Controller
{
    public function index(Request $request)
    {
        $year = CurrentSemester::year($request);
        $period = CurrentSemester::period($request);
        $available = RoleAssignments::available();
        $role = $available ? RoleDetail::resolve($request->get('role')) : null;
        $q = trim(Str::limit((string) $request->get('rq', ''), 100, ''));

        return Inertia::render('DashboardRoles/Index', [
            'filters' => [
                'year' => $year,
                'period' => $period,
                'career' => $request->filled('career') ? (string) $request->get('career') : null,
                // Tipo de habilidad que muestran las tarjetas (language, technology, methodology, certification)
                'skill' => in_array($request->get('skill'), RoleFacts::SKILL_PIVOTS, true) ? (string) $request->get('skill') : null,
                'role' => $role?->slug,
                'rq' => $q,
                'rp' => max(1, (int) $request->get('rp', 1)),
                'catalogo' => $request->boolean('catalogo'),
            ],
            'meta' => fn () => [
                'year' => $year,
                'period' => $period,
                'periodo_label' => CurrentSemester::LABELS[$period] . ' ' . $year,
                'updated_at' => IndicatorFacts::updatedAt(RoleFacts::INDICATOR, $year, $period),
            ],
            'data' => fn () => $available ? RoleFacts::page($year, $period)
                : ['roles' => [], 'ti_offers' => 0, 'assigned_offers' => 0, 'coverage_pct' => 0, 'preliminary' => true,
                    'skill_min_offers' => RoleFacts::SKILL_MIN_OFFERS, 'previous' => null],
            'status' => fn () => $available ? RoleAssignments::stats() : null,
            'careers' => fn () => DB::table('careers')->where('active', 1)->orderBy('name')->get(['id', 'name']),
            'roleDetail' => fn () => $role ? RoleDetail::get($year, $period, $role, $q, max(1, (int) $request->get('rp', 1))) : null,
            'catalog' => fn () => $available ? $this->catalog() : [],
            // Detalle redactado con IA de cada rol (role_id => textos); "Ver detalle" en la tarjeta
            'aiDetails' => fn () => (object) RoleAiDetail::forPage(),
        ]);
    }

    /** I+D corrige los textos del detalle de un rol (permiso administrar). */
    public function updateAiDetail(Request $request, string $slug)
    {
        $values = $request->validate([
            'what' => 'sometimes|nullable|string|max:600',
            'coverage' => 'sometimes|nullable|string|max:1200',
            'proposal' => 'sometimes|nullable|string|max:150',
            'proposal_reason' => 'sometimes|nullable|string|max:400',
        ]);
        $role = $this->aiRole($slug);
        abort_if(! DB::table(RoleAiDetail::TABLE)->where('job_role_id', $role->id)->exists(), 404, 'Este rol aún no tiene detalle.');

        return response()->json(RoleAiDetail::edit((int) $role->id, $values, $this->userName($request)));
    }

    /** Vuelve a redactar con IA el detalle de un rol (permiso administrar). Una llamada corta: sin cola. */
    public function regenerateAiDetail(Request $request, string $slug, RoleAiDetail $service)
    {
        $role = $this->aiRole($slug);
        if (! AiSettings::enabled()) {
            return response()->json(['message' => 'La IA está apagada (interruptor de emergencia en Clasificación con IA).'], 409);
        }
        set_time_limit(180);
        try {
            return response()->json($service->generate($role, $this->userName($request)));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'La IA no devolvió un texto válido. El detalle anterior se mantiene; inténtalo de nuevo.'], 502);
        }
    }

    private function userName(Request $request): string
    {
        return Str::limit(trim($request->user()->names . ' ' . $request->user()->firstname), 140, '');
    }

    private function aiRole(string $slug): object
    {
        $role = RoleAiDetail::available() ? (array_values(RoleAiDetail::roles([$slug]))[0] ?? null) : null;
        abort_if($role === null, 404, 'No existe ese rol.');

        return $role;
    }

    /**
     * Excel de un rol (o sin rol) del semestre: hoja "Títulos" por portal y país, con la búsqueda del panel (?rq=), y hoja
     * "Habilidades" con su % de las ofertas del rol (de todo el rol: no dependen de la búsqueda).
     */
    public function export(Request $request)
    {
        $year = CurrentSemester::year($request);
        $period = CurrentSemester::period($request);
        $role = RoleAssignments::available() ? RoleDetail::resolve($request->get('role')) : null;
        abort_if($role === null, 404);

        $id = (int) $role->id;
        $q = trim(Str::limit((string) $request->get('rq', ''), 100, ''));
        $sheets = ['Títulos' => [['Título', 'Ofertas del título', 'Portal', 'País', 'Ofertas'], RoleDetail::exportRows($year, $period, $id, $q)]];
        if ($id !== RoleFacts::NO_ROLE) {
            $sheets['Habilidades'] = [['Tipo', 'Habilidad', 'Ofertas que la mencionan', '% de las ofertas del rol'], RoleDetail::exportSkills($year, $period, $id)];
        }
        $path = StreamingXlsxWriter::writeSheets($sheets);
        $suffix = $q !== '' ? '_' . (Str::limit(Str::slug($q), 40, '') ?: 'busqueda') : '';

        return response()->download($path, "hallazgos_rol_{$role->slug}_{$year}-{$period}{$suffix}.xlsx")->deleteFileAfterSend();
    }

    /** Roles activos del catálogo con su carrera, familia y estado (las ofertas del semestre las pone la página). */
    private function catalog(): array
    {
        $careers = DB::table('careers')->pluck('name', 'id')->all();

        return DB::table('job_roles')->where('active', true)->orderBy('family')->orderBy('name')
            ->get(['id', 'slug', 'name', 'family', 'kind', 'career_id', 'career2_id', 'status'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'slug' => $r->slug, 'name' => $r->name, 'family' => $r->family, 'kind' => $r->kind,
                'status' => $r->status, 'career' => $careers[$r->career_id] ?? null, 'career2' => $careers[$r->career2_id] ?? null])
            ->all();
    }
}
