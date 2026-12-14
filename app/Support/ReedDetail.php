<?php

namespace App\Support;

use App\Models\JobOffer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Descripción completa de una oferta de reed: GET https://www.reed.co.uk/api/1.0/jobs/{jobId}.
 *
 * La búsqueda (/api/1.0/search) solo trae un extracto de ≈ 450 caracteres en jobDescription; el detalle trae el
 * HTML completo. Misma API key (REED_API_KEY, autenticación básica) y mismas condiciones de uso que la búsqueda.
 * Una petición por oferta, con pausa, solo para ofertas nuevas o sin texto completo: los scrapers de reed llaman a
 * description() al crear y a refresh() al reencontrar; offers:backfill-text reed recupera lo aún publicado.
 */
final class ReedDetail
{
    private const URL = 'https://www.reed.co.uk/api/1.0/jobs/';

    /** Pausa entre peticiones (microsegundos). */
    private const PAUSE_MIN = 250000;
    private const PAUSE_MAX = 600000;

    /** Una oferta sin detalle (aviso retirado o error) no se vuelve a pedir en estos días. */
    public const SKIP_DAYS = 30;

    /** Último código HTTP (para los reportes de los comandos). */
    public static ?int $lastStatus = null;

    /** Marca compartida con offers:backfill-text: "esta oferta ya se pidió y no tenía detalle". */
    public static function skipKey(int $offerId): string
    {
        return "offers:backfill-text:reed:sin-detalle:{$offerId}";
    }

    /**
     * Oferta reencontrada por un scraper de reed: si aún no tiene el texto completo (menos de
     * OfferText::FULL_MIN_CHARS), pide el detalle y reemplaza el extracto; si no hay detalle, deja el extracto de la
     * búsqueda (solo si description está vacía) y no lo vuelve a pedir en SKIP_DAYS. Las ofertas no_ti no se piden
     * (no cuentan en los indicadores; offers:backfill-text --include-no-ti las cubre si hiciera falta).
     *
     * @return string completa | ya_completa | sin_detalle | omitida
     */
    public static function refresh(?JobOffer $offer, ?string $snippet): string
    {
        if ($offer === null) {
            return 'omitida';
        }
        if (mb_strlen(trim((string) $offer->getAttribute('description'))) >= OfferText::FULL_MIN_CHARS) {
            return 'ya_completa';
        }
        if ($offer->getAttribute('ti_status') === 'no_ti' || Cache::has(self::skipKey((int) $offer->getKey()))) {
            OfferText::fill($offer, $snippet);

            return 'omitida';
        }

        $html = self::description($offer->getAttribute('external_id'));
        if (OfferText::fill($offer, $html, upgrade: true)) {
            return 'completa';
        }
        Cache::put(self::skipKey((int) $offer->getKey()), (string) (self::$lastStatus ?? 'sin id'), now()->addDays(self::SKIP_DAYS));
        OfferText::fill($offer, $snippet);

        return 'sin_detalle';
    }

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
