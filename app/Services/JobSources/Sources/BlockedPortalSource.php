<?php

namespace App\Services\JobSources\Sources;

use App\Services\JobSources\JobSource;

/**
 * Portales sin API pública cuyo contenido no está en el HTML (aplicaciones de una sola página) o que
 * protegen su API con Cloudflare: Bumeran, Laborum, Trabajando.com y Empleos Perú.
 *
 * La prueba hace UNA petición normal (sin cabeceras de navegador ni cookies) a la página de búsqueda y,
 * si se conoce, al endpoint que usa la propia web, y registra qué responde. No intenta sortear bloqueos.
 */
class BlockedPortalSource extends JobSource
{
    /**
     * @param  array{key: string, name: string, region: string, page: string, api?: array{url: string, body: array, headers?: array}, why: string, docs: string}  $cfg
     */
    public function __construct(private array $cfg) {}

    public static function bumeran(): self
    {
        return new self([
            'key' => 'bumeran', 'name' => 'Bumeran', 'region' => 'Perú (y AR, EC, PA, MX con otros dominios)',
            'page' => 'https://www.bumeran.com.pe/empleos-busqueda-developer.html',
            'api' => ['url' => 'https://www.bumeran.com.pe/api/avisos/searchV2?pageSize=20&page=0', 'body' => ['filtros' => [], 'query' => 'developer'], 'headers' => ['x-site-id' => 'BMPE']],
            'why' => 'La página es una aplicación React sin avisos en el HTML; su API interna está detrás de Cloudflare (403 con desafío). Sin API pública ni feed para terceros',
            'docs' => 'https://www.bumeran.com.pe/robots.txt',
        ]);
    }

    public static function laborum(): self
    {
        return new self([
            'key' => 'laborum', 'name' => 'Laborum', 'region' => 'Chile',
            'page' => 'https://www.laborum.cl/empleos-busqueda-developer.html',
            'api' => ['url' => 'https://www.laborum.cl/api/avisos/searchV2?pageSize=20&page=0', 'body' => ['filtros' => [], 'query' => 'developer'], 'headers' => ['x-site-id' => 'BMCL']],
            'why' => 'Misma plataforma que Bumeran (Jobint/Navent): HTML sin avisos y API interna detrás de Cloudflare',
            'docs' => 'https://www.laborum.cl/robots.txt',
        ]);
    }

    public static function trabajando(): self
    {
        return new self([
            'key' => 'trabajando', 'name' => 'Trabajando.com', 'region' => 'Chile (trabajando.pe redirige)',
            'page' => 'https://www.trabajando.cl/trabajo-empleo/developer',
            'why' => 'Aplicación Nuxt: el listado se carga desde una API interna (internalbastionapiecs.trabajando.com:8080) no expuesta ni documentada; el HTML no trae avisos ni JSON-LD',
            'docs' => 'https://www.trabajando.cl/robots.txt',
        ]);
    }

    public static function empleosPeru(): self
    {
        return new self([
            'key' => 'empleosperu', 'name' => 'Empleos Perú (MTPE)', 'region' => 'Perú',
            'page' => 'https://mtpe-candidatos.empleosperu.gob.pe/search-jobs',
            'why' => 'Dos aplicaciones Angular (portal-mtpe y mtpe-candidatos) sin avisos en el HTML; el endpoint de búsqueda se configura en tiempo de ejecución y no está documentado; el portal usa reCAPTCHA y parte de las ofertas son solo para usuarios registrados',
            'docs' => 'https://www.empleosperu.gob.pe/portal-mtpe/',
        ]);
    }

    public function key(): string { return $this->cfg['key']; }
    public function name(): string { return $this->cfg['name']; }
    public function region(): string { return $this->cfg['region']; }
    public function descriptionMode(): string { return 'none'; }

    public function access(): array
    {
        return [
            'type' => 'Scraping',
            'key' => 'No hay API pública',
            'limits' => $this->cfg['why'],
            'pagination' => '—',
            'docs' => $this->cfg['docs'],
        ];
    }

    public function search(string $query, ?string $country, int $limit): array
    {
        $page = $this->get($this->cfg['page']);
        if ($page?->ok()) {
            $html = $page->body();
            $hasJsonLd = str_contains($html, '"JobPosting"');
            $this->note('Página de búsqueda: HTTP 200, ' . number_format(strlen($html)) . ' bytes, ' . ($hasJsonLd ? 'con' : 'sin') . ' JSON-LD JobPosting');
        }
        if (isset($this->cfg['api'])) {
            $api = $this->postJson($this->cfg['api']['url'], $this->cfg['api']['body'], $this->cfg['api']['headers'] ?? []);
            $this->note('API de la propia web: HTTP ' . ($api?->status() ?? 'sin respuesta') . ($api && ($b = self::detectBlock($api)) ? " ({$b})" : ''));
        }
        $this->note($this->cfg['why']);

        return [];
    }
}
