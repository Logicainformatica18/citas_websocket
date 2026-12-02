<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Indicators\Facts\RoleFacts;
use App\Services\Indicators\IndicatorFacts;
use App\Services\JobRoles\RoleAssignments;
use App\Support\CurrentSemester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Indicador "Hallazgos por rol" (PLAN_RANKINGS.md, Bloque 12; mockup docs/produccion/nuevos_indicadores/mockups/
 * 01_hallazgos_por_rol.png). Roles que pide el mercado agrupados por carrera ISIL; los que no encajan en ninguna son
 * "Oportunidad emergente". Lee el precálculo "roles" (RoleFacts, indicators:refresh-all). La carrera se filtra en la
 * página (los datos de un semestre son pocos: ≈ 90 roles).
 */
class RoleFindingsController extends Controller
{
    public function index(Request $request)
    {
        $year = CurrentSemester::year($request);
        $period = CurrentSemester::period($request);
        $available = RoleAssignments::available();

        $data = $available ? RoleFacts::page($year, $period)
            : ['roles' => [], 'ti_offers' => 0, 'assigned_offers' => 0, 'coverage_pct' => 0, 'preliminary' => true,
                'skill_min_offers' => RoleFacts::SKILL_MIN_OFFERS, 'previous' => null];

        return Inertia::render('DashboardRoles/Index', [
            'filters' => [
                'year' => $year,
                'period' => $period,
                'career' => $request->filled('career') ? (string) $request->get('career') : null,
                // Tipo de habilidad que muestran las tarjetas (language, technology, methodology, certification)
                'skill' => in_array($request->get('skill'), RoleFacts::SKILL_PIVOTS, true) ? (string) $request->get('skill') : null,
            ],
            'meta' => [
                'year' => $year,
                'period' => $period,
                'periodo_label' => CurrentSemester::LABELS[$period] . ' ' . $year,
                'updated_at' => IndicatorFacts::updatedAt(RoleFacts::INDICATOR, $year, $period),
            ],
            'data' => $data,
            'status' => $available ? RoleAssignments::stats() : null,
            'careers' => DB::table('careers')->where('active', 1)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
