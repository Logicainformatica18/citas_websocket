<?php

namespace App\Services\JobOffers;

use App\Services\AiClassification\TitleKey;
use App\Services\Indicators\IndicatorScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marca como duplicadas (job_offers.duplicate_of_id) las filas que son la misma vacante de la misma empresa
 * publicada en varias regiones o por varias fuentes. No borra filas: las marcadas siguen en el módulo Empleos
 * y solo dejan de contar en los indicadores (IndicatorScope).
 *
 * Grupo = mismo vacancy_key (empresa + título sin región, ver VacancyKey). Dentro del grupo, ordenado por fecha
 * (published_at o, si falta, created_at), la primera fila es la canónica de un tramo de ±DAYS días; otra fila del
 * tramo se marca si su título difiere solo por la región ("- US Remote" / "- EMEA Remote") o si viene de otra
 * fuente. Mismo título y misma fuente con distinto id NO se marca (pueden ser vacantes distintas, p. ej. por ciudad).
 * Las filas no_ti no participan (no cuentan de todos modos y no deben ser canónicas).
 * Recalcula siempre: si cambia la canónica, las marcas viejas se corrigen.
 */
final class DuplicateMarker
{
    public const DAYS = 10;

    /** @var array<string, int> */
    public array $stats = ['claves' => 0, 'grupos' => 0, 'marcadas' => 0, 'desmarcadas' => 0];

    /** @var array<string, int> fuente => filas marcadas en esta corrida */
    public array $bySource = [];

    public function __construct(private readonly bool $dryRun = false)
    {
    }

    public static function available(): bool
    {
        static $ok = null;

        return $ok ??= Schema::hasColumn('job_offers', 'vacancy_key') && Schema::hasColumn('job_offers', 'duplicate_of_id');
    }

    /** Completa vacancy_key en las filas que no la tienen ('' = sin empresa o sin título). Devuelve cuántas. Escribe siempre. */
    public function backfill(int $chunk = 2000, ?callable $progress = null): int
    {
        $done = 0;
        $lastId = 0;
        while (true) {
            $rows = DB::table('job_offers')->whereNull('vacancy_key')->where('id', '>', $lastId)
                ->orderBy('id')->limit($chunk)->get(['id', 'company', 'title']);
            if ($rows->isEmpty()) {
                break;
            }
            $byKey = [];
            foreach ($rows as $r) {
                $byKey[VacancyKey::key($r->company, $r->title)][] = $r->id;
            }
            // vacancy_key es un dato derivado (no cambia los indicadores): se escribe también en dry-run
            foreach ($byKey as $key => $ids) {
                DB::table('job_offers')->whereIn('id', $ids)->update(['vacancy_key' => $key]);
            }
            $done += $rows->count();
            $lastId = (int) $rows->last()->id;
            $progress && $progress($done);
        }
        $this->stats['claves'] = $done;

        return $done;
    }

    /**
     * Recalcula las marcas de los grupos indicados (o de todos los grupos con más de una fila).
     *
     * @param  array<int, string>|null  $keys
     */
    public function mark(?array $keys = null): void
    {
        $keys ??= DB::table('job_offers')->where('vacancy_key', '!=', '')->whereNotNull('vacancy_key')
            ->groupBy('vacancy_key')->havingRaw('COUNT(*) > 1')->pluck('vacancy_key')->all();
        $keys = array_values(array_filter($keys, fn ($k) => is_string($k) && $k !== ''));

        foreach (array_chunk($keys, 500) as $chunk) {
            $rows = DB::table('job_offers')->whereIn('vacancy_key', $chunk)
                ->get(['id', 'vacancy_key', 'source', 'title', 'ti_status', 'duplicate_of_id', 'published_at', 'created_at'])
                ->groupBy('vacancy_key');
            foreach ($rows as $group) {
                $this->markGroup($group->all());
            }
        }

        if (! $this->dryRun && ($this->stats['marcadas'] + $this->stats['desmarcadas']) > 0) {
            IndicatorScope::bumpCacheVersion();
        }
    }

    /** @param  array<int, object>  $rows */
    private function markGroup(array $rows): void
    {
        $this->stats['grupos']++;
        $date = fn ($r) => strtotime((string) ($r->published_at ?? $r->created_at)) ?: 0;
        usort($rows, fn ($a, $b) => [$date($a), $a->id] <=> [$date($b), $b->id]);

        $want = [];
        $canon = null;
        foreach ($rows as $r) {
            $want[$r->id] = null;
            if (($r->ti_status ?? null) === 'no_ti') {
                continue;
            }
            if ($canon === null || $date($r) - $date($canon) > self::DAYS * 86400) {
                $canon = $r;

                continue;
            }
            $regionVariant = TitleKey::normalize((string) $r->title) !== TitleKey::normalize((string) $canon->title);
            if ($regionVariant || $r->source !== $canon->source) {
                $want[$r->id] = (int) $canon->id;
            }
        }

        foreach ($rows as $r) {
            $current = $r->duplicate_of_id !== null ? (int) $r->duplicate_of_id : null;
            if ($current === $want[$r->id]) {
                continue;
            }
            if ($want[$r->id] !== null) {
                $this->stats['marcadas']++;
                $this->bySource[$r->source ?? '—'] = ($this->bySource[$r->source ?? '—'] ?? 0) + 1;
            } else {
                $this->stats['desmarcadas']++;
            }
            if (! $this->dryRun) {
                DB::table('job_offers')->where('id', $r->id)->update(['duplicate_of_id' => $want[$r->id]]);
            }
        }
    }
}
