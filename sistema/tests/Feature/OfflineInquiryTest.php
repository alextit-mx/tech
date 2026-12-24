<?php

namespace Tests\Feature;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OfflineInquiryTest extends TestCase
{
    use RefreshDatabase;

    private function records(User $seller, string $date): array
    {
        $customer = Customer::firstOrCreate(['name' => 'José Consulta', 'phone' => '5555555555', 'email' => 'cliente@example.test', 'rfc' => 'XAXX010101000']);
        $quote = Quote::create(['folio' => 'COT-'.Str::random(8), 'customer_id' => $customer->id, 'user_id' => $seller->id, 'source' => 'admin', 'status' => 'sent', 'valid_until' => today()->addDays(3), 'total' => 232, 'public_token' => Str::random(40), 'internal_notes' => 'Secreto']);
        $quote->forceFill(['created_at' => $date])->save();
        $quote->items()->create(['description' => 'Memoria', 'quantity' => 2, 'unit_price' => 116, 'unit_cost' => 40, 'line_total' => 232, 'sort' => 0]);
        $session = CashSession::firstOrCreate(['user_id' => $seller->id], ['opened_at' => now(), 'opening_amount' => 0]);
        $sale = Sale::create(['cash_session_id' => $session->id, 'folio' => 'VTA-'.Str::random(8), 'customer_id' => $customer->id, 'user_id' => $seller->id, 'status' => 'completed', 'subtotal' => 200, 'tax' => 32, 'total' => 232, 'public_token' => Str::random(40), 'created_at' => $date, 'offline_ref' => 'SC-'.Str::random(12)]);
        $sale->items()->create(['description' => 'Memoria', 'quantity' => 2, 'unit_price' => 116, 'total' => 232, 'base' => 200, 'tax' => 32]);
        $sale->payments()->create(['method' => 'cash', 'amount' => 232, 'received' => 250, 'change' => 18]);

        return [$quote, $sale];
    }

    public function test_guests_and_inactive_users_cannot_download_or_open_the_page(): void
    {
        $this->getJson(route('admin.inquiry.data'))->assertUnauthorized();
        $this->get(route('admin.inquiry'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['is_active' => false]))->getJson(route('admin.inquiry.data'))->assertRedirect(route('login'));
    }

    public function test_explicit_shape_has_no_costs_suppliers_or_private_fields_for_either_role(): void
    {
        $seller = User::factory()->create(['role' => 'seller']);
        [$quote, $sale] = $this->records($seller, now()->toDateTimeString());
        $product = Product::factory()->create(['cost' => 40, 'price' => 116, 'stock' => 3, 'stock_24h' => 4, 'warranty_months' => 12, 'is_published' => false]);
        foreach (['owner', 'seller'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $response = $this->actingAs($user)->getJson(route('admin.inquiry.data'))->assertOk()
                ->assertJsonStructure(['generated_at', 'products', 'customers', 'quotes', 'sales'])
                ->assertJsonPath('products.0.id', $product->id)->assertJsonPath('products.0.price', '116.00')
                ->assertJsonPath('products.0.stock_24h', 4)->assertJsonPath('products.0.is_published', false)
                ->assertJsonPath('customers.0.name', 'José Consulta')
                ->assertJsonPath('quotes.0.folio', $quote->folio)->assertJsonPath('quotes.0.items.0.total', '232.00')
                ->assertJsonPath('sales.0.folio', $sale->folio)->assertJsonPath('sales.0.offline_ref', $sale->offline_ref)
                ->assertJsonPath('sales.0.seller', $seller->name)->assertJsonPath('sales.0.payments.0.method', 'Efectivo')
                ->assertJsonPath('sales.0.items.0.quantity', 2);
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $check = function (array $value) use (&$check): void {
                foreach ($value as $key => $item) {
                    $this->assertDoesNotMatchRegularExpression('/cost|supplier|margin|notes|token/i', (string) $key);
                    if (is_array($item)) {
                        $check($item);
                    }
                }
            };
            $check($response->json());
            // Ambos listados en línea permiten consultar registros de otros vendedores.
            $this->get(route('admin.sales'))->assertInertia(fn (Assert $page) => $page->where('sales.total', 1));
            $this->get(route('admin.quotes', ['mine' => 0]))->assertInertia(fn (Assert $page) => $page->where('quotes.total', 1));
            $this->get(route('admin.inquiry'))->assertInertia(fn (Assert $page) => $page->component('admin/OfflineInquiry')->where('auth.canSell', true)->missing('products'));
        }
    }

    public function test_includes_only_last_90_days_of_quotes_and_30_days_of_sales(): void
    {
        $this->travelTo(now()->startOfSecond());
        $seller = User::factory()->create();
        [$recentQuote, $recentSale] = $this->records($seller, now()->toDateTimeString());
        [$quoteBoundary, $oldSale] = $this->records($seller, now()->subDays(90)->toDateTimeString());
        [$oldQuote] = $this->records($seller, now()->subDays(90)->subSecond()->toDateTimeString());
        [, $saleBoundary] = $this->records($seller, now()->subDays(30)->toDateTimeString());
        [, $excludedSale] = $this->records($seller, now()->subDays(30)->subSecond()->toDateTimeString());
        $data = $this->actingAs($seller)->getJson(route('admin.inquiry.data'))->assertOk()->json();
        $this->assertContains($recentQuote->id, array_column($data['quotes'], 'id'));
        $this->assertContains($quoteBoundary->id, array_column($data['quotes'], 'id'));
        $this->assertNotContains($oldQuote->id, array_column($data['quotes'], 'id'));
        $this->assertEqualsCanonicalizing([$recentSale->id, $saleBoundary->id], array_column($data['sales'], 'id'));
        $this->assertNotContains($oldSale->id, array_column($data['sales'], 'id'));
        $this->assertNotContains($excludedSale->id, array_column($data['sales'], 'id'));
    }

    public function test_a_role_without_sell_cannot_download_sales_but_can_consult_other_data(): void
    {
        $this->records(User::factory()->create(), now()->toDateTimeString());
        $this->actingAs(User::factory()->create(['role' => 'reader']))->getJson(route('admin.inquiry.data'))->assertOk()->assertJsonCount(0, 'sales')->assertJsonCount(1, 'quotes');
        $this->get(route('admin.sales'))->assertForbidden();
        $this->get(route('admin.inquiry'))->assertInertia(fn (Assert $page) => $page->where('auth.canSell', false));
    }
}
