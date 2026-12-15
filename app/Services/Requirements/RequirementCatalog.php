<?php

namespace App\Services\Requirements;

use App\Services\AiClassification\Cost;
use App\Services\AiClassification\OpenAiClient;
use App\Services\Matching\EntityTextMatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Catálogo agrupado del indicador "Requisitos y funciones" (05_requisitos_funciones_propuesta.md, pendiente 3).
 *
 *   requirement_item_aliases  una fila por frase normalizada (alias_hash de job_offer_requirements), con su variante
 *                             más frecuente, ofertas y familia de roles (funciones); item_id = elemento del catálogo.
 *   requirement_items         elementos canónicos: requisitos (catálogo común, por tipo) y funciones (por familia).
 *
 * Pasos (requirements:catalog):
 *   sync        llena los alias desde las extracciones y asigna sin IA lo que coincide con un elemento ya existente
 *               (misma clave: minúsculas, sin tildes ni puntuación, palabras ordenadas: "APIs REST" = "REST APIs").
 *   requisitos  IA, llamadas directas: agrupa los alias sin elemento por tipo y después une los nombres repetidos
 *               ("Go" = "Golang"). Los idiomas no usan IA (ya vienen normalizados).
 *   funciones   IA: propone 20-40 funciones canónicas por familia (muestra de 400 frases, directo) y clasifica cada
 *               frase en una de ellas por la Batch API (−50 %).
 * Nunca cambia un alias ya asignado (lo que I+D revisó en el Excel se respeta).
 */
final class RequirementCatalog
{
    public const MODEL = 'gpt-4.1-mini';
    public const ITEMS = 'requirement_items';
    public const ALIASES = 'requirement_item_aliases';
    /** Tipos de requisito que se agrupan con IA (idioma: un elemento por idioma, sin IA). */
    public const AI_TYPES = ['tecnologia', 'conocimiento', 'certificacion', 'dominio', 'otro', 'blando'];
    private const GROUP_CHUNK = 250;
    /** Tipos de nombre literal (productos, certificaciones): cada variante debe parecerse al nombre del grupo. */
    private const LITERAL_TYPES = ['tecnologia', 'certificacion'];
    /** Tipos chicos en un solo bloque (así una traducción cae junto a su original: "Teamwork" / "Trabajo en equipo"). */
    private const ONE_CHUNK_MAX = 650;
    private const MERGE_CHUNK = 300;
    private const CLASSIFY_CHUNK = 100;
    private const SAMPLE = 400;
    private const MAX_FUNCTIONS = 45;

    public function __construct(private ?OpenAiClient $ai = null) {}

    /** Clave para comparar frases y nombres: minúsculas, sin tildes ni puntuación, palabras ordenadas. */
    public static function key(string $s): string
    {
        $s = mb_strtolower(Str::ascii($s));
        $s = preg_replace('/[^a-z0-9+#.\/ ]+/', ' ', $s) ?? $s;
        $words = array_values(array_filter(explode(' ', trim(preg_replace('/\s+/', ' ', $s) ?? $s)), fn ($w) => $w !== '' && trim($w, './') !== ''));
        $words = array_map(fn ($w) => trim($w, '.'), $words);
        sort($words);

        return implode(' ', $words);
    }

    /**
     * Alias desde las extracciones (upsert; conserva item_id y origen) y asignación sin IA.
     *
     * @return array{alias: int, nuevos: int, asignados: int}
     */
    public static function sync(): array
    {
        $r = self::collectAliases();
        $linked = self::linkEntities();

        return $r + ['entidades' => $linked['vinculadas'], 'asignados' => self::autoAssign()];
    }

    /** Frases de las extracciones → variantes (texto más usado, familia y ofertas), sin asignarlas a un elemento. */
    private static function collectAliases(): array
    {
        $acc = [];   // hash => [class, type, [text => n], [family => n]]
        $rows = DB::table('job_offer_requirements as r')
            ->join('job_offer_extractions as e', 'e.job_offer_id', '=', 'r.job_offer_id')
            ->leftJoin('job_roles as jr', 'jr.id', '=', 'e.role_id')
            ->groupBy('r.alias_hash', 'r.class', 'r.type', 'r.text', 'jr.family')
            ->selectRaw('r.alias_hash, r.class, r.type, r.text, jr.family, COUNT(DISTINCT r.job_offer_id) n')
            ->cursor();
        foreach ($rows as $r) {
            $a = &$acc[$r->alias_hash];
            $a ??= [$r->class, $r->type, [], []];
            $a[2][$r->text] = ($a[2][$r->text] ?? 0) + (int) $r->n;
            if ($r->family) {
                $a[3][$r->family] = ($a[3][$r->family] ?? 0) + (int) $r->n;
            }
            unset($a);
        }
        $before = DB::table(self::ALIASES)->count();
        $now = now()->toDateTimeString();
        $batch = [];
        $flush = function () use (&$batch) {
            if ($batch) {
                DB::table(self::ALIASES)->upsert($batch, ['alias_hash'], ['alias', 'offers', 'family', 'updated_at']);
                $batch = [];
            }
        };
        foreach ($acc as $hash => [$class, $type, $texts, $families]) {
            arsort($texts);
            arsort($families);
            $batch[] = ['alias_hash' => $hash, 'alias' => mb_substr((string) array_key_first($texts), 0, 300), 'class' => $class,
                'type' => $type, 'family' => $class === 'funcion' ? array_key_first($families) : null, 'offers' => array_sum($texts),
                'origin' => 'ia', 'created_at' => $now, 'updated_at' => $now];
            if (count($batch) >= 1000) {
                $flush();
            }
        }
        $flush();

        return ['alias' => count($acc), 'nuevos' => DB::table(self::ALIASES)->count() - $before];
    }

    /** Tipo de requisito → tipos de market_entities que lo pueden nombrar (mismo detector que los rankings). */
    public const ENTITY_TYPES = [
        'tecnologia' => ['technology', 'language', 'methodology'],
        'certificacion' => ['certification'],
    ];

