<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Carbon\Carbon;

class RunAllJobs extends Command
{
    protected $signature = 'jobs:run-all {--sleep=1 : Segundos de pausa entre comandos}';
    protected $description = '🚀 Ejecuta todos los comandos de scraping y carga de datos, mostrando progreso en tiempo real.';

    public function handle()
    {
      $commands = [
    'arbeitnow:languages',   // Fase B: feed clasificado con el matcher
    'arbeitnow:methodologies',
    'arbeitnow:technologies', // Fase 3: feed clasificado con el matcher

    'getonboard:languages',
    'getonboard:methodologies',
    'getonboard:technologies',


 'computrabajo:technologies --country=pe --pages=1',
    'computrabajo:technologies --country=bo --pages=1',
'computrabajo:technologies --country=ar --pages=1',
'computrabajo:technologies --country=uy --pages=1',
'computrabajo:technologies --country=mx --pages=1',
'computrabajo:technologies --country=co --pages=1',
'computrabajo:technologies --country=ec --pages=1',
'computrabajo:technologies --country=ve --pages=1',
'computrabajo:technologies --country=cl --pages=1',

 'computrabajo:languages --pages=1',
'computrabajo:methodologies --pages=1',


 'adzuna:technologies --country=us --pages=1',
    'adzuna:technologies --country=ca --pages=1',
    'adzuna:technologies --country=mx --pages=1',
    'adzuna:technologies --country=br --pages=1',

    'adzuna:technologies --country=es --pages=1',
    'adzuna:technologies --country=fr --pages=1',
    'adzuna:technologies --country=de --pages=1',
    'adzuna:technologies --country=it --pages=1',
    'adzuna:technologies --country=gb --pages=1',
    'adzuna:technologies --country=nl --pages=1',
    'adzuna:technologies --country=ch --pages=1',
    'adzuna:technologies --country=pl --pages=1',

'adzuna:technologies --country=in --pages=1',
'adzuna:technologies --country=sg --pages=1',

'adzuna:technologies --country=za --pages=1',

'adzuna:technologies --country=au --pages=1',
'adzuna:technologies --country=nz --pages=1',


 'adzuna:languages --country=us --pages=1',
'adzuna:languages --country=ca --pages=1',
'adzuna:languages --country=mx --pages=1',
'adzuna:languages --country=br --pages=1',

'adzuna:languages --country=es --pages=1',
'adzuna:languages --country=fr --pages=1',
'adzuna:languages --country=de --pages=1',
'adzuna:languages --country=it --pages=1',
'adzuna:languages --country=gb --pages=1',
'adzuna:languages --country=nl --pages=1',
'adzuna:languages --country=ch --pages=1',
'adzuna:languages --country=pl --pages=1',

'adzuna:languages --country=in --pages=1',
'adzuna:languages --country=sg --pages=1',

'adzuna:languages --country=za --pages=1',

'adzuna:languages --country=au --pages=1',
'adzuna:languages --country=nz --pages=1',


'jooble:languages --country="United States" --pages=1',
'jooble:languages --country="India" --pages=1',
'jooble:languages --country="United Kingdom" --pages=1',
'jooble:languages --country="Germany" --pages=1',
'jooble:languages --country="Spain" --pages=1',
'jooble:languages --country="Canada" --pages=1',
'jooble:languages --country="Italy" --pages=1',
'jooble:languages --country="Mexico" --pages=1',

'jooble:methodologies --country="United States" --pages=1',
'jooble:methodologies --country="India" --pages=1',
'jooble:methodologies --country="United Kingdom" --pages=1',
'jooble:methodologies --country="Germany" --pages=1',
'jooble:methodologies --country="Spain" --pages=1',
'jooble:methodologies --country="Canada" --pages=1',
'jooble:methodologies --country="Italy" --pages=1',
'jooble:methodologies --country="Mexico" --pages=1',

'jooble:technologies --country="United States" --pages=1',
'jooble:technologies --country="India" --pages=1',
'jooble:technologies --country="United Kingdom" --pages=1',
'jooble:technologies --country="Germany" --pages=1',
'jooble:technologies --country="Spain" --pages=1',
'jooble:technologies --country="Canada" --pages=1',
'jooble:technologies --country="Italy" --pages=1',
'jooble:technologies --country="Mexico" --pages=1',

'greenhouse:languages --company=cloudflare',
'greenhouse:languages --company=stripe',
'greenhouse:languages --company=discord',
'greenhouse:languages --company=gitlab',
'greenhouse:languages --company=dropbox',
'greenhouse:languages --company=airbnb',
'greenhouse:languages --company=datadog',
'greenhouse:languages --company=notion',
'greenhouse:languages --company=shopify',
'greenhouse:languages --company=brex',
'greenhouse:languages --company=zoom',
'greenhouse:languages --company=hubspot',
'greenhouse:languages --company=duolingo',
'greenhouse:languages --company=figma',
'greenhouse:languages --company=reddit',

// 🌱 Startups tech
'greenhouse:languages --company=rippling',
'greenhouse:languages --company=deel',
'greenhouse:languages --company=ramp',
'greenhouse:languages --company=mercury',
'greenhouse:languages --company=wise',
'greenhouse:languages --company=bolt',
'greenhouse:languages --company=sentry',
'greenhouse:languages --company=zapier',
'greenhouse:languages --company=benchling',
'greenhouse:languages --company=anduril',

// // 🌱 Extra (si quieres más variedad)
'greenhouse:languages --company=asana',
'greenhouse:languages --company=grammarly',
'greenhouse:languages --company=openai',

'reed:languages',
'reed:methodologies',
'reed:technologies',
'usajobs:languages',
'usajobs:methodologies',
'usajobs:technologies',

'selecta:languages',

// Fuentes nuevas (fase 2): descripción completa, deduplicación entre fuentes y entidades. Límite, empresas y
// consultas en Comandos Fuentes (/sources); cada una corre en su propio proceso (si falla, siguen las demás).
// InfoJobs y Findwork se omiten sin error mientras no tengan API key guardada.
'jobs:import-source lever',
'jobs:import-source ashby',
'jobs:import-source smartrecruiters',
'jobs:import-source workable',
'jobs:import-source hireline',
'jobs:import-source arbeitsagentur',
'jobs:import-source workingnomads',
'jobs:import-source infojobs',
'jobs:import-source findwork',

'computrabajo:technologies --country=pe --pages=1',
'computrabajo:technologies --country=bo --pages=1',
'computrabajo:technologies --country=ar --pages=1',
'computrabajo:technologies --country=uy --pages=1',
'computrabajo:technologies --country=mx --pages=1',
'computrabajo:technologies --country=co --pages=1',
'computrabajo:technologies --country=ec --pages=1',
'computrabajo:technologies --country=ve --pages=1',
'computrabajo:technologies --country=cl --pages=1',

 'adzuna:certifications --country=us --pages=1',
 'adzuna:certifications --country=ca --pages=1',
 'adzuna:certifications --country=mx --pages=1',
 'adzuna:certifications --country=br --pages=1',

 'adzuna:certifications --country=es --pages=1',
 'adzuna:certifications --country=fr --pages=1',
 'adzuna:certifications --country=de --pages=1',
 'adzuna:certifications --country=it --pages=1',
 'adzuna:certifications --country=gb --pages=1',
 'adzuna:certifications --country=nl --pages=1',
 'adzuna:certifications --country=ch --pages=1',
 'adzuna:certifications --country=pl --pages=1',

 'adzuna:certifications --country=in --pages=1',
 'adzuna:certifications --country=sg --pages=1',

 'adzuna:certifications --country=za --pages=1',

 'adzuna:certifications --country=au --pages=1',
 'adzuna:certifications --country=nz --pages=1',
   'arbeitnow:certification',
 'computrabajo:certifications',
 'getonboard:certifications',

 'greenhouse:certification --company=cloudflare',
'greenhouse:certification --company=stripe',
'greenhouse:certification --company=discord',
'greenhouse:certification --company=gitlab',
'greenhouse:certification --company=dropbox',
'greenhouse:certification --company=airbnb',
'greenhouse:certification --company=datadog',
'greenhouse:certification --company=notion',
'greenhouse:certification --company=shopify',
'greenhouse:certification --company=brex',
'greenhouse:certification --company=zoom',
'greenhouse:certification --company=hubspot',
'greenhouse:certification --company=duolingo',
'greenhouse:certification --company=figma',
'greenhouse:certification --company=reddit',
'jobicy:certifications',
'reed:certifications',
'remoteok:certifications',
'remotive:certifications',



 'adzuna:trends-languages --country=us',
 'adzuna:trends-languages --country=ca',
 'adzuna:trends-languages --country=mx',
 'adzuna:trends-languages --country=br',
 'adzuna:trends-languages --country=es',
 'adzuna:trends-languages --country=fr',
 'adzuna:trends-languages --country=de',
 'adzuna:trends-languages --country=gb',


// trends:discover-* RETIRADOS (generaban reportes gpt-search sin búsqueda web; clasificación con IA, Bloque 10)

'normalize:asia-countries',
'normalize:europe-countries',
'joboffers:normalize-regions',
'joboffers:normalize-north-america',
'joboffers:normalize-oceania',
'normalize:geo-regions',
'normalize:peru-regions',
// //asigna el valor en market_entity_id sincronizando languaje, metodology, technology JOBS
'market:fix-null-entities',
'computrabajo:clean-all',
// Marca las ofertas cuyo título es de un rol no TI (lista job_title_exclusion_keywords); los rankings las ignoran
'job-offers:apply-title-exclusions',
// Clasificación con IA (TI / no TI y relevancia de tendencias): recoge y continúa el histórico de la Batch API y
// clasifica lo nuevo con llamadas directas. Después de las keywords y antes de los recálculos.
'ai:classify-history --collect',
'ai:classify',
// Rol y nivel de los títulos TI nuevos sin rol (Hallazgos por rol, Requisitos y funciones): llamadas directas con
// tope por corrida. Después de ai:classify (necesita saber qué es TI) y antes de los recálculos.
'roles:classify',
// Cambios del catálogo de roles: al guardarlos ya se encola; aquí se recoge lo que falló o quedó con la IA apagada (cola
// default). Sin nada pendiente no hace nada.
'roles:reclassify',
// Misma vacante de la misma empresa en varias regiones o fuentes ("- US Remote", "- EMEA Remote"): la marca
// (duplicate_of_id) para que cuente una vez en los indicadores, sin borrar filas. Después de ai:classify (las no TI
// no participan) y antes de los recálculos.
'job-offers:mark-duplicates',
// Requisitos y funciones: recoge los lotes del día anterior y envía lo nuevo con texto completo (Batch API, origen
// "diario"; tope por corrida en ai_classification.requirements_daily_max_offers y 200 por rol y semestre). Después de
// roles:classify y mark-duplicates (necesita rol y vacante única) y antes de indicators:refresh-all.
'requirements:extract --daily',
// Catálogo de requisitos y funciones: frases nuevas de lo recogido y asignación sin IA a los elementos existentes
// (misma clave: "APIs REST" = "REST APIs"). Antes de indicators:refresh-all.
'requirements:catalog --sync',
// Recalcula el resumen del Ranking de Lenguajes con los datos ya importados y normalizados
'ranking:refresh-languages',
// Ídem para el Ranking de Tecnologías
'ranking:refresh-technologies',
// Ídem para el Ranking de Certificaciones
'ranking:refresh-certifications',
// Precálculos de los demás indicadores (Seniority, Geo y alineamiento, Empresas, Modalidad, Demanda
// por ciudad, Datos Generales, PE, CCTC y las evoluciones): todos los pasos en un proceso
'indicators:refresh-all',
// Detalle con IA de los roles (Hallazgos por rol): solo los que faltan o cuyos datos cambiaron mucho, con tope; no hace
// nada hasta la primera generación a mano. Después de los precálculos (los usa como contexto).
'roles:ai-details --auto',
];

        $total = count($commands);
        $this->info("🌍 Iniciando ejecución de {$total} comandos...\n");

        foreach ($commands as $index => $cmd) {
            $pos = $index + 1;
            $this->line(str_repeat('═', 60));
            $this->newLine();
            $this->comment("🕒 [" . Carbon::now()->format('H:i:s') . "] Ejecutando {$pos}/{$total}: {$cmd}");
            $this->newLine();

            // Mostrar salida en tiempo real
            $process = popen("php artisan {$cmd} 2>&1", 'r');
            while (!feof($process)) {
                $line = fgets($process);
                if ($line) {
                    $this->line("  " . trim($line));
                }
            }
            $exitCode = pclose($process);

            $this->newLine();
            if ($exitCode === 0) {
                $this->info("✅ {$cmd} finalizado correctamente.");
            } else {
                $this->error("❌ Error ejecutando {$cmd} (código {$exitCode}).");
            }

            if ($index < $total - 1) {
                $sleep = (int) $this->option('sleep');
                $this->line("⏸ Pausando {$sleep}s antes del siguiente...");
                sleep($sleep);
            }

            $this->newLine();
        }

        $this->line(str_repeat('═', 60));
        $this->info("🏁 [" . Carbon::now()->format('H:i:s') . "] Todos los procesos completados.");
        return 0;
    }
}
