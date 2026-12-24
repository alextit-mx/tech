<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Setting;
use App\Models\User;
use App\Models\Warranty;
use App\Services\QuoteService;
use App\Support\Sat;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductionCleanupTest extends TestCase
{
    use RefreshDatabase;

    private function quote(): Quote
    {
        $product = Product::factory()->create(['is_published' => true]);

        return app(QuoteService::class)->createFromCart(
            ['name' => 'Prueba', 'phone' => '5512345678'],
            [['product_id' => $product->id]],
            'web',
        );
    }

    public function test_cleanup_preserves_warranty_and_other_business_records_and_restarts_folio(): void
    {
        $quote = $this->quote();
        $user = User::factory()->create();
        $warranty = Warranty::create([
            'folio' => 'GAR-'.now()->year.'-0001', 'customer_id' => $quote->customer_id,
            'user_id' => $user->id, 'quote_id' => $quote->id, 'starts_at' => today(),
        ]);
        $warranty->items()->create(['description' => 'Equipo', 'months' => 12]);
        DB::table('sequences')->insert([
            ['key' => 'COT-2020', 'value' => 90], ['key' => 'GAR-'.now()->year, 'value' => 1],
        ]);

        $this->artisan('cotizaciones:borrar-pruebas', ['--force' => true])
            ->expectsOutputToContain('Siguiente folio: COT-'.now()->year.'-0001')->assertSuccessful();

        $this->assertDatabaseCount('quotes', 0);
        $this->assertDatabaseCount('quote_items', 0);
        $this->assertNull($warranty->fresh()->quote_id);
        $this->assertDatabaseCount('warranty_items', 1);
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertSame(0, DB::table('sequences')->where('key', 'like', 'COT-%')->count());
        $this->assertDatabaseHas('sequences', ['key' => 'GAR-'.now()->year, 'value' => 1]);
        $this->assertSame('COT-'.now()->year.'-0001', $this->quote()->folio);
    }

    public function test_simulation_and_declining_confirmation_preserve_quotes_items_and_sequences(): void
    {
        $quote = $this->quote();
        $before = DB::table('sequences')->get()->toArray();
        $this->artisan('cotizaciones:borrar-pruebas', ['--simular' => true, '--force' => true])
            ->expectsOutputToContain('warranties.quote_id')->assertSuccessful();
        $this->assertDatabaseHas('quotes', ['id' => $quote->id]);
        $this->assertDatabaseCount('quote_items', 1);
        $this->assertEquals($before, DB::table('sequences')->get()->toArray());

        $this->artisan('cotizaciones:borrar-pruebas')
            ->expectsConfirmation('¿Borrar TODAS las cotizaciones y sus partidas y reiniciar los folios COT?', 'no')
            ->assertSuccessful();
        $this->assertDatabaseHas('quotes', ['id' => $quote->id]);
        $this->assertDatabaseCount('quote_items', 1);
        $this->assertEquals($before, DB::table('sequences')->get()->toArray());
    }

    public function test_restrictive_reference_aborts_without_deleting_anything(): void
    {
        $quote = $this->quote();
        Schema::create('quote_restrictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained('quotes')->restrictOnDelete();
        });
        try {
            DB::table('quote_restrictions')->insert(['quote_id' => $quote->id]);
            $this->artisan('cotizaciones:borrar-pruebas', ['--force' => true])
                ->expectsOutputToContain('referencia restrictiva en quote_restrictions.quote_id')->assertFailed();
            $this->assertDatabaseHas('quotes', ['id' => $quote->id]);
            $this->assertDatabaseCount('quote_items', 1);
            $this->assertDatabaseHas('sequences', ['key' => 'COT-'.now()->year, 'value' => 1]);
        } finally {
            Schema::dropIfExists('quote_restrictions');
        }
    }

    public function test_general_public_customer_is_updated_without_duplicates_and_can_be_found_without_phone(): void
    {
        $this->assertSame('Sin obligaciones fiscales', Sat::REGIMES['616']['name']);
        $this->assertSame('Sin efectos fiscales', Sat::CFDI_USES['S01']);
        $this->artisan('clientes:publico-general')->expectsOutputToContain('Cliente creado: ID')->assertSuccessful();
        $customer = Customer::sole();
        $this->assertNull($customer->tax_zip);
        $customer->update(['name' => 'Cambiar', 'phone' => '5512345678', 'email' => 'prueba@example.com']);
        Setting::create(['key' => 'tax_zip', 'value' => '01234']);
        Cache::forget('setting:tax_zip');
        $this->artisan('clientes:publico-general')->expectsOutputToContain('Cliente actualizado: ID '.$customer->id)->assertSuccessful();
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id, 'kind' => 'mostrador', 'name' => 'Público en general',
            'legal_name' => 'PUBLICO EN GENERAL', 'rfc' => 'XAXX010101000',
            'tax_regime' => '616', 'cfdi_use' => 'S01', 'tax_zip' => '01234', 'phone' => null, 'email' => null,
        ]);
        $this->actingAs(User::factory()->create(['role' => 'seller']))
            ->getJson('/admin/customers/lookup?q=Público')->assertOk()
            ->assertJsonPath('0.id', $customer->id)->assertJsonPath('0.phone', null);

        $quote = app(QuoteService::class)->saveFromAdmin(null, [
            'customer_id' => $customer->id, 'status' => 'draft',
            'valid_until' => now()->addDays(3)->toDateString(), 'items' => [],
        ], User::factory()->create(['role' => 'seller']));
        $html = view('pdf.quote', ['quote' => $quote->load('customer', 'items', 'user'), 'logo' => null])->render();
        $this->assertStringContainsString('PUBLICO EN GENERAL', $html);
        $this->assertStringContainsString('XAXX010101000', $html);
        $this->assertStringNotContainsString('TELÉFONO', $html);
        $this->get('/cotizacion/'.$quote->public_token.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_general_public_customer_uses_postal_code_from_business_address(): void
    {
        Setting::create(['key' => 'address', 'value' => 'Calle 1, C.P. 01234, Ciudad de México']);
        Cache::flush();
        $this->artisan('clientes:publico-general')->assertSuccessful();
        $this->assertSame('01234', Customer::sole()->tax_zip);
    }
}
