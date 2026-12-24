<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class DeleteTestQuotes extends Command
{
    protected $signature = 'cotizaciones:borrar-pruebas {--force : Omite la confirmación} {--simular : Solo muestra los conteos}';

    protected $description = 'Borra todas las cotizaciones de prueba y reinicia sus folios, conservando los demás datos';

    public function handle(): int
    {
        $this->table(['Registro', 'Cantidad'], [
            ['Cotizaciones', DB::table('quotes')->count()],
            ['Partidas', DB::table('quote_items')->count()],
            ['Secuencias COT-%', DB::table('sequences')->where('key', 'like', 'COT-%')->count()],
        ]);
        $references = $this->references();
        $this->table(['Referencia', 'Registros ligados', 'Al borrar'], array_map(fn ($reference) => [
            $reference['table'].'.'.implode(', ', $reference['columns']),
            $this->referencingRows($reference)->count(),
            $reference['on_delete'],
        ], $references));
        $this->line('Archivos guardados: 0. Los PDF de cotización se generan al descargarlos y no se almacenan.');

        if ($this->option('simular')) {
            $this->info('Simulación: no se modificó ningún registro.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('¿Borrar TODAS las cotizaciones y sus partidas y reiniciar los folios COT?', false)) {
            $this->info('Operación cancelada. No se borró ningún registro.');

            return self::SUCCESS;
        }

        try {
            $deleted = DB::transaction(function () {
                foreach ($this->references() as $reference) {
                    if (! in_array(strtolower($reference['on_delete']), ['set null', 'cascade'], true) && $this->referencingRows($reference)->exists()) {
                        throw new RuntimeException('No se borró nada: referencia restrictiva en '.$reference['table'].'.'.implode(', ', $reference['columns']).'.');
                    }
                }

                return [
                    'partidas' => DB::table('quote_items')->delete(),
                    'cotizaciones' => DB::table('quotes')->delete(),
                    'secuencias' => DB::table('sequences')->where('key', 'like', 'COT-%')->delete(),
                ];
            });
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($deleted as $label => $count) {
            $this->info("Se borraron {$count} {$label}.");
        }
        $this->info('Siguiente folio: COT-'.now()->year.'-0001');

        return self::SUCCESS;
    }

    private function references(): array
    {
        $references = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                if ($foreignKey['foreign_table'] === 'quotes') {
                    $references[] = ['table' => $table] + $foreignKey;
                }
            }
        }

        return $references;
    }

    private function referencingRows(array $reference): Builder
    {
        $query = DB::table($reference['table']);
        foreach ($reference['columns'] as $index => $column) {
            $query->whereIn($column, DB::table('quotes')->select($reference['foreign_columns'][$index]));
        }

        return $query;
    }
}
