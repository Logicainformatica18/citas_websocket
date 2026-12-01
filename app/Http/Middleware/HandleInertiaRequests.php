<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
// app/Http/Middleware/HandleInertiaRequests.php

public function share(Request $request): array
{
    [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

    $user = $request->user()?->loadMissing('roles');

    return [
        ...parent::share($request),
        'name' => config('app.name'),
        'quote' => ['message' => trim($message), 'author' => trim($author)],
        'auth' => [
            'user' => $user,
            'role' => $user?->roles->pluck('name')->first(), // 👈 aquí ya funciona
        ],
        'permissions' => $user
            ? $user->getAllPermissions()->pluck('name')->toArray()
            : [],
        // Contador del menú "Vinculación de cursos" (solo para quien puede administrar).
        // Solo usa 'status': un pendiente que se reemplaza pasa a 'superseded'.
        'pendingCourseLinks' => fn () => $user?->can('administrar')
            ? \App\Models\Syllabus::pendingLink()->count()
            : 0,
        'sidebarOpen' => !$request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        // Semestre actual en hora de Perú: valor por defecto de año y semestre en los indicadores (App\Support\CurrentSemester)
        'currentSemester' => \App\Support\CurrentSemester::toArray(),
    ];
}





}