    /**
     * Vincula las frases de tecnología y certificación con market_entities usando el detector de los rankings
     * (EntityTextMatcher y market_entity_aliases): si la frase nombra una sola entidad y casi nada más ("Python",
     * "Scripting Python", "Cisco CCNA"), pasa al elemento de esa entidad, con el mismo nombre que en los rankings.
     * Las frases con varias entidades ("Cloud (AWS, Azure)") o sin ninguna quedan para la agrupación con IA.
     * No toca alias revisados a mano. Idempotente.
     *
     * @return array{revisadas: int, vinculadas: int, por_tipo: array<string, int>, entidades: int, ejemplos_rechazados: list<string>}
     */
    public static function linkEntities(bool $dryRun = false): array
    {
        $out = ['revisadas' => 0, 'vinculadas' => 0, 'por_tipo' => [], 'entidades' => 0, 'ejemplos_rechazados' => []];
        $entityItems = [];   // "tipo|entity_type|id" => item_id
        $linked = [];
        $detach = [];
        foreach (self::ENTITY_TYPES as $type => $entityTypes) {
            $matchers = array_map(fn ($et) => [$et, EntityTextMatcher::for($et)], $entityTypes);
            $names = DB::table('market_entities')->whereIn('entity_type', $entityTypes)->pluck('name', 'id')->all();
            $aliases = DB::table(self::ALIASES)->where('class', 'requisito')->where('type', $type)
                ->where(fn ($q) => $q->whereNull('item_id')->orWhere('origin', '<>', 'manual'))->get(['alias_hash', 'alias', 'item_id', 'origin']);
            $entityIds = DB::table(self::ITEMS)->where('class', 'requisito')->where('type', $type)->whereNotNull('entity_id')->pluck('id', 'id')->all();
            foreach ($aliases as $a) {
                $out['revisadas']++;
                $hits = [];
                foreach ($matchers as [$et, $m]) {
                    foreach ($m->match($a->alias) as $id => $hit) {
                        $hits[] = [$et, (int) $id, (string) ($hit['alias'] ?? '')];
                    }
                }
                if (count($hits) !== 1) {
                    continue;
                }
                [$et, $id, $pattern] = $hits[0];
                // La frase debe ser solo la entidad, salvo relleno, versión y palabras genéricas ("Programación en
                // Python", "Angular v18", "Java 17"); "AWS Glue" o "React Native" no son la entidad
                $known = array_merge(explode(' ', self::key($names[$id] ?? '')), preg_match('/[\\\[\]()?*|^$]/', $pattern) ? [] : explode(' ', self::key($pattern)));
                $rest = array_filter(array_diff(explode(' ', self::key($a->alias)), $known, self::NOISE), fn ($w) => ! preg_match('/^v?\d[\d.x+]*$/', $w));
                $rest = array_diff($rest, self::GENERIC);
                if ($rest) {
                    if ($a->item_id && $a->origin === 'regla' && isset($entityIds[$a->item_id])) {
                        $detach[] = $a->alias_hash;   // vinculada antes con una regla más laxa: vuelve a la agrupación
                    }
                    if (count($out['ejemplos_rechazados']) < 15) {
                        $out['ejemplos_rechazados'][] = "{$a->alias} ({$names[$id]})";
                    }

                    continue;
                }
                $linked[] = [$a->alias_hash, $type, $et, $id, $names[$id]];
            }
        }
        foreach ($linked as [$hash, $type, $et, $id, $name]) {
            $out['vinculadas']++;
            $out['por_tipo'][$type] = ($out['por_tipo'][$type] ?? 0) + 1;
            if ($dryRun) {
                $entityItems["{$type}|{$et}|{$id}"] = 1;

                continue;
            }
            $item = $entityItems["{$type}|{$et}|{$id}"] ??= self::entityItem($type, $et, $id, $name);
            // Si la frase es la principal de un grupo de la IA, el grupo entero pasa a la entidad ("Cloud AWS" sigue a "AWS")
            $prev = DB::table(self::ALIASES)->where('alias_hash', $hash)->value('item_id');
            if ($prev && (int) $prev !== $item && DB::table(self::ITEMS)->where('id', $prev)->whereNull('entity_id')->whereNull('reviewed_at')->exists()
                && DB::table(self::ALIASES)->where('item_id', $prev)->orderByDesc('offers')->value('alias_hash') === $hash) {
                DB::table(self::ALIASES)->where('item_id', $prev)->where('origin', 'ia')->update(['item_id' => $item, 'updated_at' => now()]);
            }
            DB::table(self::ALIASES)->where('alias_hash', $hash)->update(['item_id' => $item, 'origin' => 'regla', 'updated_at' => now()]);
        }
        $out['entidades'] = count($entityItems);
        $out['soltadas'] = count($detach);
        if (! $dryRun) {
            foreach (array_chunk($detach, 1000) as $c) {
                DB::table(self::ALIASES)->whereIn('alias_hash', $c)->update(['item_id' => null, 'origin' => 'ia', 'updated_at' => now()]);
            }
            self::dropEmptyItems();
        }

        return $out;
    }

    /** Palabras genéricas que no cambian la entidad ("Scripting Python", "Administración Windows Server"). */
    private const GENERIC = ['programacion', 'scripting', 'moderno', 'moderna', 'avanzado', 'avanzada', 'administracion', 'desarrollo',
        'sistemas', 'operativos', 'operativo', 'basico', 'intermedio', 'solido', 'solida', 'manejo', 'uso', 'entorno', 'entornos',
        'microsoft', 'amazon', 'google', 'servicios', 'services'];

    private const ENTITY_PLURALS = ['technology' => 'technologies', 'language' => 'languages', 'certification' => 'certifications', 'methodology' => 'methodologies'];

    /** Elemento del catálogo de una entidad de mercado (lo crea con el nombre de la entidad o vincula el homónimo). */
    private static function entityItem(string $type, string $entityType, int $entityId, string $name): int
    {
        $plural = self::ENTITY_PLURALS[$entityType];
        $id = DB::table(self::ITEMS)->where('class', 'requisito')->where('type', $type)->where('entity_type', $plural)->where('entity_id', $entityId)->value('id');
        if ($id) {
            return (int) $id;
        }
        $id = self::item('requisito', $type, null, $name);
        $row = DB::table(self::ITEMS)->where('id', $id)->first();
        DB::table(self::ITEMS)->where('id', $id)->update(['entity_type' => $plural, 'entity_id' => $entityId,
            // El nombre de la entidad manda (mismo nombre que en los rankings), salvo que I+D lo haya revisado
            'name' => $row->reviewed_at ? $row->name : $name, 'updated_at' => now()]);

        return $id;
    }

    /**
     * Quita los requisitos sin alias que creó la IA y nadie revisó. Las funciones no: entre la propuesta y la recogida
     * del lote existen sin alias.
     */
    public static function dropEmptyItems(): int
    {
        $n = DB::table(self::ITEMS)->where('class', 'requisito')->where('status', 'propuesto')->whereNull('reviewed_at')
            ->whereNotExists(fn ($q) => $q->from(self::ALIASES)->whereColumn('item_id', self::ITEMS . '.id'))->delete();
        self::forgetItems();

        return $n;
    }

