<?php

namespace Tests\Feature;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashService;
use App\Services\QuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PointOfSaleTest extends TestCase
{
    use RefreshDatabase;

    private function seller(string $role = 'seller'): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function open(User $user, int $amount = 500): CashSession
    {
        return app(CashService::class)->open($user, ['opening_amount' => $amount]);
    }

    private function payload(?Product $product = null, int $quantity = 1, int|float $price = 116): array
    {
        return [
            'items' => [[
                'product_id' => $product?->id, 'description' => $product?->name ?? 'Servicio de instalación',
                'quantity' => $quantity, 'unit_price' => $price, 'warranty' => '12 MESES', 'serials' => [],
            ]],
            'payments' => [['method' => 'cash', 'amount' => $quantity * $price, 'received' => $quantity * $price]],
        ];
    }

    private function sell(User $user, array $data): Sale
    {
        $response = $this->actingAs($user)->post(route('admin.sales.store'), $data);
        $response->assertSessionHasNoErrors();
        $sale = Sale::latest('id')->firstOrFail();
        $response->assertRedirect(route('admin.sales.show', $sale));

        return $sale;
    }

    public function test_single_cash_payment_saves_the_owners_reported_change(): void
    {
        $user = $this->seller();
        $this->open($user);
        $data = $this->payload(null, 1, 17270.17);
        $data['payments'] = [['method' => 'cash', 'amount' => 17270.17, 'received' => 20000]];
        $sale = $this->sell($user, $data)->load('payments');
        $this->assertSame('17270.17', $sale->total);
        $this->assertSame('17270.17', $sale->payments[0]->amount);
        $this->assertSame('20000.00', $sale->payments[0]->received);
        $this->assertSame('2729.83', $sale->payments[0]->change);
        $this->assertEquals(17770.17, app(CashService::class)->summary($sale->cashSession)['expected']);
    }

    public function test_mixed_payments_change_snapshots_and_general_public_default(): void
    {
        $user = $this->seller();
        $this->open($user);
        $product = Product::factory()->create(['price' => 150, 'stock' => 3]);
        $data = $this->payload($product, 1, 116);
        $data['payments'] = [
            ['method' => 'cash', 'amount' => 66, 'received' => 100],
            ['method' => 'debit', 'amount' => 50, 'received' => 999, 'reference' => 'AP-789'],
        ];
        $sale = $this->sell($user, $data)->load('items', 'payments', 'customer');
        $this->assertSame('116.00', $sale->total);
        $this->assertSame('100.00', $sale->subtotal);
        $this->assertSame('16.00', $sale->tax);
        $this->assertSame('150.00', $sale->items[0]->list_price);
        $this->assertSame('34.00', $sale->payments[0]->change);
        $this->assertNull($sale->payments[1]->received);
        $this->assertNull($sale->payments[1]->change);
        $this->assertSame('Público en general', $sale->customer->name);
        $this->assertSame('XAXX010101000', $sale->customer->rfc);
        $this->assertSame('616', $sale->customer->tax_regime);
        $this->assertSame('S01', $sale->customer->cfdi_use);
        $this->assertMatchesRegularExpression('/^VTA-\d{4}-\d{4}$/', $sale->folio);
        $this->assertSame(40, strlen($sale->public_token));
        $this->assertSame('none', $sale->invoice_status);
        $this->assertNull($sale->items[0]->sat_product_key);
        $this->assertNull($sale->items[0]->sat_unit_key);
        $this->assertEquals(566, app(CashService::class)->summary($sale->cashSession)['expected']);
    }

    public function test_stock_is_taken_locally_then_next_day_and_can_be_oversold(): void
    {
        $user = $this->seller();
        $this->open($user);
        $product = Product::factory()->create(['stock' => 2, 'stock_24h' => 3]);
        $sale = $this->sell($user, $this->payload($product, 7));
        $this->assertSame(0, $product->fresh()->stock);
        $this->assertSame(0, $product->fresh()->stock_24h);
        $this->assertSame(2, $sale->items[0]->stock_taken);
        $this->assertSame(3, $sale->items[0]->stock_24h_taken);
    }

    public function test_cancellation_restores_exact_stock_voids_warranty_and_refunds_the_cancelling_owners_till(): void
    {
        $seller = $this->seller();
        $owner = $this->seller('owner');
        $original = $this->open($seller);
        $ownersTill = $this->open($owner, 1000);
        $product = Product::factory()->create(['stock' => 1, 'stock_24h' => 2]);
        $data = $this->payload($product, 5);
        $data['payments'] = [['method' => 'cash', 'amount' => 200, 'received' => 250], ['method' => 'credit', 'amount' => 380]];
        $sale = $this->sell($seller, $data);
        app(CashService::class)->close($seller, ['counted_amount' => 700]);
        $product->fresh()->update(['stock' => 4, 'stock_24h' => 6]);
        $this->actingAs($owner)->post(route('admin.sales.cancel', $sale), ['cancel_reason' => 'Cliente devolvió el equipo'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertSame(8, $product->fresh()->stock_24h);
        $this->assertNotNull($sale->warranty->voided_at);
        $this->assertDatabaseHas('cash_movements', ['cash_session_id' => $ownersTill->id, 'sale_id' => $sale->id, 'type' => 'refund', 'amount' => 200]);
        $this->assertEquals(800, app(CashService::class)->summary($ownersTill)['expected']);
        $this->assertSame('700.00', $original->fresh()->expected_amount);
        $this->actingAs($owner)->post(route('admin.sales.cancel', $sale), ['cancel_reason' => 'Otra vez'])->assertSessionHasErrors('cancel_reason');
        $this->assertDatabaseCount('cash_movements', 1);
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_sellers_cannot_cancel_and_owner_needs_open_till_for_cash_refund(): void
    {
        $seller = $this->seller();
        $this->open($seller);
        $product = Product::factory()->create(['stock' => 2]);
        $sale = $this->sell($seller, $this->payload($product));
        $this->post(route('admin.sales.cancel', $sale), ['cancel_reason' => 'No permitido'])->assertForbidden();
        $owner = $this->seller('owner');
        $this->actingAs($owner)->post(route('admin.sales.cancel', $sale), ['cancel_reason' => 'Devolución'])->assertSessionHasErrors('cash_session');
        $this->assertSame('completed', $sale->fresh()->status);
        $this->assertNull($sale->warranty->voided_at);
        $this->assertSame(1, $product->fresh()->stock);
    }

    public function test_no_sale_without_open_cash_session_and_no_duplicate_opening(): void
    {
        $seller = $this->seller();
        $this->actingAs($seller)->post(route('admin.sales.store'), $this->payload())->assertSessionHasErrors('cash_session');
        $this->assertDatabaseCount('sales', 0);
        $this->post(route('admin.cash.open'), ['opening_amount' => 0])->assertSessionHasNoErrors();
        $this->post(route('admin.cash.open'), ['opening_amount' => 100])->assertSessionHasErrors('opening_amount');
        $this->assertDatabaseCount('cash_sessions', 1);
    }

    public function test_cut_calculates_expected_difference_and_freezes_closed_till(): void
    {
        $seller = $this->seller('owner');
        $session = $this->open($seller, 500);
        $sale = $this->sell($seller, $this->payload());
        $this->post(route('admin.cash.move'), ['type' => 'in', 'amount' => 50, 'reason' => 'Cambio adicional'])->assertSessionHasNoErrors();
        $this->post(route('admin.cash.move'), ['type' => 'out', 'amount' => 20, 'reason' => 'Mensajería'])->assertSessionHasNoErrors();
        $this->post(route('admin.sales.cancel', $sale), ['cancel_reason' => 'Devolución'])->assertSessionHasNoErrors();
        $this->get(route('admin.cash'))->assertInertia(fn (Assert $page) => $page->where('summary.expected', 530)->where('summary.payments.cash', 116));
        $this->post(route('admin.cash.close'), ['counted_amount' => 525, 'notes' => 'Faltan cinco pesos'])->assertSessionHasNoErrors();
        $this->assertSame('530.00', $session->fresh()->expected_amount);
        $this->assertSame('-5.00', $session->fresh()->difference);
        $this->post(route('admin.cash.move'), ['type' => 'in', 'amount' => 10, 'reason' => 'Cerrada'])->assertSessionHasErrors('cash_session');
        $this->post(route('admin.cash.close'), ['counted_amount' => 0])->assertSessionHasErrors('cash_session');
        $this->post(route('admin.sales.store'), $this->payload())->assertSessionHasErrors('cash_session');
        $this->open($seller);
        $this->assertSame('530.00', $session->fresh()->expected_amount);
    }

    public function test_quote_conversion_keeps_prices_and_warns_about_expiry_and_previous_sale(): void
    {
        $seller = $this->seller();
        $this->open($seller);
        $product = Product::factory()->create(['price' => 116, 'stock' => 10]);
        $customer = Customer::create(['name' => 'María Pérez']);
        $quote = app(QuoteService::class)->saveFromAdmin(null, [
            'customer_id' => $customer->id, 'status' => 'sent', 'valid_until' => today()->subDays(2)->toDateString(),
            'discount' => 6, 'items' => $this->payload($product)['items'],
        ], $seller);
        $product->update(['price' => 150]);
        $this->actingAs($seller)->get(route('admin.pos', ['quote' => $quote->id]))->assertInertia(fn (Assert $page) => $page
            ->where('quote.expired', true)->where('quote.sales', [])->where('customer.id', $customer->id)
            ->where('items.0.unit_price', '116.00')->where('items.0.current_price', 150)->where('quote.discount', '6.00'));
        $data = $this->payload($product);
        $data['quote_id'] = $quote->id;
        $data['customer_id'] = $customer->id;
        $data['discount'] = 6;
        $data['payments'][0] = ['method' => 'cash', 'amount' => 110, 'received' => 120];
        $sale = $this->sell($seller, $data);
        $this->assertSame($quote->id, $sale->quote_id);
        $this->assertSame('110.00', $sale->total);
        $this->assertSame('accepted', $quote->fresh()->status);
        $this->get(route('admin.pos', ['quote' => $quote->id]))->assertInertia(fn (Assert $page) => $page->where('quote.sales.0.folio', $sale->folio));
        $this->getJson(route('admin.quotes.edit', $quote))->assertOk()->assertJsonPath('quote.sales.0.folio', $sale->folio);
        $this->get(route('admin.quotes'))->assertInertia(fn (Assert $page) => $page->where('quotes.data.0.sales.0.folio', $sale->folio));
        $this->post(route('admin.sales.store'), $data)->assertSessionHasErrors('quote_id');
        $this->assertDatabaseCount('sales', 1);
        $data['confirm_resale'] = true;
        $this->sell($seller, $data);
        $this->assertDatabaseCount('sales', 2);
    }

    public function test_barcode_search_uses_exact_sku_or_gtin_and_hides_cost_and_margins(): void
    {
        $seller = $this->seller();
        $product = Product::factory()->create(['sku' => 'RAM-16', 'specs' => ['gtin' => '7501234567890']]);
        Product::factory()->create(['sku' => 'RAM-160']);
        $this->actingAs($seller)->getJson(route('admin.sales.products', ['q' => 'RAM-16', 'exact' => 1]))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.product_id', $product->id)->assertJsonMissingPath('0.unit_cost')->assertJsonMissingPath('0.margin');
        $this->getJson(route('admin.sales.products', ['q' => '7501234567890', 'exact' => 1]))->assertJsonPath('0.product_id', $product->id);
        $this->getJson(route('admin.sales.products', ['q' => 'RAM-1', 'exact' => 1]))->assertJsonCount(0);
        $this->getJson(route('admin.sales.products', ['q' => 'RAM-1']))->assertJsonCount(2);
    }

    public function test_sale_creates_warranty_per_piece_with_serials_and_preserves_snapshots(): void
    {
        $seller = $this->seller();
        $this->open($seller);
        $product = Product::factory()->create(['warranty_months' => 24, 'stock' => 5]);
        $data = $this->payload($product, 2);
        $data['items'][0]['warranty'] = '2 AÑOS';
        $data['items'][0]['serials'] = ['SN-001', 'SN-002'];
        $sale = $this->sell($seller, $data);
        $warranty = $sale->warranty->load('items');
        $this->assertCount(2, $warranty->items);
        $this->assertSame(['SN-001', 'SN-002'], $warranty->items->pluck('serial')->all());
        $this->assertSame(24, $warranty->items[0]->months);
        $this->assertTrue($warranty->items[0]->active);
        $this->assertSame($sale->customer_id, $warranty->customer_id);
        $product->update(['name' => 'Nombre nuevo', 'price' => 999]);
        $this->assertSame($data['items'][0]['description'], $sale->items[0]->description);
        $this->assertSame('116.00', $sale->items[0]->unit_price);
    }

    public function test_payments_validation_rolls_back_stock_folios_and_warranty(): void
    {
        $seller = $this->seller();
        $this->open($seller);
        $product = Product::factory()->create(['stock' => 2]);
        $data = $this->payload($product);
        $data['payments'][0]['received'] = 1;
        $this->actingAs($seller)->post(route('admin.sales.store'), $data)->assertSessionHasErrors('payments.0.received');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('warranties', 0);
        $this->assertSame(2, $product->fresh()->stock);
        $this->assertDatabaseMissing('sequences', ['key' => 'VTA-'.now()->year]);
        $data['payments'][0] = ['method' => 'cash', 'amount' => 115, 'received' => 120];
        $this->post(route('admin.sales.store'), $data)->assertSessionHasErrors('payments');
        $data['payments'][0]['amount'] = 117;
        $this->post(route('admin.sales.store'), $data)->assertSessionHasErrors('payments');
        $data['payments'][0]['amount'] = 116;
        $data['items'][0]['serials'] = ['ONE', 'TWO'];
        $this->post(route('admin.sales.store'), $data)->assertSessionHasErrors('items.0.serials');
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_line_rounding_and_global_discount_sum_to_sale_totals(): void
    {
        $seller = $this->seller();
        $this->open($seller);
        $data = $this->payload(null, 1, 0.05);
        $data['items'] = array_fill(0, 3, $data['items'][0]);
        $data['discount'] = 0.02;
        $data['payments'] = [['method' => 'cash', 'amount' => 0.13, 'received' => 1]];
        $sale = $this->sell($seller, $data);
        $this->assertSame('0.13', $sale->total);
        $this->assertSame('0.10', $sale->subtotal);
        $this->assertSame('0.03', $sale->tax);
        $this->assertEquals(0.13, $sale->items->sum('total'));
        $this->assertEquals(0.10, $sale->items->sum('base'));
    }

    public function test_owner_sees_everyones_tills_seller_only_their_own_and_cannot_forge_refunds(): void
    {
        $seller = $this->seller();
        $other = $this->seller();
        $owner = $this->seller('owner');
        $this->open($seller);
        $otherTill = $this->open($other);
        $this->actingAs($seller)->get(route('admin.cash'))->assertInertia(fn (Assert $page) => $page->has('history.data', 1)->where('allCash', false));
        $this->actingAs($owner)->get(route('admin.cash'))->assertInertia(fn (Assert $page) => $page->has('history.data', 2)->where('allCash', true));
        $this->actingAs($seller)->get(route('admin.cash', ['session' => $otherTill->id]))->assertForbidden();
        $this->actingAs($owner)->get(route('admin.cash', ['session' => $otherTill->id]))
            ->assertInertia(fn (Assert $page) => $page->where('inspected.session.id', $otherTill->id)->where('inspected.summary.expected', 500));
        $this->actingAs($seller)->post(route('admin.cash.move'), ['type' => 'refund', 'amount' => 100, 'reason' => 'Falso'])->assertSessionHasErrors('type');
        $this->post(route('admin.cash.move'), ['type' => 'out', 'amount' => -10, 'reason' => 'Negativo'])->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_invoiced_sale_is_not_cancellable_and_noncash_cancellation_needs_no_till(): void
    {
        $seller = $this->seller();
        $owner = $this->seller('owner');
        $this->open($seller);
        $data = $this->payload();
        $data['payments'] = [['method' => 'transfer', 'amount' => 116]];
        $sale = $this->sell($seller, $data);
        $sale->update(['invoice_status' => 'invoiced']);
        $this->actingAs($owner)->post(route('admin.sales.cancel', $sale), ['cancel_reason' => 'Devolución'])->assertSessionHasErrors('cancel_reason');
        $sale->update(['invoice_status' => 'none']);
        $this->post(route('admin.sales.cancel', $sale), ['cancel_reason' => 'Devolución'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_filters_totals_and_dashboard_use_completed_sales(): void
    {
        $owner = $this->seller('owner');
        $this->open($owner);
        $data = $this->payload();
        $data['items'][0]['serials'] = ['SERIE-FILTRO'];
        $sale = $this->sell($owner, $data);
        $this->get(route('admin.sales', ['search' => 'SERIE-FILTRO', 'method' => 'cash', 'seller' => $owner->id, 'from' => today()->toDateString(), 'to' => today()->toDateString()]))
            ->assertInertia(fn (Assert $page) => $page->where('sales.total', 1)->where('totals.cash', 116));
        $this->get(route('admin.sales', ['method' => 'credit']))->assertInertia(fn (Assert $page) => $page->where('sales.total', 0));
        $this->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page->where('salesToday.count', 1)->where('salesToday.total', 116));
        $this->post(route('admin.sales.cancel', $sale), ['cancel_reason' => 'Devolución']);
        $this->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page->where('salesToday.count', 0)->where('salesToday.total', 0));
        $this->get(route('admin.sales'))->assertInertia(fn (Assert $page) => $page->where('sales.total', 1)->where('totals', []));
    }

    public function test_quote_cleanup_refuses_to_remove_sales_origin(): void
    {
        $owner = $this->seller('owner');
        $this->open($owner);
        $customer = Customer::generalPublic();
        $quote = app(QuoteService::class)->saveFromAdmin(null, [
            'customer_id' => $customer->id, 'items' => $this->payload()['items'],
        ], $owner);
        $data = $this->payload();
        $data['quote_id'] = $quote->id;
        $sale = $this->sell($owner, $data);
        $this->artisan('cotizaciones:borrar-pruebas', ['--force' => true])
            ->expectsOutputToContain('referencia restrictiva en sales.quote_id')->assertFailed();
        $this->assertDatabaseHas('quotes', ['id' => $quote->id]);
        $this->assertSame($quote->id, $sale->fresh()->quote_id);
    }

    public function test_default_customer_is_reused_and_guest_or_inactive_user_cannot_sell(): void
    {
        $general = Customer::generalPublic();
        $seller = $this->seller();
        $this->open($seller);
        $sale = $this->sell($seller, $this->payload());
        $this->assertSame($general->id, $sale->customer_id);
        $this->actingAs($seller)->get(route('admin.pos'))->assertInertia(fn (Assert $page) => $page->where('customer.id', $general->id));
        $this->assertDatabaseCount('customers', 1);
        $seller->update(['is_active' => false]);
        $this->post(route('admin.sales.store'), $this->payload())->assertRedirect(route('login'));
        $this->assertDatabaseCount('sales', 1);
    }
}
