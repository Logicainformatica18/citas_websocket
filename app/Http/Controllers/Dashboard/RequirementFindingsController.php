<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Indicators\Facts\RequirementFacts;
use App\Services\Indicators\IndicatorFacts;
use App\Support\CurrentSemester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Indicador "Requisitos y funciones" (05_requisitos_funciones_propuesta.md §4). Lee el precálculo
 * requirement_indicator_period (RequirementFacts, indicators:refresh-all). Filtros en la URL: año, semestre, carrera,
 * rol (slug) y ámbito (todos, pe, latam, resto). Con carrera y sin rol, suma los roles de la carrera (principal).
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

        $role = collect($roles)->firstWhere('slug', (string) $request->get('role'));
        $roleIds = $role ? [$role['id']] : ($career ? array_column(array_filter($roles, fn ($r) => $r['career_id'] === $career), 'id') : []);
        if (! $role && $career && ! $roleIds) {
            $roleIds = [-1];   // carrera sin roles: nada
        }

        return Inertia::render('DashboardRequirements/Index', [
            'filters' => ['year' => $year, 'period' => $period, 'scope' => $scope, 'career' => $career, 'role' => $role['slug'] ?? null],
            'meta' => [
                'year' => $year,
                'period' => $period,
                'periodo_label' => CurrentSemester::LABELS[$period] . ' ' . $year,
                'updated_at' => IndicatorFacts::updatedAt(RequirementFacts::INDICATOR, $year, $period),
                'catalog_approved' => DB::table('requirement_items')->where('status', 'aprobado')->exists(),
                'thresholds' => ['min' => RequirementFacts::MIN_SAMPLE, 'small' => RequirementFacts::SMALL_SAMPLE, 'variation' => RequirementFacts::MIN_VARIATION],
            ],
            'data' => fn () => RequirementFacts::page($year, $period, $scope, $roleIds),
            'roles' => $roles,
            'careers' => DB::table('careers')->where('active', 1)->orderBy('name')->get(['id', 'name']),
            'careerNames' => $careers,
        ]);
    }
}
