<?php

namespace App\Console\Commands\Vera;

use App\Services\JobRoles\ValidOffers;
use App\Services\Vera\VeraSql;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pasa a las vistas vera_* los SQL guardados de VERA (sqltrainings) y los de los widgets (dashboard_widgets). Cambia solo
 * los nombres de tabla, prueba cada consulta y guarda el original en vera_sql_backups. Lo que no funciona con las vistas
 * queda igual y marcado "revisar": no se ejecuta ni se sugiere. Se puede repetir; no borra nada.
 *
 *   php artisan vera:use-valid-views --dry-run    qué cambiaría
 *   php artisan vera:use-valid-views              aplica y recalcula los widgets
 *   php artisan vera:use-valid-views --rollback   devuelve todo a como estaba
 */
class UseValidViewsCommand extends Command
{
    protected $signature = 'vera:use-valid-views
        {--dry-run : solo prueba y muestra el resultado}
        {--rollback : devuelve los SQL y widgets a su estado original}';

    protected $description = 'Pasa los SQL guardados de VERA y los widgets a las vistas con los filtros de los indicadores';

    public function handle(): int
    {
        if ($this->option('rollback')) {
            return $this->rollback();
        }
        if (! ValidOffers::available()) {
            $this->error('Falta calcular las ofertas válidas: php artisan indicators:refresh-all --only=ofertas_validas');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $count = ['migrado' => 0, 'revisar' => 0];
        $review = [];

        $trainings = DB::table('sqltrainings')->whereNotNull('sql_validated')->where('sql_validated', '<>', '')->orderBy('id')
            ->get(['id', 'query_text', 'sql_validated']);
        foreach ($trainings as $t) {
            [$after, $error] = $this->convert($t->sql_validated);
            $count[$error === null ? 'migrado' : 'revisar']++;
            if ($error !== null) {
                $review[] = ["consulta {$t->id}", mb_substr((string) $t->query_text, 0, 60), $error];
            }
            if (! $dry) {
                DB::transaction(function () use ($t, $after, $error) {
                    $this->backup('training', $t->id, $t->sql_validated, $after, $error);
                    if ($error === null && $after !== $t->sql_validated) {
                        DB::table('sqltrainings')->where('id', $t->id)->update(['sql_validated' => $after, 'updated_at' => now()]);
                    }
                });
            }
        }
        $this->info(sprintf('Consultas guardadas: %d pasan a las vistas, %d por revisar.', $count['migrado'], $count['revisar']));

        $table = [];
        foreach (DB::table('dashboard_widgets')->orderBy('id')->get(['id', 'title', 'data_source', 'options']) as $w) {
            $source = json_decode((string) $w->data_source, true) ?: [];
            $sql = $source['sql_query'] ?? null;
            if (! $sql) {
                continue;
            }
            [$after, $error] = $this->convert($sql);
            $rows = [];
            if ($error === null) {
                try {
                    $rows = VeraSql::widgetRows(VeraSql::run($after));
                } catch (\Throwable $e) {
                    $error = mb_substr($e->getMessage(), 0, 300);
                }
            }
            $table[] = [$w->id, mb_substr((string) $w->title, 0, 45), $this->firstRow($source['rows'] ?? []), $error ?? ($this->firstRow($rows) ?: 'sin filas')];
            if (! $dry) {
                DB::transaction(function () use ($w, $source, $after, $rows, $error) {
                    $options = $error === null ? $this->withoutOldFilter($w->options, $rows) : $w->options;
                    $this->backup('widget', $w->id, $w->data_source, $after, $error, $options !== $w->options ? $w->options : null);
                    if ($error === null) {
                        DB::table('dashboard_widgets')->where('id', $w->id)->update([
                            'data_source' => json_encode(['sql_query' => $after, 'rows' => $rows] + $source, JSON_UNESCAPED_UNICODE),
                            'options' => $options, 'updated_at' => now(),
                        ]);
                    }
                });
            }
        }
        $this->table(['Widget', 'Título', 'Primera fila antes', 'Primera fila ahora'], $table);
        if ($review) {
            $this->table(['Por revisar', 'Pregunta', 'Motivo'], $review);
        }
        $this->info($dry ? 'Simulación: no se cambió nada.' : 'Listo. Para deshacer: php artisan vera:use-valid-views --rollback');

        return self::SUCCESS;
    }

    /** @return array{0: string, 1: ?string}  [SQL con vistas, motivo si no sirve] */
    private function convert(string $sql): array
    {
        $after = VeraSql::useViews($sql);
        try {
            $after = VeraSql::check($after);
            DB::select('EXPLAIN ' . $after);   // tablas y columnas existen; no ejecuta la consulta

            return [$after, null];
        } catch (\Throwable $e) {
            return [$after, mb_substr($e->getMessage(), 0, 150)];
        }
    }

    /** Guarda el original la primera vez; las siguientes solo actualizan el resultado. */
    private function backup(string $target, int $id, string $before, string $after, ?string $error, ?string $options = null): void
    {
        $row = ['after' => $after, 'status' => $error === null ? 'migrado' : 'revisar', 'message' => $error, 'updated_at' => now()];
        if ($options !== null) {
            $row['before_options'] = $options;
        }
        $updated = DB::table('vera_sql_backups')->where(['target' => $target, 'target_id' => $id])->update($row);
        if ($updated === 0) {
            DB::table('vera_sql_backups')->insertOrIgnore($row + ['target' => $target, 'target_id' => $id, 'before' => $before, 'created_at' => now()]);
        }
    }

    /** Quita el filtro guardado del gráfico si nombra etiquetas que ya no salen: ocultaría casi todas las filas nuevas. */
    private function withoutOldFilter(?string $options, array $rows): ?string
    {
        $o = json_decode((string) $options, true) ?: [];
        $values = array_merge(...array_map('array_values', $rows ?: [[]]));
        if (empty($o['filters']['activeLabels']) || ! array_diff($o['filters']['activeLabels'], array_map('strval', $values))) {
            return $options;
        }
        unset($o['filters']);

        return json_encode($o, JSON_UNESCAPED_UNICODE);
    }

    private function rollback(): int
    {
        $n = ['training' => 0, 'widget' => 0];
        foreach (DB::table('vera_sql_backups')->orderBy('id')->get() as $b) {
            [$table, $column] = $b->target === 'training' ? ['sqltrainings', 'sql_validated'] : ['dashboard_widgets', 'data_source'];
            $n[$b->target] += DB::table($table)->where('id', $b->target_id)
                ->update([$column => $b->before] + ($b->before_options !== null ? ['options' => $b->before_options] : []));
            DB::table('vera_sql_backups')->where('id', $b->id)->delete();
        }
        $this->info("Restaurado: {$n['training']} consultas y {$n['widget']} widgets. VERA no ejecuta consultas sobre las tablas sin filtrar:"
            . ' para volver del todo hay que revertir también el código.');

        return self::SUCCESS;
    }

    private function firstRow(array $rows): string
    {
        return isset($rows[0]) ? mb_substr(implode(' · ', array_map('strval', (array) $rows[0])), 0, 45) : '';
    }
}
