<?php

namespace App\Console\Commands;

use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

class MigrateDataToMysql extends Command
{
    protected $signature = 'datos:migrar-mysql {origen=storage/app/migracion/database.sqlite} {--simular} {--forzar}';

    protected $description = 'Copia una base SQLite al destino configurado conservando IDs y datos';

    private const EXCLUDED = ['migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'];

    public function handle(): int
    {
        $path = realpath($this->argument('origen')) ?: realpath(base_path($this->argument('origen')));
        if (! $path || ! is_file($path) || ! is_readable($path)) {
            $this->error('No se puede leer el archivo SQLite de origen.');

            return self::FAILURE;
        }
        $destination = DB::connection();
        if (! in_array($destination->getDriverName(), ['mysql', 'sqlite'], true)) {
            $this->error('El destino debe ser MySQL o SQLite.');

            return self::FAILURE;
        }
        if ($destination->getDriverName() === 'sqlite' && realpath($destination->getDatabaseName()) === $path) {
            $this->error('El origen y el destino deben ser bases distintas.');

            return self::FAILURE;
        }
        $connectionName = 'data_migration_source';
        config(['database.connections.'.$connectionName => [
            'driver' => 'sqlite', 'database' => $path, 'prefix' => '',
            'options' => [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY],
        ]]);
        DB::purge($connectionName);
        $source = DB::connection($connectionName);
        $schema = $destination->getSchemaBuilder();
        $sourceSchema = $source->getSchemaBuilder();
        $foreignKeysDisabled = false;
        try {
            $source->beginTransaction();
            if (! $schema->hasTable('migrations') || ! $sourceSchema->hasTable('migrations')
                || $destination->table('migrations')->orderBy('migration')->pluck('migration')->all()
                    !== $source->table('migrations')->orderBy('migration')->pluck('migration')->all()) {
                throw new DomainException('Las migraciones no coinciden. Corre php artisan migrate --force en el destino y actualiza también la copia de origen antes de reintentar.');
            }
            $tables = array_values(array_diff($sourceSchema->getTableListing(schemaQualified: false), self::EXCLUDED));
            $destinationTables = array_values(array_diff($schema->getTableListing(schemaQualified: false), self::EXCLUDED));
            sort($tables);
            sort($destinationTables);
            if ($tables !== $destinationTables) {
                throw new DomainException('Las tablas no coinciden. Corre php artisan migrate --force y revisa la copia de origen.');
            }
            $rows = [];
            $occupied = false;
            foreach ($tables as $table) {
                $columns = $sourceSchema->getColumnListing($table);
                $targetColumns = $schema->getColumnListing($table);
                sort($columns);
                sort($targetColumns);
                if ($columns !== $targetColumns) {
                    throw new DomainException('Las columnas de '.$table.' no coinciden. Corre php artisan migrate --force y revisa la copia de origen.');
                }
                $targetCount = $destination->table($table)->count();
                $occupied = $occupied || $targetCount > 0;
                $rows[$table] = [$table, $source->table($table)->count(), $targetCount];
            }
            $this->table(['Tabla', 'Origen', 'Destino actual'], array_values($rows));
            if ($occupied && ! $this->option('forzar')) {
                throw new DomainException('El destino ya tiene datos. Usa --forzar únicamente si quieres reemplazarlos.');
            }
            if ($this->option('simular')) {
                $this->info('Simulación: se copiarían estas tablas en lotes de 500, conservando IDs. No se modificó ninguna base.');

                return self::SUCCESS;
            }
            $schema->disableForeignKeyConstraints();
            $foreignKeysDisabled = true;
            $destination->transaction(function () use ($source, $destination, $tables, &$rows): void {
                foreach ($tables as $table) {
                    $destination->table($table)->delete();
                }
                foreach ($tables as $table) {
                    // Query Builder conserva JSON, cifrados y fechas sin ejecutar casts ni eventos de modelos.
                    $batch = [];
                    foreach ($source->table($table)->cursor() as $row) {
                        $batch[] = (array) $row;
                        if (count($batch) === 500) {
                            $destination->table($table)->insert($batch);
                            $batch = [];
                        }
                    }
                    if ($batch !== []) {
                        $destination->table($table)->insert($batch);
                    }
                    $rows[$table][2] = $destination->table($table)->count();
                }
                $this->table(['Tabla', 'Origen', 'Destino final'], array_values($rows));
                foreach ($rows as [$table, $expected, $actual]) {
                    if ($expected !== $actual) {
                        throw new DomainException('Los conteos no coinciden en '.$table.'. Se revirtió la copia.');
                    }
                }
            });
            $this->info('Copia completa: todos los conteos coinciden.');

            return self::SUCCESS;
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            // Los errores SQL pueden contener contraseñas o datos personales de las filas.
            $this->error('No se pudo completar la copia ('.$exception::class.'). Revisa el esquema y la conexión. Se revirtieron los cambios de datos.');

            return self::FAILURE;
        } finally {
            if ($foreignKeysDisabled) {
                $schema->enableForeignKeyConstraints();
            }
            if ($source->transactionLevel() > 0) {
                $source->rollBack();
            }
            DB::purge($connectionName);
            config(['database.connections.'.$connectionName => null]);
        }
    }
}
