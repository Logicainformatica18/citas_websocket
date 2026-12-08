<?php

namespace App\Console\Commands\JobOffers;

use App\Models\JobOffer;
use App\Support\OfferText;
use App\Support\ReedDetail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Recupera el texto completo (description) de ofertas ya guardadas que siguen publicadas.
 *
 *   reed:      GET /api/1.0/jobs/{id} por oferta sin texto completo (un aviso dura ≈ 4-6 semanas).
 *   arbeitnow: la API no consulta por id: recorre el listado vigente (/api/job-board-api?page=N) y cruza por
 *              external_id (slug) con las ofertas sin description.
 *
 * Solo llena description vacía (o reemplaza un extracto de menos de 1 000 caracteres por el texto completo de la
 * misma oferta) y las funciones vacías; nunca borra. Reanudable: una oferta de reed sin detalle (retirada) no se
 * vuelve a pedir en 30 días (--retry para pedirla igual). No está en jobs:run-all.
 *
 *   php artisan offers:backfill-text reed --since=2026-10-20 --limit=3000
 *   php artisan offers:backfill-text arbeitnow --pages=200 --dry-run
 */
class BackfillOfferTextCommand extends Command
{
    protected $signature = 'offers:backfill-text
        {fuente : reed | arbeitnow}
        {--since= : Solo ofertas publicadas desde esta fecha (por defecto, hace 45 días)}
        {--limit=2000 : reed: máximo de peticiones de detalle en esta corrida}
        {--pages=300 : arbeitnow: máximo de páginas del listado}
        {--include-no-ti : Incluir las ofertas no TI (por defecto se omiten)}
        {--retry : reed: vuelve a pedir las ofertas que antes no tenían detalle}
        {--dry-run : Descarga y cuenta, sin guardar}';

    protected $description = 'Recupera la descripción completa de ofertas aún publicadas de reed (detalle por id) y Arbeitnow (listado vigente)';

    private const SKIP_DAYS = 30;

    public function handle(): int
    {
        $since = $this->option('since') ?: now()->subDays(45)->toDateString();

        return match (strtolower((string) $this->argument('fuente'))) {
            'reed' => $this->reed($since),
            'arbeitnow' => $this->arbeitnow($since),
            default => $this->fail('Fuente no soportada: usa reed o arbeitnow'),
        };
    }

    /** Ofertas de la fuente sin texto completo, publicadas desde $since. */
    private function pending(string $source, string $since)
    {
        $q = JobOffer::query()->where('source', $source)
            ->where('published_at', '>=', $since)
            ->whereRaw('COALESCE(CHAR_LENGTH(description), 0) < ?', [OfferText::FULL_MIN_CHARS]);
        if (! $this->option('include-no-ti')) {
            $q->where('ti_status', '<>', 'no_ti');
        }

        return $q;
    }

    private function reed(string $since): int
    {
        if ((string) env('REED_API_KEY') === '') {
            $this->error('Falta REED_API_KEY en el .env (la misma de los scrapers de reed).');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $offers = $this->pending('reed', $since)->orderByDesc('published_at')->get(['id', 'external_id', 'description', 'functions']);
        $total = $offers->count();
        if (! $this->option('retry')) {
            $offers = $offers->reject(fn ($o) => Cache::has(self::skipKey($o->id)))->values();
        }
        $skipped = $total - $offers->count();
        $offers = $offers->take(max(1, (int) $this->option('limit')))->values();
        $this->info("reed: {$total} ofertas sin texto completo desde {$since}; se omiten {$skipped} ya revisadas; se piden {$offers->count()}" . ($dry ? ' (en seco)' : ''));

        $stats = ['completadas' => 0, 'con_funciones' => 0, 'sin_detalle' => 0];
        $codes = [];
        $bar = $this->output->createProgressBar($offers->count());
        foreach ($offers as $offer) {
            $html = ReedDetail::description($offer->external_id);
            $code = (string) (ReedDetail::$lastStatus ?? 'sin id');
            $codes[$code] = ($codes[$code] ?? 0) + 1;
            $text = OfferText::text($html);
            if ($text === null || mb_strlen($text) <= mb_strlen(trim((string) $offer->description))) {
                $stats['sin_detalle']++;
                if (! $dry) {
                    Cache::put(self::skipKey($offer->id), $code, now()->addDays(self::SKIP_DAYS));
                }
            } else {
                $hadFunctions = $offer->functions !== null;
                if (! $dry && OfferText::fill($offer, $html, upgrade: true)) {
                    $stats['completadas']++;
                    $stats['con_funciones'] += ! $hadFunctions && $offer->functions !== null ? 1 : 0;
                } elseif ($dry) {
                    $stats['completadas']++;
                }
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();
        ksort($codes);
        $this->table(['Resultado', 'Ofertas'], array_merge(
            array_map(fn ($k, $v) => [$k, $v], array_keys($stats), $stats),
            array_map(fn ($k, $v) => ["HTTP {$k}", $v], array_keys($codes), $codes),
        ));

        return self::SUCCESS;
    }

    private function arbeitnow(string $since): int
    {
        $dry = (bool) $this->option('dry-run');
        $pending = $this->pending('Arbeitnow', $since)->pluck('id', 'external_id')->all();
        $this->info('Arbeitnow: ' . count($pending) . " ofertas sin texto completo desde {$since}; recorriendo el listado vigente" . ($dry ? ' (en seco)' : ''));
        if ($pending === []) {
            return self::SUCCESS;
        }

        $stats = ['paginas' => 0, 'avisos_vistos' => 0, 'coinciden' => 0, 'completadas' => 0, 'con_funciones' => 0];
        $maxPages = max(1, (int) $this->option('pages'));
        for ($page = 1; $page <= $maxPages && $pending !== []; $page++) {
            try {
                $res = Http::timeout(25)->retry(2, 3000, throw: false)
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; JobMarketResearch/1.0)'])
                    ->get('https://www.arbeitnow.com/api/job-board-api', ['page' => $page]);
            } catch (Throwable $e) {
                $this->warn("Página {$page}: {$e->getMessage()}");
                break;
            }
            if (! $res->successful()) {
                $this->warn("Página {$page}: HTTP {$res->status()}");
                break;
            }
            $jobs = $res->json('data') ?? [];
            if ($jobs === []) {
                break;
            }
            $stats['paginas']++;
            foreach ($jobs as $job) {
                $stats['avisos_vistos']++;
                $slug = (string) ($job['slug'] ?? '');
                if ($slug === '' || ! isset($pending[$slug])) {
                    continue;
                }
                $stats['coinciden']++;
                $offer = JobOffer::find($pending[$slug], ['id', 'description', 'functions']);
                unset($pending[$slug]);
                if ($dry) {
                    $stats['completadas'] += OfferText::text($job['description'] ?? null) !== null ? 1 : 0;
                    continue;
                }
                $hadFunctions = $offer?->functions !== null;
                if (OfferText::fill($offer, $job['description'] ?? null, upgrade: true)) {
                    $stats['completadas']++;
                    $stats['con_funciones'] += ! $hadFunctions && $offer->functions !== null ? 1 : 0;
                }
            }
            if ($page % 10 === 0) {
                $this->line("… página {$page}: {$stats['completadas']} completadas");
            }
            usleep(random_int(800000, 1500000));
        }
        $this->table(['Resultado', 'Valor'], array_map(fn ($k, $v) => [$k, $v], array_keys($stats), $stats));

        return self::SUCCESS;
    }

    private static function skipKey(int $id): string
    {
        return "offers:backfill-text:reed:sin-detalle:{$id}";
    }
}
