<?php

namespace App\Http\Controllers;

use App\Services\JobOffers\CompanyExclusionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Empleos → Exclusión por empresa: academias y reclutadores de formación que publican cursos como si fueran
 * vacantes. La lista se edita aquí; "Aplicar" marca no_ti (sin borrar) y revierte lo que ya no corresponde, en la
 * misma petición (≈ 9 000 ofertas en ≈ 5 s; sin cola). "Sospechosas" es solo para revisión manual.
 */
class JobOfferCompanyExclusionController extends Controller
{
    private const TABLE = CompanyExclusionService::TABLE;

    public function __construct(private CompanyExclusionService $service)
    {
    }

    public function index()
    {
        return Inertia::render('job_offers/company_exclusions/index', [
            'exclusions' => $this->list(),
            'summary' => CompanyExclusionService::summary(),
            'suspects' => CompanyExclusionService::suspects(),
            'signals' => array_keys(CompanyExclusionService::SIGNALS),
            'sources' => DB::table('job_offers')->distinct()->orderBy('source')->pluck('source'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $id = DB::table(self::TABLE)->insertGetId($data + [
            'origin' => $request->boolean('from_suspects') ? 'sospechosa' : 'manual',
            'created_by' => $request->user()?->email, 'created_at' => now(), 'updated_at' => now(),
        ]);
        CompanyExclusionService::forget();

        return response()->json(['exclusion' => $this->row($id), 'message' => 'Empresa agregada. Usa "Aplicar" para marcar sus ofertas.']);
    }

    public function update(Request $request, int $exclusion)
    {
        $this->find($exclusion);
        DB::table(self::TABLE)->where('id', $exclusion)->update($this->validated($request, $exclusion) + ['updated_at' => now()]);
        CompanyExclusionService::forget();

        return response()->json(['exclusion' => $this->row($exclusion), 'message' => 'Empresa actualizada.']);
    }

    public function toggle(int $exclusion)
    {
        $e = $this->find($exclusion);
        DB::table(self::TABLE)->where('id', $exclusion)->update(['is_active' => ! $e->is_active, 'updated_at' => now()]);
        CompanyExclusionService::forget();

        return response()->json(['exclusion' => $this->row($exclusion),
            'message' => $e->is_active ? 'Desactivada: "Aplicar" devuelve sus ofertas al estado anterior.' : 'Activada.']);
    }

    public function examples(int $exclusion)
    {
        return response()->json(['examples' => CompanyExclusionService::examples($this->find($exclusion))]);
    }

    public function apply(Request $request)
    {
        CompanyExclusionService::forget();
        $dry = $request->boolean('dry_run');
        $result = $this->service->apply($dry);

        return response()->json([
            'result' => $result, 'exclusions' => $this->list(), 'summary' => CompanyExclusionService::summary(),
            'message' => ($dry ? 'Simulación: ' : '') . "{$result['marked']} ofertas marcadas no_ti · {$result['reverted']} marcas revertidas"
                . ($dry ? '' : '. Recalcula los indicadores (indicators:refresh-all) para verlo en los tableros.'),
        ]);
    }

    public function suspects()
    {
        return response()->json(['suspects' => CompanyExclusionService::computeSuspects()]);
    }

    private function list(): array
    {
        $marks = DB::table(CompanyExclusionService::MARKS)->whereNull('reverted_at')
            ->groupBy('exclusion_id')->pluck(DB::raw('COUNT(*)'), 'exclusion_id');

        return DB::table(self::TABLE)->orderBy('id')->get()->map(fn ($e) => $this->api($e, (int) ($marks[$e->id] ?? 0)))->all();
    }

    private function row(int $id): array
    {
        $e = $this->find($id);

        return $this->api($e, DB::table(CompanyExclusionService::MARKS)->where('exclusion_id', $id)->whereNull('reverted_at')->count());
    }

    private function api(object $e, int $marked): array
    {
        return [
            'id' => (int) $e->id, 'company' => $e->company, 'match_mode' => $e->match_mode, 'source' => $e->source,
            'reason' => $e->reason, 'notes' => $e->notes, 'is_active' => (bool) $e->is_active, 'origin' => $e->origin,
            'matches_count' => $e->matches_count !== null ? (int) $e->matches_count : null, 'counted_at' => $e->counted_at,
            'marked' => $marked, 'created_by' => $e->created_by,
        ];
    }

    private function find(int $id): object
    {
        return DB::table(self::TABLE)->where('id', $id)->first() ?? abort(404);
    }

    private function validated(Request $request, ?int $current = null): array
    {
        $data = $request->validate([
            'company' => 'required|string|min:3|max:255',
            'match_mode' => ['required', Rule::in(['exact', 'contains'])],
            'source' => 'nullable|string|max:100',
            'reason' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:2000',
            'is_active' => 'boolean',
        ]);
        $data['company'] = trim($data['company']);
        $data['source'] = ($data['source'] ?? '') !== '' ? $data['source'] : null;
        $data['reason'] = ($data['reason'] ?? '') !== '' ? $data['reason'] : 'curso/formación pagada';
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        $duplicate = DB::table(self::TABLE)->where('company', $data['company'])->where('match_mode', $data['match_mode'])
            ->where(fn ($q) => $data['source'] === null ? $q->whereNull('source') : $q->where('source', $data['source']))
            ->when($current, fn ($q) => $q->where('id', '<>', $current))->exists();
        if ($duplicate) {
            abort(response()->json(['message' => 'Esa empresa ya está en la lista.', 'errors' => ['company' => ['Duplicada']]], 422));
        }

        return $data;
    }
}
