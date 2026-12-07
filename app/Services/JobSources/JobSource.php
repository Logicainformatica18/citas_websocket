<?php

namespace App\Services\JobSources;

use App\Models\ScrapingSource;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Fuente candidata de ofertas laborales (API, RSS o página web).
 *
 * Cada fuente devuelve ofertas ya normalizadas a los campos de job_offers (ver offer()) y registra
 * cada petición HTTP (código, tiempo, bloqueo) para el comando de prueba jobs:test-source.
 * No escribe en la base: la integración (fase 2) reutilizará search() desde los comandos de importación.
 */
abstract class JobSource
{
    /** User-Agent genérico: no identifica a la institución ni a personas. */
    public const USER_AGENT = 'Mozilla/5.0 (compatible; JobMarketResearch/1.0)';

    /** Pausa entre peticiones a la misma fuente (ms). */
    protected int $pauseMs = 400;

    /** @var array<int, array{method: string, url: string, status: int, ms: int, blocked: ?string, error: ?string}> */
    protected array $calls = [];

    /** @var array<int, string> Observaciones de la corrida (empresas sin ofertas, campos ausentes…). */
    protected array $notes = [];

    /** Clave corta para la línea de comandos (jobs:test-source lever). */
    abstract public function key(): string;

    /** Nombre visible (también el valor de job_offers.source en la fase 2). */
    abstract public function name(): string;

    /** País o región que cubre. */
    abstract public function region(): string;

    /**
     * Acceso y condiciones de uso.
     *
     * @return array{type: string, key: string, limits: string, pagination: string, docs: string, terms?: string}
     *   type: 'API libre' | 'API con key' | 'RSS' | 'Scraping'
     */
    abstract public function access(): array;

    /**
     * Dónde viene la descripción: 'listing' (completa en el listado), 'detail' (hay que entrar al detalle;
     * search() ya lo hace), 'excerpt' (solo extracto) o 'none'.
     */
    abstract public function descriptionMode(): string;

    /**
     * Busca ofertas. $country es un código ISO-2 opcional (la fuente lo usa si lo admite).
     *
     * @return array<int, array<string, mixed>> ofertas normalizadas con offer()
     */
    abstract public function search(string $query, ?string $country, int $limit): array;

    public function calls(): array
    {
        return $this->calls;
    }

    public function notes(): array
    {
        return $this->notes;
    }

    public function reset(): void
    {
        $this->calls = [];
        $this->notes = [];
    }

    /* ------------------------------------------------------------------ HTTP */

    protected function get(string $url, array $query = [], array $headers = [], int $timeout = 25): ?Response
    {
        return $this->send('GET', $url, $query, $headers, $timeout);
    }

    protected function postJson(string $url, array $body, array $headers = [], int $timeout = 25): ?Response
    {
        return $this->send('POST', $url, $body, $headers, $timeout);
    }

    private function send(string $method, string $url, array $data, array $headers, int $timeout): ?Response
    {
        if ($this->calls !== []) {
            usleep($this->pauseMs * 1000);
        }

        $started = microtime(true);
        $entry = ['method' => $method, 'url' => $url, 'status' => 0, 'ms' => 0, 'blocked' => null, 'error' => null];

        try {
            $request = Http::withHeaders(array_merge(['User-Agent' => self::USER_AGENT, 'Accept-Language' => 'es,en;q=0.8'], $headers))
                ->timeout($timeout)
                ->retry(2, 800, fn (Throwable $e) => ! $e instanceof \Illuminate\Http\Client\RequestException
                    || in_array($e->response?->status(), [429, 502, 503, 504], true), throw: false);

            $response = $method === 'GET' ? $request->get($url, $data) : $request->asJson()->post($url, $data);

            $entry['status'] = $response->status();
            $entry['blocked'] = self::detectBlock($response);
        } catch (Throwable $e) {
            $response = null;
            $entry['error'] = mb_substr($e->getMessage(), 0, 160);
        }

        $entry['ms'] = (int) round((microtime(true) - $started) * 1000);
        $this->calls[] = $entry;

        return $response;
    }

