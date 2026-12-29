<?php

namespace App\Http\Controllers;

use App\Services\JobRoles\AssignmentEstimate;
use App\Services\JobRoles\RoleCatalog;
use App\Services\JobRoles\RoleCatalogExcel;
use App\Services\JobRoles\RoleReclassifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Pestaña "Catálogo de roles" del módulo Clasificación con IA (PLAN_RANKINGS.md, Bloque 12): lista, Excel de
 * revisión (descargar → revisar → cargar → ver cambios → aplicar) y el último costo estimado de la asignación.
 */
class JobRoleCatalogController extends Controller
{
    public function index()
    {
        return response()->json([
            'stats' => RoleCatalog::stats(),
            'rows' => RoleCatalog::rows(),
            'kinds' => RoleCatalog::KINDS,
            'estimate' => Cache::get(AssignmentEstimate::CACHE_KEY),
        ]);
    }

    public function download()
    {
        $path = storage_path('app/catalogo_roles_' . Str::random(8) . '.xlsx');
        RoleCatalogExcel::export($path);

        return response()->download($path, 'catalogo_roles_' . now()->setTimezone('America/Lima')->format('Y-m-d') . '.xlsx')->deleteFileAfterSend();
    }

    /** Lee el Excel revisado y devuelve los cambios; no aplica nada. */
    public function preview(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx|max:5120']);
        try {
            $rows = RoleCatalogExcel::parse($request->file('file')->getRealPath());
        } catch (\Throwable $e) {
            return response()->json(['message' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo leer el archivo. ¿Es el Excel descargado del módulo?'], 422);
        }
        $token = Str::random(32);
        Cache::put("job_roles:upload:{$token}", ['user' => $request->user()->id, 'rows' => $rows], now()->addMinutes(30));

        $diff = RoleCatalog::diff($rows);

        return response()->json(['token' => $token, 'reclasificar' => RoleReclassifier::planFor($diff)] + self::summary($diff));
    }

    /** Aplica los cambios de un Excel ya revisado (se vuelve a comparar con el catálogo actual). */
    public function apply(Request $request)
    {
        $data = $request->validate(['token' => 'required|string|size:32']);
        $upload = Cache::get("job_roles:upload:{$data['token']}");
        if (! $upload || $upload['user'] !== $request->user()->id) {
            return response()->json(['message' => 'La carga expiró: vuelve a subir el Excel.'], 422);
        }
        $diff = RoleCatalog::diff($upload['rows']);
        if ($diff['errores'] !== []) {
            return response()->json(['message' => 'El Excel tiene filas con errores: corrígelas y vuelve a cargarlo.'] + self::summary($diff), 422);
        }
        $res = RoleCatalog::apply($diff, 'excel', (string) ($request->user()->name ?? $request->user()->email ?? 'usuario'));
        Cache::forget("job_roles:upload:{$data['token']}");

        return response()->json(['message' => "Listo: {$res['creados']} roles nuevos y {$res['actualizados']} actualizados." . self::reclassifyText($res['reclasificar'])] + $res);
    }

    private static function reclassifyText(array $r): string
    {
        $n = $r['titulos'] + $r['ofertas'];
        if ($n === 0) {
            return '';
        }

        return $r['encolado'] ? " La IA está reclasificando {$n} títulos afectados; las cifras se actualizan solas al terminar."
            : " Hay {$n} títulos por reclasificar, pero {$r['motivo']}: se hará en la próxima carga diaria con la IA encendida.";
    }

    private static function summary(array $diff): array
    {
        $labels = ['name' => 'Nombre', 'family' => 'Familia', 'kind' => 'Tipo', 'career_id' => 'Carrera principal',
            'career2_id' => 'Carrera secundaria', 'description' => 'Qué hace', 'examples' => 'Títulos de ejemplo',
            'status' => 'Estado', 'review_note' => 'Comentario'];
        $careers = \Illuminate\Support\Facades\DB::table('careers')->pluck('name', 'id')->all();
        $show = function (string $f, $v) use ($careers) {
            return match ($f) {
                'career_id', 'career2_id' => $v ? ($careers[$v] ?? $v) : '—',
                'kind' => RoleCatalog::KINDS[$v] ?? $v,
                'status' => RoleCatalog::STATUSES[$v] ?? $v,
                default => ($v === null || $v === '') ? '—' : Str::limit((string) $v, 140),
            };
        };

        return [
            'nuevos' => array_map(fn ($n) => ['row' => $n['row'], 'name' => $n['name'], 'career' => $show('career_id', $n['career_id'] ?? null), 'kind' => $show('kind', $n['kind'])], $diff['nuevos']),
            'cambios' => array_map(fn ($c) => ['id' => $c['id'], 'row' => $c['row'], 'name' => $c['name'], 'changes' => array_map(
                fn ($f, $v) => ['field' => $labels[$f] ?? $f, 'old' => $show($f, $v['old']), 'new' => $show($f, $v['new'])],
                array_keys($c['changes']), $c['changes'])], $diff['cambios']),
            'sin_cambios' => $diff['sin_cambios'],
            'errores' => $diff['errores'],
        ];
    }
}
