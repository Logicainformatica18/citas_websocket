<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Indicators\Facts\RequirementFacts;
use App\Services\Indicators\IndicatorFacts;
use App\Services\Requirements\RequirementCatalog;
use App\Services\Requirements\RequirementCatalogExcel;
use App\Services\Requirements\RequirementDetail;
use App\Support\CurrentSemester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Indicador "Requisitos y funciones" (05_requisitos_funciones_propuesta.md §4). Lee el precálculo
 * requirement_indicator_period (RequirementFacts, indicators:refresh-all). Filtros en la URL: año, semestre, carrera,
 * rol (slug) y ámbito (todos, pe, latam, resto). Con carrera y sin rol, suma los roles de la carrera (principal o
 * secundaria): los mismos que ofrece la lista de roles y que muestra Hallazgos por rol.
 */
class RequirementFindingsController extends Controller
{
    public function index(Request $request)
    {
        $year = CurrentSemester::year($request);
        $period = CurrentSemester::period($request);
        $scope = in_array($request->get('scope'), RequirementFacts::SCOPES, true) ? (string) $request->get('scope') : 'todos';
        $career = $request->filled('career') ? (int) $request->get('career') : null;

        $careers = DB::table('careers')->pluck('name', 'id')->all();
        $counts = RequirementFacts::available() ? RequirementFacts::roleCounts($year, $period) : [];
        $roles = DB::table('job_roles')->where('active', true)->orderBy('family')->orderBy('name')
            ->get(['id', 'slug', 'name', 'family', 'career_id', 'career2_id'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'slug' => $r->slug, 'name' => $r->name, 'family' => $r->family,
                'career_id' => $r->career_id ? (int) $r->career_id : null, 'career2_id' => $r->career2_id ? (int) $r->career2_id : null,
                'n' => $counts[$r->id] ?? 0])
            ->all();

        [$role, $roleIds] = self::roleFilter($roles, (string) $request->get('role'), $career);

        return Inertia::render('DashboardRequirements/Index', [
            'filters' => ['year' => $year, 'period' => $period, 'scope' => $scope, 'career' => $career, 'role' => $role['slug'] ?? null],
            'meta' => [
                'year' => $year,
                'period' => $period,
                'periodo_label' => CurrentSemester::LABELS[$period] . ' ' . $year,
                'updated_at' => IndicatorFacts::updatedAt(RequirementFacts::INDICATOR, $year, $period),
                // Aprobado solo cuando no queda ninguno por revisar
                'catalog_reviewed' => DB::table('requirement_items')->where('status', 'aprobado')->count(),
                'catalog' => DB::table('requirement_items')->where('status', '<>', 'descartado')->count(),
                'thresholds' => ['min' => RequirementFacts::MIN_SAMPLE, 'small' => RequirementFacts::SMALL_SAMPLE, 'variation' => RequirementFacts::MIN_VARIATION],
            ],
            'data' => fn () => RequirementFacts::page($year, $period, $scope, $roleIds),
            'roles' => $roles,
            'careers' => DB::table('careers')->where('active', 1)->orderBy('name')->get(['id', 'name']),
            'careerNames' => $careers,
        ]);
    }

    /** Panel de detalle de un requisito o función: variantes, portales, países y ejemplos de ofertas (25 por página). */
    public function item(Request $request)
    {
        [$year, $period, $scope, $roleIds] = $this->filters($request);
        $data = RequirementDetail::item($year, $period, $scope, $roleIds, (string) $request->get('class', 'requisito'),
            $request->filled('item') ? (int) $request->get('item') : null, $request->get('type'), (string) $request->get('key', ''),
            max(1, (int) $request->get('page', 1)));

        return $data ? response()->json($data) : response()->json(['message' => 'Sin datos para este elemento'], 404);
    }

    /** Excel del indicador con los filtros de la página. */
    public function export(Request $request)
    {
        [$year, $period, $scope, $roleIds, $subject] = $this->filters($request);
        $path = RequirementDetail::export($year, $period, $scope, $roleIds, $subject);
        $slug = $request->get('role') ?: ($request->get('career') ? 'carrera-' . (int) $request->get('career') : 'todos');

        return response()->download($path, "requisitos_funciones_{$slug}_{$year}-{$period}.xlsx")->deleteFileAfterSend();
    }

    /** Catálogo: Excel de revisión para I+D. */
    public function catalogExcel()
    {
        $path = RequirementCatalogExcel::export(storage_path('app/requirements/catalog/descarga_' . uniqid() . '.xlsx'));

        return response()->download($path, 'catalogo_requisitos_funciones_' . now()->format('Y-m-d') . '.xlsx')->deleteFileAfterSend();
    }

    /** Catálogo: carga el Excel revisado y muestra los cambios (dry_run) o los aplica. */
    public function catalogImport(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx', 'max:20480'], 'apply' => ['nullable', 'boolean']]);
        $apply = $request->boolean('apply');
        $r = RequirementCatalogExcel::import($request->file('file')->getRealPath(), ! $apply, $request->user()?->name);
        if ($apply) {
            RequirementCatalog::forgetItems();
            \App\Services\Indicators\IndicatorRefresher::queue([RequirementFacts::INDICATOR]);
        }

        return response()->json($r + ['applied' => $apply,
            'message' => $apply ? 'Catálogo actualizado. El indicador se está recalculando: verás los cambios en unos minutos.' : null]);
    }

    /** Año, semestre, ámbito, roles y descripción del filtro (mismas reglas que index). */
    private function filters(Request $request): array
    {
        $year = CurrentSemester::year($request);
        $period = CurrentSemester::period($request);
        $scope = in_array($request->get('scope'), RequirementFacts::SCOPES, true) ? (string) $request->get('scope') : 'todos';
        $career = $request->filled('career') ? (int) $request->get('career') : null;
        $roles = DB::table('job_roles')->where('active', true)->get(['id', 'slug', 'name', 'career_id', 'career2_id'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'slug' => $r->slug, 'name' => $r->name, 'career_id' => $r->career_id ? (int) $r->career_id : null,
                'career2_id' => $r->career2_id ? (int) $r->career2_id : null])->all();
        [$role, $roleIds] = self::roleFilter($roles, (string) $request->get('role'), $career);
        $subject = $role ? $role['name'] : ($career ? 'Roles de ' . DB::table('careers')->where('id', $career)->value('name') : 'Todos los roles TI');

        return [$year, $period, $scope, $roleIds, $subject];
    }

    /** Rol elegido (por slug) y roles que cuentan: el rol, los de la carrera (principal o secundaria) o [] = todos. */
    private static function roleFilter(array $roles, string $slug, ?int $career): array
    {
        $role = $slug !== '' ? collect($roles)->firstWhere('slug', $slug) : null;
        $roleIds = $role ? [$role['id']] : ($career ? array_column(array_filter($roles, fn ($r) => $r['career_id'] === $career || $r['career2_id'] === $career), 'id') : []);
        if (! $role && $career && ! $roleIds) {
            $roleIds = [-1];   // carrera sin roles: nada
        }

        return [$role, $roleIds];
    }
}