    /** Bloqueo típico: 401/403/429 o páginas de Cloudflare / captcha. */
    public static function detectBlock(Response $response): ?string
    {
        $status = $response->status();
        $body = mb_strtolower(mb_substr($response->body(), 0, 20000));
        $server = mb_strtolower((string) $response->header('Server'));

        if (str_contains($body, 'cf-chl') || str_contains($body, 'challenge-platform') || ($status === 403 && str_contains($server, 'cloudflare'))) {
            return 'Cloudflare';
        }
        if (str_contains($body, 'captcha') && $status >= 400) {
            return 'captcha';
        }

        return match (true) {
            $status === 401 => '401 sin credenciales',
            $status === 403 => '403 prohibido',
            $status === 429 => '429 límite de uso',
            default => null,
        };
    }

    /* --------------------------------------------------------------- helpers */

    /**
     * Oferta normalizada (mismos campos que job_offers).
     *
     * @param  array<string, mixed>  $f
     */
    protected function offer(array $f): array
    {
        $description = isset($f['description']) && is_string($f['description']) && trim($f['description']) !== ''
            ? $f['description'] : null;

        return [
            'external_id'      => isset($f['external_id']) ? (string) $f['external_id'] : null,
            'title'            => self::clean($f['title'] ?? null),
            'company'          => self::clean($f['company'] ?? null),
            'location'         => self::clean($f['location'] ?? null),
            'country'          => self::clean($f['country'] ?? null),
            'published_at'     => $f['published_at'] ?? null,
            'url'              => $f['url'] ?? null,
            'modality'         => self::clean($f['modality'] ?? null),
            'salary'           => self::clean($f['salary'] ?? null),
            'experience_level' => self::clean($f['experience_level'] ?? null),
            'description'      => $description,
            // true: la fuente entrega el texto completo; false: extracto; null: se decide por largo
            'description_full' => $f['description_full'] ?? null,
            // funciones o requisitos en campos propios de la fuente (Lever "lists", SmartRecruiters "qualifications")
            'functions_field'    => self::clean($f['functions_field'] ?? null),
            'requirements_field' => self::clean($f['requirements_field'] ?? null),
        ];
    }

    protected static function clean(mixed $v): ?string
    {
        if (is_array($v)) {
            $v = implode(', ', array_filter(array_map(fn ($x) => is_scalar($x) ? trim((string) $x) : null, $v)));
        }
        if (! is_scalar($v)) {
            return null;
        }
        $v = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $v), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $v === '' ? null : $v;
    }

    protected static function salary(mixed $min, mixed $max, ?string $currency = null, ?string $period = null): ?string
    {
        $min = is_numeric($min) && $min > 0 ? (float) $min : null;
        $max = is_numeric($max) && $max > 0 ? (float) $max : null;
        if ($min === null && $max === null) {
            return null;
        }
        $fmt = fn (?float $n) => $n === null ? '?' : number_format($n, 0, '.', ',');

        return trim(($currency ? $currency . ' ' : '') . $fmt($min) . ($max !== null && $max !== $min ? ' – ' . $fmt($max) : '') . ($period ? " / {$period}" : ''));
    }

    protected static function fromTimestamp(mixed $ts, bool $millis = false): ?string
    {
        if (! is_numeric($ts) || $ts <= 0) {
            return null;
        }

        return date('Y-m-d H:i:s', (int) ($millis ? $ts / 1000 : $ts));
    }

    protected static function date(mixed $s): ?string
    {
        if (! is_string($s) || trim($s) === '') {
            return null;
        }
        $t = strtotime($s);

        return $t ? date('Y-m-d H:i:s', $t) : null;
    }

    /** Coincidencia simple de la consulta en título o etiquetas (para fuentes sin búsqueda propia). */
    protected static function matchesQuery(string $query, ?string ...$texts): bool
    {
        $q = mb_strtolower(trim($query));
        if ($q === '') {
            return true;
        }
        $hay = mb_strtolower(implode(' ', array_filter($texts)));
        foreach (preg_split('/\s+/', $q) as $word) {
            if ($word !== '' && str_contains($hay, $word)) {
                return true;
            }
        }

        return false;
    }

    /**
     * API key guardada en administración (tabla scraping_sources, columna api_key), buscando por nombre.
     * Sin variables nuevas en .env.
     */
    protected function storedKey(?string $name = null): ?string
    {
        try {
            if (! Schema::hasTable('scraping_sources')) {
                return null;
            }
            $key = ScrapingSource::where('name', $name ?? $this->name())->value('api_key');
        } catch (Throwable) {
            return null;
        }

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    protected function note(string $text): void
    {
        $this->notes[] = $text;
    }
}
