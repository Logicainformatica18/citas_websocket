<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Descripción completa de una oferta de reed: GET https://www.reed.co.uk/api/1.0/jobs/{jobId}.
 *
 * La búsqueda (/api/1.0/search) solo trae un extracto de ≈ 450 caracteres en jobDescription; el detalle trae el
 * HTML completo. Misma API key (REED_API_KEY, autenticación básica) y mismas condiciones de uso que la búsqueda.
 * Una petición por oferta, con pausa, solo para ofertas nuevas o sin texto completo.
 */
final class ReedDetail
{
    private const URL = 'https://www.reed.co.uk/api/1.0/jobs/';

    /** Pausa entre peticiones (microsegundos). */
    private const PAUSE_MIN = 250000;
    private const PAUSE_MAX = 600000;

    /** Último código HTTP (para los reportes de los comandos). */
    public static ?int $lastStatus = null;

    /** "reed-57430983" o 57430983 → 57430983. */
    public static function jobId(string|int|null $externalId): ?string
    {
        if ($externalId === null) {
            return null;
        }
        $id = preg_replace('/^reed-/', '', trim((string) $externalId));

        return ctype_digit($id) && $id !== '' ? $id : null;
    }

    /** HTML de la descripción completa, o null (retirada, error o sin key). */
    public static function description(string|int|null $externalId): ?string
    {
        self::$lastStatus = null;
        $id = self::jobId($externalId);
        $key = (string) env('REED_API_KEY');
        if ($id === null || $key === '') {
            return null;
        }

        try {
            // Reintenta solo ante límite de peticiones, error del servidor o conexión; un 404 (aviso retirado) no.
            $res = Http::withBasicAuth($key, '')->timeout(20)
                ->retry(2, 2000, fn ($e) => ! $e instanceof \Illuminate\Http\Client\RequestException
                    || in_array($e->response->status(), [429, 500, 502, 503, 504], true), throw: false)
                ->get(self::URL . $id);
            self::$lastStatus = $res->status();
            $html = $res->successful() ? ($res->json('jobDescription') ?? null) : null;
        } catch (Throwable) {
            self::$lastStatus = 0;
            $html = null;
        } finally {
            usleep(random_int(self::PAUSE_MIN, self::PAUSE_MAX));
        }

        return is_string($html) && trim($html) !== '' ? $html : null;
    }
}