    /** Asigna sin IA los alias sin elemento: idiomas (uno por idioma) y coincidencia de clave con un elemento o alias asignado. */
    public static function autoAssign(): int
    {
        $n = 0;
        foreach (DB::table(self::ALIASES)->whereNull('item_id')->where('type', 'idioma')->get() as $a) {
            $n += DB::table(self::ALIASES)->where('alias_hash', $a->alias_hash)->update(['item_id' => self::item('requisito', 'idioma', null, $a->alias), 'origin' => 'regla']);
        }
        // Índice clave → elemento por (clase, tipo, familia): nombres de elementos y alias ya asignados
        $index = [];
        foreach (DB::table(self::ITEMS)->where('status', '<>', 'descartado')->get(['id', 'class', 'type', 'family', 'name']) as $i) {
            $index[self::scopeKey($i->class, $i->type, $i->family) . '|' . self::key($i->name)] = (int) $i->id;
        }
        foreach (DB::table(self::ALIASES . ' as a')->join(self::ITEMS . ' as i', 'i.id', '=', 'a.item_id')->where('i.status', '<>', 'descartado')
            ->get(['a.alias', 'a.class', 'a.type', 'a.family', 'a.item_id']) as $a) {
            $index[self::scopeKey($a->class, $a->type, $a->family) . '|' . self::key($a->alias)] ??= (int) $a->item_id;
        }
        foreach (DB::table(self::ALIASES)->whereNull('item_id')->get(['alias_hash', 'alias', 'class', 'type', 'family']) as $a) {
            if ($id = $index[self::scopeKey($a->class, $a->type, $a->family) . '|' . self::key($a->alias)] ?? null) {
                $n += DB::table(self::ALIASES)->where('alias_hash', $a->alias_hash)->update(['item_id' => $id, 'origin' => 'regla']);
            }
        }

        return $n;
    }

    /** Requisitos: un ámbito por tipo; funciones: uno por familia. */
    private static function scopeKey(string $class, ?string $type, ?string $family): string
    {
        return $class === 'funcion' ? 'funcion|' . ($family ?? '') : "requisito|{$type}";
    }

    /** @var array<string, array<string, int>> ámbito => clave del nombre => id (caché de item()) */
    private static array $itemCache = [];

    public static function forgetItems(): void
    {
        self::$itemCache = [];
    }

