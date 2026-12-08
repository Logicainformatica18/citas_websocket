<?php

namespace App\Support;

use App\Models\JobOffer;

/**
 * Texto de la oferta (description) para los scrapers antiguos.
 *
 * Antes solo algunos scrapers guardaban el texto de la API, y solo en requirements (texto normalizado para el
 * matcher). La oferta la crea el primero que la encuentra y, al reencontrarla otro scraper, el texto vacío no se
 * completaba (docs/produccion/nuevos_indicadores/03_descripciones_y_duplicados.md).
 *
 *   - Al crear:        'description' => OfferText::text($apiHtml)
 *   - Al reencontrar:  OfferText::fill($existing, $apiHtml)
 *
 * description guarda el texto con párrafos y viñetas (HtmlText::toPlain), como jobs:import-source. requirements
 * no cambia. Nunca se pisa un texto existente, salvo con $upgrade (un extracto reemplazado por el texto completo
 * de la misma oferta, p. ej. el detalle de reed).
 */
final class OfferText
{
    /** Desde aquí se considera texto completo (no un extracto de búsqueda). */
    public const FULL_MIN_CHARS = 1000;

    /** description es TEXT (64 KB). */
    private const MAX_BYTES = 60000;

    /** Texto plano con saltos de línea, o null si no hay contenido. */
    public static function text(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }
        $plain = HtmlText::toPlain(JobFunctions::asHtml($html));
        if ($plain === null || trim($plain) === '') {
            return null;
        }
        $plain = trim($plain);

        return strlen($plain) > self::MAX_BYTES ? mb_strcut($plain, 0, self::MAX_BYTES, 'UTF-8') : $plain;
    }

    /**
     * Completa description (y las funciones, con la heurística estricta) de una oferta ya guardada.
     *
     * @param  bool  $upgrade  reemplaza un texto más corto que FULL_MIN_CHARS si el nuevo es texto completo
     * @return bool true si cambió algo
     */
    public static function fill(?JobOffer $offer, ?string $html, bool $upgrade = false): bool
    {
        if ($offer === null) {
            return false;
        }
        $text = self::text($html);
        if ($text === null) {
            return false;
        }

        $current = trim((string) $offer->getAttribute('description'));
        $replace = $current === ''
            || ($upgrade && mb_strlen($current) < self::FULL_MIN_CHARS && mb_strlen($text) > mb_strlen($current) && mb_strlen($text) >= self::FULL_MIN_CHARS);
        if (! $replace) {
            return false;
        }

        $changes = ['description' => $text];
        if ($offer->getAttribute('functions') === null) {
            $functions = JobFunctions::fromDescription($text);
            if ($functions['functions'] !== null) {
                $changes += $functions;
            }
        }

        // Sin eventos del modelo: no cambia el título, la clave del título ni la clasificación TI.
        JobOffer::whereKey($offer->getKey())->update($changes);
        $offer->forceFill($changes)->syncOriginalAttributes(array_keys($changes));

        return true;
    }

    /** Funciones para el arreglo de JobOffer::create() a partir del texto (todas null si no hay sección). */
    public static function functions(?string $text): array
    {
        return JobFunctions::fromDescription($text);
    }
}
