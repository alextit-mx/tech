<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OfflinePointOfSaleTest extends TestCase
{
    use RefreshDatabase;

    private function draft(?Product $product = null): array
    {
        $user = User::factory()->create(['role' => 'seller']);
        $session = app(CashService::class)->open($user, ['opening_amount' => 500]);
        $this->actingAs($user);

        return [
            'client_uuid' => (string) Str::uuid(), 'public_token' => Str::random(40),
            'offline_ref' => 'SC-'.now()->format('ymd').'-AB2345', 'offline_at' => now()->subHours(2)->toIso8601String(),
            'user_id' => $user->id, 'cash_session_id' => $session->id, 'notes' => 'Nombre y teléfono en nota',
            'items' => [['product_id' => $product?->id, 'sku' => 'SKU-COPIADO', 'brand' => 'Marca', 'model' => 'Modelo',
                'description' => 'Equipo vendido', 'quantity' => 3, 'list_price' => 150, 'unit_price' => 116, 'warranty' => '2 AÑOS', 'serials' => ['A', 'B', 'C']]],
            'payments' => [['method' => 'cash', 'amount' => 248, 'received' => 300], ['method' => 'credit', 'amount' => 100, 'reference' => 'TERM-123']],
        ];
    }

    public function test_sync_is_idempotent_and_keeps_date_stock_payments_and_warranty(): void
    {
        $product = Product::factory()->create(['stock' => 1, 'stock_24h' => 1]);
        $data = $this->draft($product);
        $url = route('admin.sales.sync');
        $first = $this->postJson($url, ['sales' => [$data]])->assertOk()->assertJsonMissingPath('results.0.error');
        $sale = Sale::firstOrFail();
        $this->postJson($url, ['sales' => [$data]])->assertOk()->assertJsonPath('results.0.folio', $sale->folio);
        $first->assertJsonPath('results.0.id', $sale->id);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_items', 1);
        $this->assertDatabaseCount('warranties', 1);
        $this->assertSame($data['public_token'], $sale->public_token);
        $this->assertSame($data['offline_ref'], $sale->offline_ref);
        $this->assertTrue($sale->created_at->equalTo($data['offline_at']));
        $this->assertTrue($sale->warranty->starts_at->isSameDay($sale->created_at));
        $this->assertSame(24, $sale->warranty->items[0]->months);
        $this->assertSame(['A', 'B', 'C'], $sale->warranty->items->pluck('serial')->all());
        $this->assertSame('Público en general', $sale->customer->name);
        $this->assertSame('300.00', $sale->subtotal);
        $this->assertSame('48.00', $sale->tax);
        $this->assertSame('52.00', $sale->payments[0]->change);
        $this->assertSame(0, $product->fresh()->stock);
        $this->assertSame(0, $product->fresh()->stock_24h);
        $this->assertSame(1, $sale->items[0]->stock_taken);
        $this->assertSame(1, $sale->items[0]->stock_24h_taken);
    }

    public function test_sync_rejects_provisional_references_without_six_characters(): void
    {
        $data = $this->draft();
        foreach (['AB23', 'AB234', 'AB23456'] as $suffix) {
            $invalid = [...$data, 'offline_ref' => 'SC-'.now()->format('ymd').'-'.$suffix];
            $this->postJson(route('admin.sales.sync'), ['sales' => [$invalid]])->assertOk()->assertJsonStructure(['results' => [['client_uuid', 'error']]]);
        }
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_online_retry_does_not_duplicate_even_after_product_removed_and_cash_closed(): void
    {
        $product = Product::factory()->create(['stock' => 5]);
        $data = $this->draft($product);
        $this->post(route('admin.sales.store'), $data)->assertSessionHasNoErrors();
        $sale = Sale::firstOrFail();
        $product->delete();
        app(CashService::class)->close(User::findOrFail($data['user_id']), ['counted_amount' => 748]);
        $this->post(route('admin.sales.store'), $data)->assertRedirect(route('admin.sales.show', $sale))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('warranties', 1);
    }

    public function test_lost_online_response_sync_keeps_both_public_qrs_and_original_customer(): void
    {
        $data = $this->draft();
        $customer = Customer::create(['name' => 'Cliente original']);
        $this->post(route('admin.sales.store'), [...$data, 'customer_id' => $customer->id])->assertSessionHasNoErrors();
        $sale = Sale::firstOrFail();
        $original = $sale->public_token;
        $this->postJson(route('admin.sales.sync'), ['sales' => [$data]])->assertOk()->assertJsonPath('results.0.folio', $sale->folio);
        $this->assertDatabaseCount('sales', 1);
        $this->assertSame($customer->id, $sale->fresh()->customer_id);
        $this->get('/venta/'.$original)->assertOk()->assertSee($sale->folio);
        $this->get('/venta/'.$data['public_token'])->assertOk()->assertSee($sale->folio);
        $this->get(route('admin.sales', ['search' => $data['offline_ref']]))->assertInertia(fn (Assert $page) => $page->where('sales.total', 1)->where('sales.data.0.offline_ref', $data['offline_ref']));
        $this->get(route('admin.sales.show', $sale))->assertInertia(fn (Assert $page) => $page->where('sale.offline_ref', $data['offline_ref']));
    }

    public function test_deleted_products_become_free_items_with_copied_details(): void
    {
        $product = Product::factory()->create();
        $data = $this->draft($product);
        $product->forceDelete();
        $this->postJson(route('admin.sales.sync'), ['sales' => [$data]])->assertOk()->assertJsonMissingPath('results.0.error');
        $item = Sale::firstOrFail()->items[0];
        $this->assertNull($item->product_id);
        $this->assertSame('SKU-COPIADO', $item->sku);
        $this->assertSame('Marca', $item->brand);
        $this->assertSame('Modelo', $item->model);
        $this->assertSame('Equipo vendido', $item->description);
        $this->assertSame('2 AÑOS', $item->warranty);
        $this->assertSame('150.00', $item->list_price);
    }

    public function test_closed_cash_reassigns_to_current_or_keeps_closed_with_note(): void
    {
        $data = $this->draft();
        $user = User::findOrFail($data['user_id']);
        app(CashService::class)->close($user, ['counted_amount' => 500]);
        $this->postJson(route('admin.sales.sync'), ['sales' => [$data]])->assertOk()->assertJsonPath('results.0.cash_session_id', $data['cash_session_id'])->assertJsonPath('results.0.notice', 'Asignada a la caja cerrada; revisa el corte con el dueño.');
        $this->assertStringContainsString('caja cerrada', Sale::firstOrFail()->notes);
        $open = app(CashService::class)->open($user, ['opening_amount' => 500]);
        $data['client_uuid'] = (string) Str::uuid();
        $data['offline_ref'] = str_replace('AB2345', 'CD4567', $data['offline_ref']);
        $data['public_token'] = Str::random(40);
        $this->postJson(route('admin.sales.sync'), ['sales' => [$data]])->assertOk()->assertJsonPath('results.0.cash_session_id', $open->id)->assertJsonPath('results.0.notice', 'Asignada a la caja abierta del vendedor.');
    }

    public function test_other_seller_cannot_upload_or_impersonate_but_owner_can(): void
    {
        $data = $this->draft();
        $other = User::factory()->create(['role' => 'seller']);
        $this->actingAs($other)->postJson(route('admin.sales.sync'), ['sales' => [$data]])->assertForbidden();
        $forged = [...$data, 'user_id' => $other->id];
        $this->postJson(route('admin.sales.sync'), ['sales' => [$forged]])->assertForbidden();
        $this->assertDatabaseCount('sales', 0);
        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner)->postJson(route('admin.sales.sync'), ['sales' => [$data]])->assertOk()->assertJsonMissingPath('results.0.error');
        $this->assertSame($data['user_id'], Sale::firstOrFail()->user_id);
        $this->actingAs($other)->postJson(route('admin.sales.sync'), ['sales' => [$forged]])->assertForbidden();
    }

    public function test_invalid_future_and_old_dates_are_per_sale_errors_and_do_not_write(): void
    {
        $data = $this->draft();
        foreach (['fecha inválida', now()->addMinutes(6)->toIso8601String(), now()->subDays(8)->toIso8601String()] as $date) {
            $this->postJson(route('admin.sales.sync'), ['sales' => [[...$data, 'offline_at' => $date]]])->assertOk()->assertJsonStructure(['results' => [['client_uuid', 'error']]]);
        }
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('warranties', 0);
    }

    public function test_bad_payment_rolls_back_and_batch_keeps_valid_sale(): void
    {
        $data = $this->draft();
        $bad = [...$data, 'client_uuid' => (string) Str::uuid(), 'offline_ref' => str_replace('AB2345', 'CD4567', $data['offline_ref']), 'payments' => [['method' => 'cash', 'amount' => 348, 'received' => 1]]];
        $this->postJson(route('admin.sales.sync'), ['sales' => [$bad, $data]])->assertOk()->assertJsonStructure(['results' => [['error'], ['folio']]]);
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('warranties', 1);
    }

    public function test_browser_utc_date_is_saved_in_mexico_timezone_and_warranty_day(): void
    {
        $data = $this->draft();
        $date = now()->startOfDay()->addMinutes(30);
        $data['offline_at'] = $date->setTimezone('UTC')->toIso8601String();
        $this->postJson(route('admin.sales.sync'), ['sales' => [$data]])->assertOk()->assertJsonMissingPath('results.0.error');
        $sale = Sale::firstOrFail();
        $this->assertTrue($sale->created_at->equalTo($date));
        $this->assertTrue($sale->warranty->starts_at->isSameDay($date));
    }

    public function test_catalog_shape_and_permissions_never_expose_costs(): void
    {
        $product = Product::factory()->create(['specs' => ['gtin' => '7501234567890']]);
        $user = User::factory()->create(['role' => 'seller']);
        $url = route('admin.sales.catalog');
        $this->getJson($url)->assertUnauthorized();
        $response = $this->actingAs($user)->getJson($url)->assertOk()->assertJsonPath('products.0.product_id', $product->id)
            ->assertJsonPath('products.0.gtin', '7501234567890')->assertJsonMissingPath('products.0.unit_cost')->assertJsonMissingPath('products.0.margin')
            ->assertJsonPath('customer.name', 'Público en general')->assertJsonStructure(['generated_at', 'ticket' => ['business_name', 'footer', 'codepage', 'logos' => ['384', '576']]]);
        foreach (['384' => 48, '576' => 72] as $dots => $bytes) {
            $raster = base64_decode($response->json('ticket.logos.'.$dots));
            $this->assertSame("\x1dv0\x00".chr($bytes)."\x00", substr($raster, 0, 6));
            $height = unpack('v', substr($raster, 6, 2))[1];
            $this->assertSame(8 + $bytes * $height + 1, strlen($raster));
        }
        $user->update(['is_active' => false]);
        $this->getJson($url)->assertRedirect(route('login'));
    }

    public function test_reference_or_token_collision_is_an_error_without_losing_existing_sale(): void
    {
        $data = $this->draft();
        $this->postJson(route('admin.sales.sync'), ['sales' => [$data]])->assertOk();
        $duplicate = [...$data, 'client_uuid' => (string) Str::uuid()];
        $this->postJson(route('admin.sales.sync'), ['sales' => [$duplicate]])->assertOk()->assertJsonStructure(['results' => [['error']]]);
        $this->assertDatabaseCount('sales', 1);
    }
}
