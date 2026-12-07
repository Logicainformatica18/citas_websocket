<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/**
 * Talento Perú / SERVIR: "Sistema de Difusión de Ofertas Laborales y Prácticas del Sector Público".
 * El listado es HTML (JSF) con 10 convocatorias por página; la ficha ("¡Ver más!") y la paginación
 * son postbacks JSF con ViewState, y las bases completas van en un Word por convocatoria.
 */
class ServirSource extends JobSource
{
    protected int $pauseMs = 1500;

    private const URL = 'https://app.servir.gob.pe/DifusionOfertasExterno/faces/consultas/ofertas_laborales.xhtml';

    public function key(): string { return 'servir'; }
    public function name(): string { return 'Talento Perú (SERVIR)'; }
    public function region(): string { return 'Perú (sector público)'; }
    public function descriptionMode(): string { return 'detail'; }

    public function access(): array
    {
        return [
            'type' => 'Scraping',
            'key' => 'No',
            'limits' => 'Sin API ni robots.txt; datos públicos del Estado. Paginación y ficha por postback JSF (ViewState): pausas de 1,5 s',
            'pagination' => 'Postback JSF (≈266 páginas de 10 convocatorias, todos los rubros)',
            'docs' => self::URL,
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $res = $this->get(self::URL);
        if (! $res || ! $res->ok()) {
            return [];
        }
        $text = html_entity_decode(strip_tags(preg_replace('~<(script|style)\b.*?</\1>~is', '', str_replace(['<br', '</div>', '</span>', '</td>', '</p>'], ["\n<br", "</div>\n", "</span>\n", "</td>\n", "</p>\n"], $res->body()))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($l) => $l !== ''));

        if (preg_match('~Página \d+ de (\d+)~u', $text, $pg)) {
            $this->note("Listado completo: {$pg[1]} páginas de 10 convocatorias (todos los rubros; la página 1 son las más recientes)");
        }

        $out = [];
        // Cada convocatoria: PUESTO, ENTIDAD, "Ubicación:", lugar, …, "Número de Convocatoria:", n, …, "Remuneración:", S/., "Fecha Inicio de Publicación:", fecha
        foreach ($lines as $i => $line) {
            if ($line !== 'Ubicación:' || ! isset($lines[$i - 2], $lines[$i + 1])) {
                continue;
            }
            $block = implode("\n", array_slice($lines, $i, 16));
            $get = fn (string $label) => preg_match('~' . $label . '\s*\n([^\n]+)~u', $block, $m) ? trim($m[1]) : null;
            $title = $lines[$i - 2];
            $location = trim($lines[$i + 1] . ' ' . ($lines[$i + 2] ?? ''), ' -');
            $out[] = $this->offer([
                'external_id' => $get('Número de Convocatoria:') . '|' . $title,
                'title' => $title,
                'company' => $lines[$i - 1],
                'location' => preg_replace('~\s*-\s*~', ' - ', $location),
                'country' => 'Perú',
                'published_at' => ($d = $get('Publicación:')) ? self::date(str_replace('/', '-', $d)) : null,
                'url' => self::URL,
                'salary' => $get('Remuneración:'),
                'description' => null,
                'description_full' => false,
            ]);
            if (count($out) >= $limit) {
                break;
            }
        }
        $this->note('Sin descripción en el listado: perfil y funciones están en la ficha (postback JSF) y en el Word de bases');

        return $out;
    }
}
