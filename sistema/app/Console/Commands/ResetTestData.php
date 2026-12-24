<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Deja el sistema listo para producción: borra ventas, cotizaciones, servicio y clientes de prueba,
 * regresa al inventario lo que descontaron las ventas no canceladas y reinicia los folios.
 * No toca catálogo, usuarios, ajustes, banners ni armados.
 */
class ResetTestData extends Command
{
    protected $signature = 'datos:reiniciar-pruebas {--force : Omite la confirmación} {--simular : Solo muestra lo que haría}
        {--conservar-usuario= : Correo del único usuario que se conserva (queda como dueño y se le pide contraseña nueva)}';

    protected $description = 'Borra ventas, cotizaciones, servicio y clientes de prueba, regresa existencias y reinicia folios';

    /** Orden de borrado: primero las tablas hijas. */
    private const TABLES = [
        'cash_movements', 'sale_payments', 'sale_token_aliases', 'warranty_items', 'warranties', 'sale_items', 'sales',
        'cash_sessions', 'quote_items', 'quotes', 'service_order_events', 'service_orders', 'service_visits', 'service_plans',
    ];

    private const FOLIOS = ['VTA', 'COT', 'OS', 'GAR', 'POL'];

    private ?array $keys = null;

    public function handle(): int
    {
        $tables = array_values(array_filter(self::TABLES, fn (string $table) => Schema::hasTable($table)));
        $restock = $this->restock();
        $customers = $this->customersToDelete($tables);
        $sequences = $this->sequences()->pluck('key');

        $keepUser = null;
        $usersToDelete = collect();
        if (filled($email = $this->option('conservar-usuario'))) {
            $keepUser = DB::table('users')->whereRaw('LOWER(email) = ?', [strtolower(trim($email))])->first();
            if (! $keepUser) {
                $this->error("No existe el usuario {$email}. No se borró nada.");

                return self::FAILURE;
            }
            $usersToDelete = DB::table('users')->where('id', '!=', $keepUser->id)->pluck('id');
        }

        $this->table(['Tabla', 'Se borran'], [
            ...array_map(fn (string $table) => [$table, DB::table($table)->count()], $tables),
            ['customers (se conserva Público en general)', $customers->count()],
            ['sequences ('.implode(', ', self::FOLIOS).')', $sequences->count()],
            ...($keepUser ? [["users (se conserva {$keepUser->email})", $usersToDelete->count()]] : []),
        ]);
        if ($keepUser) {
            $this->info("Usuario que se conserva: {$keepUser->name} <{$keepUser->email}>, rol actual {$keepUser->role}. Quedará como dueño activo, con contraseña nueva y sin sesiones abiertas.");
            if (! empty($keepUser->two_factor_confirmed_at ?? null)) {
                $this->warn('Tiene verificación en dos pasos activa; la seguirá pidiendo al entrar.');
            }
        }
        $this->info(sprintf(
            'Existencias a regresar: %d productos, %d piezas en tienda y %d de 24 h.',
            $restock->count(), $restock->sum('stock'), $restock->sum('stock_24h'),
        ));

        $blocked = $this->blockingReferences($tables);
        if ($blocked !== []) {
            $this->error('No se borró nada: hay registros que se conservan ligados a lo que se borraría:');
            foreach ($blocked as $line) {
                $this->line(' - '.$line);
            }

            return self::FAILURE;
        }

        if ($this->option('simular')) {
            $this->info('Simulación: no se modificó ningún registro.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && $this->ask('Esto borra los datos de prueba sin vuelta atrás. Escribe REINICIAR para continuar') !== 'REINICIAR') {
            $this->info('Operación cancelada. No se borró ningún registro.');

            return self::SUCCESS;
        }

        $password = null;
        if ($keepUser) {
            $password = $this->secret("Nueva contraseña para {$keepUser->email} (mínimo 10 caracteres)");
            if (! is_string($password) || mb_strlen($password) < 10 || $this->secret('Repite la contraseña') !== $password) {
                $this->error('La contraseña es muy corta o no coincide. No se borró nada.');

                return self::FAILURE;
            }
        }

        $backup = $this->backup($tables, $customers, $restock, $usersToDelete);
        if ($backup === null) {
            $this->error('No se pudo escribir el respaldo en storage/app/respaldos. No se borró nada.');

            return self::FAILURE;
        }
        $this->info('Respaldo: '.$backup);

        $deleted = DB::transaction(function () use ($tables, $customers, $restock, $keepUser, $usersToDelete, $password) {
            foreach ($restock as $row) {
                DB::table('products')->where('id', $row->id)->update([
                    'stock' => DB::raw('COALESCE(stock, 0) + '.(int) $row->stock),
                    'stock_24h' => DB::raw('COALESCE(stock_24h, 0) + '.(int) $row->stock_24h),
                ]);
            }

            foreach ($this->nullableReferences($tables) as $reference) {
                DB::table($reference['table'])->whereNotNull($reference['column'])->update([$reference['column'] => null]);
            }

            $deleted = [];
            foreach ($tables as $table) {
                $deleted[$table] = DB::table($table)->delete();
            }
            $deleted['customers'] = $customers->chunk(500)->sum(fn (Collection $ids) => DB::table('customers')->whereIn('id', $ids)->delete());
            $deleted['sequences'] = $this->sequences()->delete();

            if ($keepUser) {
                // Lo que se conserva (cambios de precio, etc.) queda a nombre del usuario conservado o sin usuario.
                foreach ($this->foreignKeys() as $reference) {
                    if ($reference['foreign_table'] !== 'users' || $reference['table'] === 'users' || in_array($reference['table'], $tables, true)) {
                        continue;
                    }
                    DB::table($reference['table'])->whereIn($reference['column'], $usersToDelete)
                        ->update([$reference['column'] => $reference['on_delete'] === 'set null' ? null : $keepUser->id]);
                }
                foreach (['sessions', 'password_reset_tokens'] as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->delete();
                    }
                }
                $deleted['users'] = $usersToDelete->chunk(500)->sum(fn (Collection $ids) => DB::table('users')->whereIn('id', $ids)->delete());
                DB::table('users')->where('id', $keepUser->id)->update([
                    'password' => Hash::make($password), 'remember_token' => null, 'role' => 'owner', 'is_active' => true, 'updated_at' => now(),
                ]);
            }

            return $deleted;
        });

        foreach ($deleted as $table => $count) {
            $this->line("Se borraron {$count} registros de {$table}.");
        }
        $this->info(sprintf('Se regresaron %d piezas en tienda y %d de 24 h a %d productos.', $restock->sum('stock'), $restock->sum('stock_24h'), $restock->count()));
        $this->info('Siguientes folios: '.implode(', ', array_map(fn (string $prefix) => $prefix.'-'.now()->year.'-0001', self::FOLIOS)));
        if ($keepUser) {
            $this->info("Único usuario: {$keepUser->email} (dueño). Contraseña cambiada; todas las sesiones se cerraron.");
        }

        return self::SUCCESS;
    }

