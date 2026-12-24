<?php

namespace Tests\Feature;

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MigrateDataTest extends TestCase
{
    use DatabaseMigrations;

    private string $sourcePath;

    private Connection $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sourcePath = tempnam(storage_path('framework/testing'), 'migration-');
        config(['database.connections.migration_fixture' => [
            'driver' => 'sqlite', 'database' => $this->sourcePath, 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        Artisan::call('migrate', ['--database' => 'migration_fixture', '--force' => true]);
        $this->source = DB::connection('migration_fixture');
        $this->source->table('users')->insert([
            'id' => 73, 'name' => 'Dueño', 'email' => 'prueba@example.test', 'password' => 'hash-de-prueba',
            'two_factor_secret' => 'cifrado-sin-transformar', 'created_at' => '2026-11-01 10:20:30',
        ]);
        $this->source->table('categories')->insert(['id' => 42, 'name' => 'Memoria', 'slug' => 'memoria']);
        $this->source->table('products')->insert([
            'id' => 819, 'category_id' => 42, 'sku' => 'RAM-819', 'slug' => 'ram-819', 'name' => 'Memoria de prueba',
            'price' => '1234.56', 'is_published' => true,
            'specs' => '{"rgb":false,"capacity_gb":16,"sockets":["AM5"],"nota":"México"}',
            'spec_sources' => '{"capacity_gb":"manual"}',
            'spec_conflicts' => '[]', 'deleted_at' => '2026-11-02 12:00:00',
        ]);
        $this->source->table('product_images')->insert(['id' => 16, 'product_id' => 819, 'path' => 'products/foto.webp']);
        $this->source->table('settings')->insert(['key' => 'branding', 'value' => '{"logo":"branding/logo.png"}']);
        $this->source->table('password_reset_tokens')->insert(['email' => 'prueba@example.test', 'token' => 'token-sin-transformar']);
        $this->source->table('cache')->insert(['key' => 'excluir', 'value' => 'no copiar', 'expiration' => 1]);
        $this->source->table('sessions')->insert(['id' => 'sesion', 'payload' => 'no copiar', 'last_activity' => 1]);
    }

    protected function tearDown(): void
    {
        DB::purge('migration_fixture');
        unlink($this->sourcePath);
        parent::tearDown();
    }

    public function test_copies_all_domain_tables_ids_json_booleans_dates_and_ciphertext_in_batches(): void
    {
        for ($i = 1000; $i < 1502; $i++) {
            $this->source->table('categories')->insert(['id' => $i, 'parent_id' => 42, 'name' => 'Categoría '.$i, 'slug' => 'categoria-'.$i]);
        }
        $before = hash_file('sha256', $this->sourcePath);
        $this->artisan('datos:migrar-mysql', ['origen' => $this->sourcePath])
            ->expectsOutputToContain('todos los conteos coinciden')->assertSuccessful();
        foreach (['users', 'categories', 'products', 'product_images', 'settings', 'password_reset_tokens'] as $table) {
            $this->assertSame($this->source->table($table)->get()->toJson(), DB::table($table)->get()->toJson());
        }
        $this->assertSame(503, DB::table('categories')->count());
        $this->assertDatabaseCount('cache', 0);
        $this->assertDatabaseCount('sessions', 0);
        $this->assertDatabaseCount('migrations', $this->source->table('migrations')->count());
        $this->assertSame($before, hash_file('sha256', $this->sourcePath));
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_simulation_is_read_only_even_with_force(): void
    {
        DB::table('settings')->insert(['key' => 'original', 'value' => 'conservar']);
        $this->artisan('datos:migrar-mysql', ['origen' => $this->sourcePath, '--simular' => true, '--forzar' => true])->assertSuccessful();
        $this->assertDatabaseHas('settings', ['key' => 'original']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_refuses_nonempty_destination_unless_forced(): void
    {
        DB::table('settings')->insert(['key' => 'original', 'value' => 'conservar']);
        $this->artisan('datos:migrar-mysql', ['origen' => $this->sourcePath])
            ->expectsOutputToContain('ya tiene datos')->assertFailed();
        $this->assertDatabaseHas('settings', ['key' => 'original']);
        $this->artisan('datos:migrar-mysql', ['origen' => $this->sourcePath, '--forzar' => true])->assertSuccessful();
        $this->assertDatabaseMissing('settings', ['key' => 'original']);
        $this->assertDatabaseHas('products', ['id' => 819]);
        $this->artisan('datos:migrar-mysql', ['origen' => $this->sourcePath, '--forzar' => true])->assertSuccessful();
    }

    public function test_refuses_mismatched_migrations_even_with_force(): void
    {
        $this->source->table('migrations')->where('id', $this->source->table('migrations')->max('id'))->delete();
        $this->artisan('datos:migrar-mysql', ['origen' => $this->sourcePath, '--forzar' => true])
            ->expectsOutputToContain('php artisan migrate --force')->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_missing_source_and_same_database_are_rejected(): void
    {
        $this->artisan('datos:migrar-mysql', ['origen' => $this->sourcePath.'-missing'])->assertFailed();
        config(['database.default' => 'migration_fixture']);
        $this->artisan('datos:migrar-mysql', ['origen' => $this->sourcePath, '--forzar' => true])
            ->expectsOutputToContain('bases distintas')->assertFailed();
        config(['database.default' => 'sqlite']);
    }

    public function test_rolls_back_failed_copy_and_restores_foreign_keys_without_printing_row_values(): void
    {
        $this->source->getSchemaBuilder()->table('users', fn (Blueprint $table) => $table->string('name')->nullable()->change());
        $this->source->table('users')->where('id', 73)->update(['name' => null]);
        DB::table('settings')->insert(['key' => 'original', 'value' => 'conservar']);
        $this->artisan('datos:migrar-mysql', ['origen' => $this->sourcePath, '--forzar' => true])
            ->doesntExpectOutputToContain('cifrado-sin-transformar')->assertFailed();
        $this->assertDatabaseHas('settings', ['key' => 'original']);
        $this->assertDatabaseCount('products', 0);
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }
}
