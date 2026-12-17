<?php

namespace App\Services\Vera;

use App\Support\CurrentSemester;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Instrucciones con las que VERA escribe su SQL (database/data/ai_prompts/vera_sql_v2.txt) y reglas de su chat. */
final class VeraPrompt
{
    public const FILE = 'database/data/ai_prompts/vera_sql_v2.txt';

    /** Añadido a las instrucciones del chat que no consulta la base. */
    public const NO_FIGURES = 'En este modo NO consultas la base de datos. No des cifras, porcentajes, conteos ni rankings del Observatorio, '
        . 'aunque te los pidan o aparezcan antes en la conversación. Si la pregunta los necesita, dilo y sugiere elegir una de las consultas '
        . 'que aparecen al escribir o revisar los indicadores del menú.';

    /** Columnas que no aportan a una consulta y alargan el prompt. */
    private const SKIP = ['created_at', 'updated_at', 'description', 'requirements', 'functions', 'functions_headline', 'functions_origin', 'benefits',
        'skills', 'certifications', 'url', 'application_url', 'application_type', 'external_id', 'vacancy_key', 'search_query'];

    public static function sql(): string
    {
        ['year' => $year, 'period' => $period] = CurrentSemester::current();
        $countries = Cache::remember('vera_sql:countries', now()->addDay(), fn () => DB::table('vera_job_offers')
            ->whereNotNull('country')->where('country', '<>', '')->groupBy('country')->orderBy('country')->pluck('country')->implode(', '));
        $schema = Cache::remember('vera_sql:schema', now()->addHours(6), fn () => collect([...VeraViews::names(), ...VeraSql::TABLES])
            ->filter(fn ($t) => Schema::hasTable($t) || Schema::hasView($t))
            ->map(fn ($t) => $t . '(' . implode(', ', array_diff(Schema::getColumnListing($t), self::SKIP)) . ')')->implode("\n"));

        return strtr((string) file_get_contents(base_path(self::FILE)), [
            '{{SEMESTRE}}' => "{$year}-{$period}", '{{PAISES}}' => $countries, '{{ESQUEMA}}' => $schema,
        ]);
    }
}