    /** Piezas que tomaron las ventas no canceladas (las canceladas ya las regresaron). */
    private function restock(): Collection
    {
        if (! Schema::hasTable('sale_items')) {
            return collect();
        }

        return DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.status', '!=', 'cancelled')
            ->groupBy('sale_items.product_id')
            ->selectRaw('sale_items.product_id as id, SUM(sale_items.stock_taken) as stock, SUM(sale_items.stock_24h_taken) as stock_24h')
            ->havingRaw('SUM(sale_items.stock_taken) + SUM(sale_items.stock_24h_taken) > 0')
            ->get()
            ->map(fn ($row) => (object) ['id' => (int) $row->id, 'stock' => (int) $row->stock, 'stock_24h' => (int) $row->stock_24h]);
    }

    /** Todos los clientes menos Público en general y los que sigan ligados a tablas que se conservan. */
    private function customersToDelete(array $tables): Collection
    {
        $keep = DB::table('customers')->where('rfc', 'XAXX010101000')->where('kind', 'mostrador')->pluck('id');

        foreach ($this->foreignKeys() as $reference) {
            if ($reference['foreign_table'] === 'customers' && $reference['table'] !== 'customers' && ! in_array($reference['table'], $tables, true)) {
                $keep = $keep->merge(DB::table($reference['table'])->whereNotNull($reference['column'])->pluck($reference['column']));
            }
        }

        return DB::table('customers')->whereNotIn('id', $keep->unique()->values())->pluck('id');
    }

    private function sequences()
    {
        return DB::table('sequences')->where(function ($query) {
            foreach (self::FOLIOS as $prefix) {
                $query->orWhere('key', 'like', $prefix.'-%');
            }
        });
    }

    /** Referencias desde tablas que se conservan hacia lo que se borra y que no aceptan NULL. */
    private function blockingReferences(array $tables): array
    {
        $blocked = [];
        foreach ($this->foreignKeys() as $reference) {
            if (in_array($reference['table'], $tables, true) || ! in_array($reference['foreign_table'], $tables, true)) {
                continue;
            }
            $linked = DB::table($reference['table'])->whereNotNull($reference['column'])->count();
            if ($linked > 0 && $reference['on_delete'] !== 'set null') {
                $blocked[] = "{$reference['table']}.{$reference['column']} → {$reference['foreign_table']} ({$linked} registros)";
            }
        }

        return $blocked;
    }

    /** Referencias desde tablas que se conservan que se ponen en NULL (p. ej. conversaciones del asistente → cotización). */
    private function nullableReferences(array $tables): array
    {
        return array_values(array_filter(
            $this->foreignKeys(),
            fn (array $reference) => ! in_array($reference['table'], $tables, true)
                && in_array($reference['foreign_table'], $tables, true)
                && $reference['on_delete'] === 'set null',
        ));
    }

    /** Llaves foráneas de una sola columna de todas las tablas: table, column, foreign_table, on_delete. */
    private function foreignKeys(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }

        $keys = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                if (count($foreignKey['columns']) !== 1) {
                    continue;
                }
                $keys[] = [
                    'table' => $table,
                    'column' => $foreignKey['columns'][0],
                    'foreign_table' => $foreignKey['foreign_table'],
                    'on_delete' => strtolower((string) $foreignKey['on_delete']),
                ];
            }
        }

        return $this->keys = $keys;
    }

    private function backup(array $tables, Collection $customers, Collection $restock, Collection $users): ?string
    {
        $data = ['fecha' => now()->toIso8601String(), 'tablas' => []];
        foreach ($tables as $table) {
            $data['tablas'][$table] = DB::table($table)->get();
        }
        $data['tablas']['customers'] = DB::table('customers')->whereIn('id', $customers)->get();
        // Sin contraseñas ni secretos de verificación en dos pasos.
        $data['tablas']['users'] = DB::table('users')->whereIn('id', $users)->get()
            ->map(fn ($user) => collect($user)->except(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes']));
        $data['tablas']['sequences'] = $this->sequences()->get();
        $data['existencias_antes'] = DB::table('products')->whereIn('id', $restock->pluck('id'))->get(['id', 'stock', 'stock_24h']);

        $directory = storage_path('app/respaldos');
        $path = $directory.'/reinicio-'.now()->format('Ymd-His').'.json';
        if (! is_dir($directory) && ! @mkdir($directory, 0755, true)) {
            return null;
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return $json !== false && @file_put_contents($path, $json) !== false ? $path : null;
    }
}