    /** Id del elemento (lo crea si no existe un elemento con la misma clave en su ámbito). */
    public static function item(string $class, string $type, ?string $family, string $name, string $status = 'propuesto'): int
    {
        $name = mb_substr(trim($name), 0, 200);
        $scope = self::scopeKey($class, $type, $family);
        if (! isset(self::$itemCache[$scope])) {
            self::$itemCache[$scope] = [];
            $q = DB::table(self::ITEMS)->where('class', $class)->where('type', $type);
            $class === 'funcion' ? $q->where('family', $family) : null;
            foreach ($q->orderBy('id')->get(['id', 'name']) as $i) {
                self::$itemCache[$scope][self::key($i->name)] ??= (int) $i->id;
            }
        }
        $k = self::key($name);
        if (isset(self::$itemCache[$scope][$k])) {
            return self::$itemCache[$scope][$k];
        }
        $base = Str::limit(Str::slug(($class === 'funcion' ? 'f-' . $family : $type) . ' ' . $name), 150, '');
        $base = $base !== '' ? $base : 'item';
        $slug = $base;
        for ($n = 2; DB::table(self::ITEMS)->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return self::$itemCache[$scope][$k] = (int) DB::table(self::ITEMS)->insertGetId(['slug' => $slug, 'name' => $name, 'class' => $class, 'type' => $type,
            'family' => $class === 'funcion' ? $family : null, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Estimación de costo de lo que falta (directo para requisitos y propuesta; Batch API para clasificar funciones). */
    public static function estimate(): array
    {
        $out = [];
        $tot = 0.0;
        foreach (self::AI_TYPES as $type) {
            $a = DB::table(self::ALIASES)->whereNull('item_id')->where('class', 'requisito')->where('type', $type)
                ->selectRaw('COUNT(*) n, COALESCE(SUM(CHAR_LENGTH(alias)), 0) c')->first();
            if (! $a->n) {
                continue;
            }
            $req = (int) ceil($a->n / self::GROUP_CHUNK);
            $in = (int) ($a->c / 3.5 + $a->n * 3 + $req * 450) + (int) ($a->n * 0.6 * 6);   // + unión de nombres
            $out_ = (int) ($a->n * 2 + $a->n * 0.6 * 7 + $a->n * 0.1);
            $usd = Cost::usd(self::MODEL, $in, 0, $out_);
            $out[] = ["requisito · {$type}", (int) $a->n, $req + (int) ceil($a->n * 0.6 / self::MERGE_CHUNK), $in, $out_, round($usd, 3)];
            $tot += $usd;
        }
        $f = DB::table(self::ALIASES)->whereNull('item_id')->where('class', 'funcion')->selectRaw('COUNT(*) n, COALESCE(SUM(CHAR_LENGTH(alias)), 0) c, COUNT(DISTINCT family) fam')->first();
        if ($f->n) {
            $fam = (int) $f->fam;
            $avg = $f->c / max(1, $f->n);
            $inP = (int) ($fam * (self::SAMPLE * ($avg / 3.5 + 3) + 500));
            $usdP = Cost::usd(self::MODEL, $inP, 0, $fam * 600);
            $req = (int) ceil($f->n / self::CLASSIFY_CHUNK) + $fam;
            $inC = (int) ($f->c / 3.5 + $f->n * 3 + $req * 900);
            $outC = (int) ($f->n * 5 + $req * 10);   // "12":34,
            $usdC = Cost::usd(self::MODEL, $inC, 0, $outC, true);
            $out[] = ['funciones · propuesta por familia', $fam * self::SAMPLE, $fam, $inP, $fam * 600, round($usdP, 3)];
            $out[] = ['funciones · clasificación (Batch API)', (int) $f->n, $req, $inC, $outC, round($usdC, 3)];
            $tot += $usdP + $usdC;
        }

        return ['rows' => $out, 'usd' => round($tot, 3)];
    }

    // ───────────────────────── Entre entornos ─────────────────────────

    /** Exporta elementos y alias asignados a un .jsonl.gz (para llevar el catálogo a QA o producción sin repetir la IA). */
    public static function dump(?string $path = null): array
    {
        $path ??= storage_path('app/requirements/catalogo_' . now()->format('Ymd_His') . '.jsonl.gz');
        @mkdir(dirname($path), 0775, true);
        $gz = gzopen($path, 'wb6');
        $items = DB::table(self::ITEMS)->orderBy('id')->get();
        $entities = DB::table('market_entities')->pluck('name', 'id');   // por nombre: el id puede cambiar entre entornos
        foreach ($items as $i) {
            gzwrite($gz, json_encode(['k' => 'item', 'slug' => $i->slug, 'name' => $i->name, 'class' => $i->class, 'type' => $i->type,
                'family' => $i->family, 'status' => $i->status, 'review_note' => $i->review_note, 'reviewed_by' => $i->reviewed_by,
                'reviewed_at' => $i->reviewed_at, 'entity_type' => $i->entity_type, 'entity' => $i->entity_id ? ($entities[$i->entity_id] ?? null) : null], JSON_UNESCAPED_UNICODE) . "\n");
        }
        $slugs = $items->pluck('slug', 'id');
        $n = 0;
        foreach (DB::table(self::ALIASES)->whereNotNull('item_id')->orderBy('alias_hash')->cursor() as $a) {
            gzwrite($gz, json_encode(['k' => 'alias', 'h' => $a->alias_hash, 'item' => $slugs[$a->item_id] ?? null, 'origin' => $a->origin]) . "\n");
            $n++;
        }
        gzclose($gz);

        return ['archivo' => $path, 'elementos' => $items->count(), 'alias' => $n];
    }

    /**
     * Carga un catálogo exportado: elementos por slug (crea o actualiza nombre, estado y revisión) y asigna los alias de
     * este entorno con el mismo alias_hash. No pisa un alias que aquí ya tenga un elemento "manual" (revisado en este
     * entorno). Después conviene --sync para asignar por clave lo que solo existe aquí.
     */
    public static function load(string $path, bool $dryRun = true): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("No existe el archivo {$path}");
        }
        $s = ['elementos_nuevos' => 0, 'elementos_actualizados' => 0, 'alias_asignados' => 0, 'alias_sin_frase_aqui' => 0, 'alias_manuales_respetados' => 0];
        // En un entorno nuevo aún no hay variantes: primero se crean desde las extracciones de aquí
        $known = [];
        if ($dryRun) {
            $known = DB::table('job_offer_requirements')->distinct()->pluck('alias_hash', 'alias_hash')->all();
        } else {
            self::collectAliases();
        }
        $entities = [];
        foreach (DB::table('market_entities')->orderByDesc('is_active')->orderBy('id')->get(['id', 'name', 'entity_type']) as $e) {
            $entities[(self::ENTITY_PLURALS[$e->entity_type] ?? '') . '|' . $e->name] ??= (int) $e->id;
        }
        $gz = gzopen($path, 'rb');
        $ids = DB::table(self::ITEMS)->pluck('id', 'slug')->all();
        $aliases = DB::table(self::ALIASES)->get(['alias_hash', 'item_id', 'origin'])->keyBy('alias_hash');
        $assign = [];
        while (($line = gzgets($gz)) !== false) {
            $r = json_decode($line, true);
            if (($r['k'] ?? '') === 'item') {
                $row = ['name' => $r['name'], 'class' => $r['class'], 'type' => $r['type'], 'family' => $r['family'], 'status' => $r['status'],
                    'review_note' => $r['review_note'], 'reviewed_by' => $r['reviewed_by'], 'reviewed_at' => $r['reviewed_at'], 'updated_at' => now()];
                if ($entity = $entities[($r['entity_type'] ?? '') . '|' . ($r['entity'] ?? '')] ?? null) {
                    $row += ['entity_type' => $r['entity_type'], 'entity_id' => $entity];
                }
                if (isset($ids[$r['slug']])) {
                    $s['elementos_actualizados']++;
                    $dryRun || DB::table(self::ITEMS)->where('id', $ids[$r['slug']])->update($row);
                } else {
                    $s['elementos_nuevos']++;
                    $ids[$r['slug']] = $dryRun ? -1 : DB::table(self::ITEMS)->insertGetId($row + ['slug' => $r['slug'], 'created_at' => now()]);
                }
            } elseif (($r['k'] ?? '') === 'alias' && isset($ids[$r['item'] ?? ''])) {
                $a = $aliases[$r['h']] ?? null;
                if (! $a && ! isset($known[$r['h']])) {
                    $s['alias_sin_frase_aqui']++;
                } elseif ($a && $a->origin === 'manual' && $a->item_id) {
                    $s['alias_manuales_respetados']++;
                } else {
                    $assign[$ids[$r['item']]][$r['origin'] ?? 'ia'][] = $r['h'];
                    $s['alias_asignados']++;
                }
            }
        }
        gzclose($gz);
        if (! $dryRun) {
            foreach ($assign as $item => $byOrigin) {
                foreach ($byOrigin as $origin => $hashes) {
                    foreach (array_chunk($hashes, 1000) as $c) {
                        DB::table(self::ALIASES)->whereIn('alias_hash', $c)->update(['item_id' => $item, 'origin' => $origin, 'updated_at' => now()]);
                    }
                }
            }
            self::forgetItems();
        }

        return $s;
    }

    // ───────────────────────── Requisitos ─────────────────────────

    /**
     * Agrupa los alias sin elemento de un tipo y une los nombres repetidos con los elementos existentes.
     *
     * @return array{alias: int, grupos: int, elementos: int, uniones: int, in: int, out: int, usd: float, errores: list<string>}
     */
    public function groupRequirements(string $type, ?callable $progress = null): array
    {
        $s = ['alias' => 0, 'grupos' => 0, 'elementos' => 0, 'uniones' => 0, 'in' => 0, 'out' => 0, 'usd' => 0.0, 'errores' => []];
        $aliases = DB::table(self::ALIASES)->whereNull('item_id')->where('class', 'requisito')->where('type', $type)
            ->get(['alias_hash', 'alias', 'offers'])->all();
        if (! $aliases) {
            return $s;
        }
        usort($aliases, fn ($a, $b) => strcmp(self::key($a->alias), self::key($b->alias)));   // variantes juntas en el mismo bloque
        $s['alias'] = count($aliases);
        $system = str_replace('{tipo}', self::TYPE_LABELS[$type] ?? $type, self::GROUP_PROMPT);
        $groups = [];   // nombre => [hash…]
        $size = count($aliases) <= self::ONE_CHUNK_MAX ? count($aliases) : self::GROUP_CHUNK;
        $literal = in_array($type, self::LITERAL_TYPES, true);
        foreach (array_chunk($aliases, $size) as $n => $chunk) {
            $msg = implode("\n", array_map(fn ($i, $a) => "{$i}. {$a->alias}", array_keys($chunk), $chunk));
            $res = self::pairs($this->call($system, $msg, $s));
            $seen = [];
            foreach ($res as $g) {
                if (! is_array($g) || ! is_string($g[0] ?? null) || trim($g[0]) === '') {
                    continue;
                }
                $name = trim($g[0]);
                $members = [];
                foreach (array_slice($g, 1) as $i) {
                    if (is_numeric($i) && isset($chunk[(int) $i]) && ! isset($seen[(int) $i]) && ! isset($members[(int) $i])) {
                        $members[(int) $i] = $chunk[(int) $i]->alias;
                    }
                }
                // Control de coherencia: a veces la IA mete en un grupo números que no van (Kubernetes, Linux… en "Java")
                $similar = array_filter($members, fn ($alias) => self::similar($alias, $name) >= ($literal ? 0.6 : 0.5));
                if ($literal ? count($members) > 2 : (count($members) > 6 && count($similar) < count($members) / 2)) {
                    $s['rechazadas'] = ($s['rechazadas'] ?? 0) + count($members) - count($similar);
                    $members = $similar;
                }
                foreach ($members as $i => $alias) {
                    $seen[$i] = true;
                    $groups[$name][] = $chunk[$i]->alias_hash;
                }
            }
            foreach ($chunk as $i => $a) {   // sin respuesta: su propio grupo
                if (! isset($seen[$i])) {
                    $groups[$a->alias][] = $a->alias_hash;
                }
            }
            $progress && $progress($n + 1, (int) ceil(count($aliases) / self::GROUP_CHUNK), $s);
        }
        $s['grupos'] = count($groups);

        // Unión de nombres: los nuevos y los elementos ya existentes del tipo
        $existing = DB::table(self::ITEMS)->where('class', 'requisito')->where('type', $type)->where('status', '<>', 'descartado')->pluck('name')->all();
        $names = array_values(array_unique(array_merge($existing, array_keys($groups))));
        usort($names, fn ($a, $b) => strcmp(self::key($a), self::key($b)));
        $parent = array_combine($names, $names);
        $find = function (string $x) use (&$parent, &$find) {
            return $parent[$x] === $x ? $x : ($parent[$x] = $find($parent[$x]));
        };
        // Primero sin IA (misma clave); después con IA por bloques
        $byKey = [];
        foreach ($names as $nm) {
            $k = self::key($nm);
            isset($byKey[$k]) ? $parent[$find($nm)] = $find($byKey[$k]) : $byKey[$k] = $nm;
        }
        $mergeSystem = str_replace('{tipo}', self::TYPE_LABELS[$type] ?? $type, self::MERGE_PROMPT);
        $log = [];
        foreach (array_chunk(array_values($byKey), self::MERGE_CHUNK) as $chunk) {
            if (count($chunk) < 2) {
                continue;
            }
            $msg = implode("\n", array_map(fn ($i, $nm) => "{$i}. {$nm}", array_keys($chunk), $chunk));
            foreach ($this->call($mergeSystem, $msg, $s) as $g) {
                $ids = array_values(array_unique(array_filter(is_array($g) ? $g : [], fn ($i) => is_numeric($i) && isset($chunk[(int) $i]))));
                // Solo pares, y nunca dos nombres con códigos distintos (AZ-104 / AZ-900, ISO 27001 / ISO 9001)
                if (count($ids) !== 2 || ! self::sameCodes($chunk[(int) $ids[0]], $chunk[(int) $ids[1]])
                    || self::similar($chunk[(int) $ids[0]], $chunk[(int) $ids[1]]) < 0.75) {
                    continue;
                }
                for ($j = 1; $j < count($ids); $j++) {
                    $a = $find($chunk[(int) $ids[0]]);
                    $b = $find($chunk[(int) $ids[$j]]);
                    if ($a !== $b) {
                        $parent[$b] = $a;
                        $s['uniones']++;
                        $log[] = $chunk[(int) $ids[0]] . '  ←  ' . $chunk[(int) $ids[$j]];
                    }
                }
            }
        }
        $dir = storage_path('app/requirements/catalog');
        @mkdir($dir, 0775, true);
        file_put_contents("{$dir}/uniones_{$type}.txt", implode("\n", $log) . "\n", FILE_APPEND);
        // El nombre del elemento: el existente si lo hay; si no, el del grupo con más ofertas
        $offers = array_column(array_map(fn ($a) => [$a->alias_hash, (int) $a->offers], $aliases), 1, 0);
        $weight = [];
        foreach ($groups as $nm => $hashes) {
            $weight[$nm] = array_sum(array_map(fn ($h) => $offers[$h] ?? 0, $hashes));
        }
        $existingSet = array_flip($existing);
        $label = [];
        foreach ($names as $nm) {
            $root = $find($nm);
            $cur = $label[$root] ?? null;
            $score = fn ($x) => isset($existingSet[$x]) ? PHP_INT_MAX : ($weight[$x] ?? 0);
            if ($cur === null || $score($nm) > $score($cur)) {
                $label[$root] = $nm;
            }
        }
        $before = DB::table(self::ITEMS)->count();
        foreach ($groups as $nm => $hashes) {
            $id = self::item('requisito', $type, null, $label[$find($nm)]);
            foreach (array_chunk($hashes, 500) as $c) {
                DB::table(self::ALIASES)->whereIn('alias_hash', $c)->whereNull('item_id')->update(['item_id' => $id, 'origin' => 'ia', 'updated_at' => now()]);
            }
        }
        $s['elementos'] = DB::table(self::ITEMS)->count() - $before;

        return $s;
    }

    /** Palabras que no distinguen un elemento ("Certificación PMP" = "PMP"; "Cloud AWS" = "AWS"). */
    private const NOISE = ['certificacion', 'certificaciones', 'certification', 'certifications', 'certified', 'certificado', 'zertifizierung',
        'zertifizierungen', 'vigente', 'cloud', 'platform', 'plataforma', 'de', 'del', 'en', 'y', 'and', 'the', 'of', 'o', 'or', 'con',
        'experiencia', 'experience', 'conocimiento', 'conocimientos', 'knowledge', 'skills', 'programacion', 'programming', 'lenguaje', 'language'];

    /**
     * Parecido de dos nombres (0-1), conservador: igual sin las palabras de relleno = 1; mismo nombre con sufijo de
     * versión ("Go" / "Golang", "React" / "React.js", "Angular" / "Angular 18") = 0.9; si no, la proporción de palabras
     * en común o, en nombres de 6 letras o más, 1 − distancia de edición relativa ("PostgreSQL" / "Postgres").
     * Siglas cortas distintas no se parecen (CCNA ≠ CCNP) y un nombre genérico no absorbe uno concreto (AWS ≠ AWS DevOps).
     */
    public static function similar(string $a, string $b): float
    {
        [$ka, $kb] = [self::key($a), self::key($b)];
        if ($ka === '' || $kb === '') {
            return 0.0;
        }
        if ($ka === $kb) {
            return 1.0;
        }
        $clean = fn (string $k) => array_values(array_diff(explode(' ', $k), self::NOISE)) ?: explode(' ', $k);
        [$wa, $wb] = [$clean($ka), $clean($kb)];
        sort($wa);
        sort($wb);
        if ($wa === $wb) {
            return 1.0;
        }
        [$ca, $cb] = [implode('', $wa), implode('', $wb)];
        [$short, $long] = strlen($ca) <= strlen($cb) ? [$ca, $cb] : [$cb, $ca];
        if (strlen($short) >= 2 && str_starts_with($long, $short) && preg_match('/^[\d.+\/-]*(js|lang|db)?[\d.x+]*$/', substr($long, strlen($short)))) {
            return 0.9;
        }
        $jaccard = count(array_intersect($wa, $wb)) / count(array_unique(array_merge($wa, $wb)));
        $edit = (strlen($ca) >= 6 && strlen($cb) >= 6 && strlen($ca) <= 255 && strlen($cb) <= 255)
            ? 1 - levenshtein($ca, $cb) / max(strlen($ca), strlen($cb)) : 0.0;

        return max($jaccard, $edit);
    }

    /**
     * Revalidación sin IA: suelta (item_id = null) los alias de origen "ia" que no se parecen ni al nombre de su
     * elemento ni a su variante más pedida (umbral 0,6 en tecnologías y certificaciones; en el resto, 0,75 y
     * solo en elementos con más de 6 variantes, donde se mezclan temas: "Administración de empresas" / "… de firewalls"). Después, --requisitos agrupa solo esos.
     */
    public static function revalidate(bool $dryRun = false): array
    {
        $out = [];
        $items = DB::table(self::ITEMS)->where('class', 'requisito')->where('type', '<>', 'idioma')->get(['id', 'name', 'type'])->keyBy('id');
        $byItem = [];
        foreach (DB::table(self::ALIASES)->where('class', 'requisito')->whereNotNull('item_id')->orderByDesc('offers')
            ->get(['alias_hash', 'alias', 'item_id', 'origin']) as $a) {
            $byItem[$a->item_id][] = $a;
        }
        foreach ($byItem as $id => $aliases) {
            $item = $items[$id] ?? null;
            if (! $item || count($aliases) < 2) {
                continue;
            }
            $literal = in_array($item->type, self::LITERAL_TYPES, true);
            $top = $aliases[0]->alias;
            $bad = array_filter($aliases, fn ($a) => $a->origin === 'ia' && $a->alias !== $top
                && max(self::similar($a->alias, $item->name), self::similar($a->alias, $top)) < ($literal ? 0.6 : 0.75));
            if (! $bad || (! $literal && count($aliases) <= 6)) {
                continue;
            }
            $out[$item->type] = ($out[$item->type] ?? 0) + count($bad);
            if (! $dryRun) {
                DB::table(self::ALIASES)->whereIn('alias_hash', array_column($bad, 'alias_hash'))->update(['item_id' => null, 'updated_at' => now()]);
            }
        }
        if (! $dryRun) {
            $out['elementos_vacios'] = self::dropEmptyItems();   // los que quedaron sin alias
        }

        return $out;
    }

    /** Los números o códigos con dígitos de los dos nombres son los mismos (o ninguno tiene). */
    private static function sameCodes(string $a, string $b): bool
    {
        $codes = function (string $x): array {
            preg_match_all('/[a-z]+-?\d[\w.+]*|\d[\w.+]*/', mb_strtolower(Str::ascii($x)), $m);

            return array_values(array_unique($m[0]));
        };
        [$ca, $cb] = [$codes($a), $codes($b)];

        sort($ca);
        sort($cb);

        return $ca === $cb;
    }

    /** Filas de grupo: ["Nombre", i, …]; repara la forma ["Nombre", [i, …]] y "Nombre" seguido de [i, …]. */
    private static function pairs(array $rows): array
    {
        $out = [];
        for ($k = 0; $k < count($rows); $k++) {
            $g = $rows[$k];
            if (is_string($g) && is_array($rows[$k + 1] ?? null) && ! is_string($rows[$k + 1][0] ?? null)) {
                $out[] = array_merge([$g], $rows[++$k]);
            } elseif (is_array($g) && is_string($g[0] ?? null)) {
                $flat = [$g[0]];
                foreach (array_slice($g, 1) as $x) {
                    is_array($x) ? array_push($flat, ...$x) : $flat[] = $x;
                }
                $out[] = $flat;
            }
        }

        return $out;
    }

    // ───────────────────────── Funciones ─────────────────────────

    /** Propone las funciones canónicas de las familias que aún no tienen (muestra de las frases más pedidas y al azar). */
    public function proposeFunctions(?callable $progress = null): array
    {
        $s = ['familias' => 0, 'elementos' => 0, 'in' => 0, 'out' => 0, 'usd' => 0.0, 'errores' => []];
        $families = DB::table(self::ALIASES)->where('class', 'funcion')->whereNotNull('family')->distinct()->orderBy('family')->pluck('family');
        foreach ($families as $family) {
            if (DB::table(self::ITEMS)->where('class', 'funcion')->where('family', $family)->exists()) {
                continue;
            }
            $top = DB::table(self::ALIASES)->where('class', 'funcion')->where('family', $family)->orderByDesc('offers')->limit(self::SAMPLE / 2)->pluck('alias')->all();
            $rnd = DB::table(self::ALIASES)->where('class', 'funcion')->where('family', $family)->orderByRaw('CRC32(alias_hash)')->limit(self::SAMPLE)->pluck('alias')->all();
            $sample = array_slice(array_values(array_unique(array_merge($top, $rnd))), 0, self::SAMPLE);
            $system = str_replace('{familia}', $family, self::PROPOSE_PROMPT);
            $msg = implode("\n", array_map(fn ($t) => "- {$t}", $sample));
            $names = array_values(array_filter($this->call($system, $msg, $s), fn ($x) => is_string($x) && trim($x) !== ''));
            // A veces copia las frases en vez de agruparlas: se le pide resumir su propia lista, por partes si es larga
            // (y una pasada más sobre el conjunto, que quita los solapes entre partes)
            $parts = [];
            for ($try = 0; $try < 4 && (count($names) > self::MAX_FUNCTIONS || count($parts) > 1); $try++) {
                $parts = array_chunk($names, 120);
                $per = count($parts) > 1 ? 25 : 30;
                $short = [];
                foreach ($parts as $part) {
                    $short = array_merge($short, $this->call(str_replace(['{familia}', '{n}'], [$family, (string) $per], self::CONDENSE_PROMPT),
                        implode("\n", array_map(fn ($t) => "- {$t}", $part)), $s));
                }
                $names = array_values(array_unique(array_filter($short, fn ($x) => is_string($x) && trim($x) !== ''))) ?: $names;
            }
            if (count($names) > self::MAX_FUNCTIONS) {
                $s['errores'][] = "{$family}: " . count($names) . ' funciones, más de ' . self::MAX_FUNCTIONS . '; no se guarda (volver a ejecutar)';

                continue;
            }
            foreach (array_slice($names, 0, self::MAX_FUNCTIONS) as $nm) {
                if (is_string($nm) && trim($nm) !== '') {
                    self::item('funcion', 'funcion', $family, $nm);
                    $s['elementos']++;
                }
            }
            $s['familias']++;
            $progress && $progress($family, $s);
        }

        return $s;
    }

    /** Envía a la Batch API la clasificación de las frases de función sin elemento (en la lista de su familia). */
    public function submitFunctions(): array
    {
        $dir = storage_path('app/requirements/catalog');
        @mkdir($dir, 0775, true);
        $stamp = now()->format('Ymd_His');
        $path = "{$dir}/funciones_{$stamp}_input.jsonl";
        $fh = fopen($path, 'w');
        $map = [];
        $n = 0;
        $families = DB::table(self::ALIASES)->where('class', 'funcion')->whereNull('item_id')->whereNotNull('family')->distinct()->pluck('family');
        foreach ($families as $family) {
            $items = DB::table(self::ITEMS)->where('class', 'funcion')->where('family', $family)->where('status', '<>', 'descartado')->orderBy('id')->get(['id', 'name'])->values();
            if ($items->isEmpty()) {
                continue;
            }
            $system = self::classifySystem($family, $items->pluck('name')->all());
            $aliases = DB::table(self::ALIASES)->where('class', 'funcion')->whereNull('item_id')->where('family', $family)->orderBy('alias_hash')->get(['alias_hash', 'alias']);
            foreach ($aliases->chunk(self::CLASSIFY_CHUNK) as $chunk) {
                $chunk = $chunk->values();
                $custom = 'cat' . (++$n);
                fwrite($fh, json_encode(['custom_id' => $custom, 'method' => 'POST', 'url' => '/v1/chat/completions',
                    'body' => OpenAiClient::body(self::MODEL, $system, self::numbered($chunk->pluck('alias')->all()))], JSON_UNESCAPED_UNICODE) . "\n");
                $map[$custom] = ['items' => $items->pluck('id')->all(), 'hashes' => $chunk->pluck('alias_hash')->all()];
            }
        }
        fclose($fh);
        if (! $map) {
            @unlink($path);

            return ['peticiones' => 0];
        }
        $fileId = $this->ai()->uploadBatchFile($path);
        $b = $this->ai()->createBatch($fileId, ['observatorio' => 'requirement_catalog.funciones']);
        file_put_contents("{$dir}/funciones_{$stamp}_batch.json", json_encode(['batch' => $b['id'], 'status' => 'enviado', 'map' => $map]));

        return ['peticiones' => count($map), 'lote' => $b['id'], 'archivo' => "funciones_{$stamp}_batch.json"];
    }

    /**
     * Prueba del formato de clasificación con llamadas directas y bloques del tamaño real (no guarda nada).
     * Correcto = cada frase con un solo código y una salida de pocos tokens por frase.
     */
    public function sampleFunctions(int $n = 500): array
    {
        $s = ['frases' => 0, 'una_funcion' => 0, 'ninguna_encaja' => 0, 'sin_respuesta' => 0, 'repetidas' => 0, 'in' => 0, 'out' => 0, 'usd' => 0.0, 'errores' => []];
        $rows = [];
        $families = DB::table(self::ALIASES)->where('class', 'funcion')->whereNull('item_id')->whereNotNull('family')
            ->groupBy('family')->havingRaw('COUNT(*) >= ?', [self::CLASSIFY_CHUNK])->orderByRaw('CRC32(family)')->pluck('family');
        foreach ($families as $family) {
            $take = min(self::CLASSIFY_CHUNK, $n - $s['frases']);
            $items = DB::table(self::ITEMS)->where('class', 'funcion')->where('family', $family)->where('status', '<>', 'descartado')->orderBy('id')->pluck('name')->all();
            if ($take <= 0 || ! $items) {
                continue;
            }
            // Orden por hash = muestra al azar, pero repetible
            $phrases = DB::table(self::ALIASES)->where('class', 'funcion')->whereNull('item_id')->where('family', $family)->orderBy('alias_hash')->limit($take)->pluck('alias')->all();
            $body = OpenAiClient::body(self::MODEL, self::classifySystem($family, $items), self::numbered($phrases));
            $s['frases'] += count($phrases);
            try {
                $res = $this->ai()->chat(self::MODEL, $body['messages'][0]['content'], $body['messages'][1]['content']);
            } catch (Throwable $e) {
                $s['errores'][] = mb_substr($e->getMessage(), 0, 200);

                continue;
            }
            $s['in'] += $res['in'];
            $s['out'] += $res['out'];
            $s['usd'] += Cost::usd(self::MODEL, $res['in'], $res['cached'], $res['out']);
            // El JSON se queda con la última clave repetida: se cuentan en el texto
            preg_match_all('/"(\d+)"\s*:/', $res['content'], $keys);
            $s['repetidas'] += count($keys[1]) - count(array_unique($keys[1]));
            $codes = self::codes($res['rows'], count($phrases), count($items));
            $s['sin_respuesta'] += count($phrases) - count($codes);
            foreach ($codes as $i => $code) {
                $code > 0 ? $s['una_funcion']++ : $s['ninguna_encaja']++;
                $rows[] = [$family, $phrases[$i], $code > 0 ? $items[$code - 1] : '—'];
            }
        }
        $s['usd'] = round($s['usd'], 4);

        return $s + ['tokens_por_frase' => round($s['out'] / max(1, $s['frases']), 1), 'filas' => $rows];
    }

    private static function classifySystem(string $family, array $names): string
    {
        $list = implode("\n", array_map(fn ($nm, $k) => ($k + 1) . '. ' . $nm, $names, array_keys($names)));

        return str_replace(['{familia}', '{lista}'], [$family, $list], self::CLASSIFY_PROMPT);
    }

    private static function numbered(array $phrases): string
    {
        return implode("\n", array_map(fn ($p, $i) => "{$i}. {$p}", $phrases, array_keys($phrases)));
    }

    /** {"frase": código} → [frase => código] solo con números de frase y códigos que existen. */
    public static function codes(array $rows, int $phrases, int $items): array
    {
        $out = [];
        foreach ($rows as $i => $code) {
            if (is_int($i) && $i >= 0 && $i < $phrases && is_numeric($code) && (int) $code >= 0 && (int) $code <= $items) {
                $out[$i] = (int) $code;
            }
        }

        return $out;
    }

    /** Recoge los lotes de funciones terminados y asigna cada frase a su elemento. */
    public function collectFunctions(): array
    {
        $out = [];
        foreach (glob(storage_path('app/requirements/catalog/funciones_*_batch.json')) ?: [] as $file) {
            $state = json_decode((string) file_get_contents($file), true);
            if (($state['status'] ?? '') !== 'enviado') {
                continue;
            }
            $b = $this->ai()->batch($state['batch']);
            $status = $b['status'] ?? 'desconocido';
            if ($status !== 'completed' || empty($b['output_file_id'])) {
                if (in_array($status, ['failed', 'expired', 'cancelled', 'completed'], true)) {
                    $state['status'] = $status;
                    file_put_contents($file, json_encode($state));
                }
                $out[basename($file)] = $status . ' ' . json_encode($b['request_counts'] ?? []);
                continue;
            }
            $path = str_replace('_batch.json', '_output.jsonl', $file);
            $this->ai()->download($b['output_file_id'], $path);
            $s = ['asignadas' => 0, 'sin_funcion' => 0, 'sin_respuesta' => 0, 'errores' => 0, 'in' => 0, 'out' => 0];
            $fh = fopen($path, 'r');
            while (($line = fgets($fh)) !== false) {
                $j = json_decode($line, true);
                $m = $state['map'][$j['custom_id'] ?? ''] ?? null;
                if (! $m || (int) data_get($j, 'response.status_code') !== 200) {
                    $s['errores']++;

                    continue;
                }
                $res = OpenAiClient::parseCompletion(data_get($j, 'response.body', []));
                $s['in'] += $res['in'];
                $s['out'] += $res['out'];
                $codes = self::codes($res['rows'], count($m['hashes']), count($m['items']));
                $assign = [];
                foreach ($codes as $i => $code) {
                    if ($code > 0) {
                        $assign[$m['items'][$code - 1]][] = $m['hashes'][$i];
                    } else {
                        $s['sin_funcion']++;
                    }
                }
                $s['sin_respuesta'] += count($m['hashes']) - count($codes);
                foreach ($assign as $item => $hashes) {
                    $s['asignadas'] += DB::table(self::ALIASES)->whereIn('alias_hash', $hashes)->whereNull('item_id')
                        ->update(['item_id' => $item, 'origin' => 'ia', 'updated_at' => now()]);
                }
            }
            fclose($fh);
            $s['usd'] = round(Cost::usd(self::MODEL, $s['in'], 0, $s['out'], true), 4);
            $state['status'] = 'completado';
            $state['result'] = $s;
            file_put_contents($file, json_encode($state));
            $out[basename($file)] = $s;
        }

        return $out;
    }

    // ───────────────────────── IA ─────────────────────────

    /** Una llamada directa; suma tokens y costo en $s. Devuelve las filas de "r" ([] si falla). */
    private function call(string $system, string $user, array &$s): array
    {
        try {
            $res = $this->ai()->chat(self::MODEL, $system, $user);
        } catch (Throwable $e) {
            $s['errores'][] = mb_substr($e->getMessage(), 0, 200);

            return [];
        }
        $s['in'] += $res['in'];
        $s['out'] += $res['out'];
        $s['usd'] = round($s['usd'] + Cost::usd(self::MODEL, $res['in'], $res['cached'], $res['out']), 4);

        return $res['rows'];
    }

    private function ai(): OpenAiClient
    {
        return $this->ai ??= new OpenAiClient;
    }

    public const TYPE_LABELS = [
        'tecnologia' => 'tecnologías y herramientas', 'conocimiento' => 'conocimientos técnicos', 'certificacion' => 'certificaciones',
        'dominio' => 'sectores o dominios de negocio', 'otro' => 'otros requisitos', 'blando' => 'habilidades blandas',
    ];

    private const GROUP_PROMPT = <<<'TXT'
Eres el editor del catálogo de requisitos de ofertas de empleo TI. Recibes frases numeradas, todas del tipo "{tipo}".
Agrupa las que nombran exactamente lo mismo: sinónimos, traducciones (inglés/alemán/español), singular y plural, sigla y
nombre completo, distinto orden o versión ("APIs REST" = "REST APIs" = "API RESTful"; "Go" = "Golang"; "K8s" =
"Kubernetes"; "Angular 15" = "Angular"; "trabajo en equipo" = "teamwork" = "colaboración en equipo").
No agrupes cosas distintas aunque se parezcan (Java ≠ JavaScript; AWS ≠ Azure; SQL ≠ PostgreSQL; Scrum ≠ Kanban) ni
metas una herramienta concreta en su categoría (PostgreSQL no va en "Bases de datos"; "AWS Lambda" no va en "AWS").
Nombre del grupo: el nombre oficial del producto, lenguaje, estándar o certificación (en su forma habitual: "Python",
"CI/CD", "AWS Certified Solutions Architect"); para conceptos y habilidades, una frase corta en español con mayúscula
inicial ("Metodologías ágiles", "Comunicación").
Responde solo JSON: {"r":[["Nombre", número, número, ...], ...]} con cada número exactamente una vez (una frase sola
forma su propio grupo).
TXT;

    private const MERGE_PROMPT = <<<'TXT'
Eres el editor del catálogo de requisitos de ofertas de empleo TI. Recibes nombres numerados de elementos del tipo
"{tipo}". Encuentra SOLO los pares que son exactamente el mismo elemento escrito de otra forma: sinónimo, traducción,
sigla y nombre completo, singular/plural ("Go" = "Golang"; "K8s" = "Kubernetes"; "Agile" = "Metodologías ágiles";
"Teamwork" = "Trabajo en equipo"; "Microsoft AZ-900" = "Azure Fundamentals (AZ-900)").
NO unas: siglas distintas (CISSP ≠ CISM ≠ CISA ≠ CISO); productos, certificaciones o niveles distintos del mismo
fabricante (AZ-104 ≠ AZ-900; Security+ ≠ Network+; Associate ≠ Professional; AWS ≠ AWS Lambda); lenguajes distintos
(Java ≠ JavaScript; SQL ≠ PostgreSQL); una herramienta con su categoría; un nombre genérico ("Certificaciones AWS",
"Bases de datos") con algo concreto. Que estén cerca en la lista no significa nada. Ante la duda, no unas.
Responde solo JSON con pares: {"r":[[número_principal, número_duplicado], ...]}; el principal es el nombre más claro.
Un duplicado puede aparecer en un solo par. Lo normal es que haya pocos o ninguno: {"r":[]}.
TXT;

    private const PROPOSE_PROMPT = <<<'TXT'
Eres analista de puestos TI. Recibes funciones (responsabilidades) extraídas de ofertas de empleo de la familia de roles
"{familia}". Propón entre 20 y 40 funciones canónicas que cubran casi todas: cada una, una frase corta en español que
empiece con verbo en infinitivo ("Desarrollar y mantener aplicaciones", "Diseñar la arquitectura de soluciones",
"Brindar soporte a usuarios"). Que no se solapen: cada frase de la lista debe caber en una sola (una función
para incidentes, no tres). Sin mencionar tecnologías concretas, sin funciones de otras familias
salvo las comunes (colaborar con otros equipos, documentar, mentorizar). Responde solo JSON: {"r":["…", "…"]}.
TXT;

    private const CONDENSE_PROMPT = <<<'TXT'
Esta lista de funciones de la familia de roles TI "{familia}" es demasiado larga y detallada. Resúmela en un máximo de
{n} funciones generales que, juntas, cubran toda la lista: une las que tratan de lo mismo en una sola más amplia. Cada
una: frase corta en español que empiece con verbo en infinitivo, sin tecnologías concretas y sin solaparse con las demás.
Responde solo JSON: {"r":["…", "…"]} con {n} frases como máximo.
TXT;

    private const CLASSIFY_PROMPT = <<<'TXT'
Clasifica funciones (responsabilidades) de ofertas de empleo TI de la familia "{familia}" en esta lista de funciones
canónicas:
{lista}
0. Ninguna encaja
Recibes frases numeradas. Asigna a cada frase el número de la función canónica que mejor la describe (0 si ninguna).
Responde solo JSON: un objeto con cada número de frase, una sola vez y en orden, y su único código:
{"r":{"0":12,"1":3,"2":0}}
TXT;
}
