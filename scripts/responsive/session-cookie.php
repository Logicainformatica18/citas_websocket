<?php

/**
 * Solo local (pruebas responsive con Playwright): crea una sesión autenticada para un usuario con el permiso
 * "administrar" y escribe la cookie cifrada en JSON (formato storageState de Playwright). No toca datos de negocio:
 * solo inserta una fila en la tabla de sesiones. Se niega a correr si APP_ENV no es local.
 *
 *   php scripts/responsive/session-cookie.php [salida.json]
 */

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;

if (! app()->environment('local')) {
    fwrite(STDERR, "Solo en APP_ENV=local\n");
    exit(1);
}

$user = User::permission('administrar')->orderBy('id')->first() ?? User::orderBy('id')->first();
if (! $user) {
    fwrite(STDERR, "No hay usuarios\n");
    exit(1);
}

$session = app('session.store'); // la misma instancia que usa el guard web
$session->start();
Auth::guard('web')->login($user);
$session->put('_token', $session->token());
$session->save();

$name = config('session.cookie');
$value = Crypt::encrypt(CookieValuePrefix::create($name, Crypt::getKey()) . $session->getId(), false);
$host = parse_url(config('app.url'), PHP_URL_HOST);

$state = ['cookies' => [[
    'name' => $name, 'value' => $value, 'domain' => $host, 'path' => '/', 'expires' => time() + 86400,
    'httpOnly' => true, 'secure' => str_starts_with(config('app.url'), 'https'), 'sameSite' => 'Lax',
]], 'origins' => []];

$out = $argv[1] ?? __DIR__ . '/.auth.json';
file_put_contents($out, json_encode($state, JSON_PRETTY_PRINT));
echo "Sesión de {$user->email} (id {$user->id}) en {$out}\n";
