<?php

namespace App\Services\JobSources;

use App\Services\JobSources\Sources\ArbeitsagenturSource;
use App\Services\JobSources\Sources\AshbySource;
use App\Services\JobSources\Sources\BlockedPortalSource;
use App\Services\JobSources\Sources\CareerjetSource;
use App\Services\JobSources\Sources\FindworkSource;
use App\Services\JobSources\Sources\HackerNewsSource;
use App\Services\JobSources\Sources\HimalayasSource;
use App\Services\JobSources\Sources\HirelineSource;
use App\Services\JobSources\Sources\InfoJobsSource;
use App\Services\JobSources\Sources\LeverSource;
use App\Services\JobSources\Sources\PersonioSource;
use App\Services\JobSources\Sources\ServirSource;
use App\Services\JobSources\Sources\SmartRecruitersSource;
use App\Services\JobSources\Sources\TheMuseSource;
use App\Services\JobSources\Sources\TorreSource;
use App\Services\JobSources\Sources\WeWorkRemotelySource;
use App\Services\JobSources\Sources\WorkableSource;
use App\Services\JobSources\Sources\WorkingNomadsSource;

/** Fuentes candidatas (fase 1). El orden es el del reporte. */
final class JobSourceRegistry
{
    /** @return array<string, JobSource> */
    public static function all(): array
    {
        $sources = [
            // Perú y Latinoamérica
            BlockedPortalSource::bumeran(),
            BlockedPortalSource::trabajando(),
            new TorreSource(),
            new HirelineSource(),
            BlockedPortalSource::empleosPeru(),
            new ServirSource(),
            BlockedPortalSource::laborum(),
            // ATS con API pública por empresa
            new LeverSource(),
            new AshbySource(),
            new SmartRecruitersSource(),
            new WorkableSource(),
            new PersonioSource(),
            // Internacionales y remotas
            new HimalayasSource(),
            new WeWorkRemotelySource(),
            new WorkingNomadsSource(),
            new TheMuseSource(),
            new FindworkSource(),
            new ArbeitsagenturSource(),
            new HackerNewsSource(),
            new InfoJobsSource(),
            new CareerjetSource(),
        ];

        $out = [];
        foreach ($sources as $s) {
            $out[$s->key()] = $s;
        }

        return $out;
    }

    public static function find(string $key): ?JobSource
    {
        return self::all()[strtolower($key)] ?? null;
    }
}
