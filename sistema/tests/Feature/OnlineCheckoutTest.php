<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Quote;
use App\Services\QuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OnlineCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Quote $quote;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.mercadopago.access_token' => 'TEST-token', 'services.mercadopago.webhook_secret' => null,
            'services.envia.token' => 'envia-token', 'services.envia.sandbox' => true, 'services.envia.carriers' => ['estafeta', 'dhl'],
            'services.envia.handling_fee' => 10, 'services.envia.free_from' => null,
            'services.envia.origin' => ['name' => 'Tech Computer', 'postal_code' => '06000', 'state' => 'CX', 'city' => 'Ciudad de México'],
        ]);
        $product = Product::factory()->create(['name' => 'Monitor 24"', 'price' => 2320, 'price_mode' => 'show', 'is_published' => true, 'weight_kg' => 4]);
        $this->quote = app(QuoteService::class)->createFromCart(['name' => 'Ana López', 'phone' => '5512345678', 'email' => 'ana@example.com'],
            [['product_id' => $product->id, 'quantity' => 2]], 'web');
    }

    private function fakeShipping(): void
    {
        Http::fake([
            'geocodes.envia.com/zipcode/MX/64000' => Http::response([['state' => ['name' => 'Nuevo León', 'code' => ['2digit' => 'NL']],
                'locality' => 'Monterrey', 'suburbs' => ['Centro', 'Obispado']]]),
            'api-test.envia.com/ship/rate/' => function ($request) {
                return $request['shipment']['carrier'] === 'estafeta'
                    ? Http::response(['meta' => 'rate', 'data' => [
                        ['carrier' => 'estafeta', 'carrierDescription' => 'Estafeta', 'service' => 'ground', 'serviceDescription' => 'Terrestre', 'deliveryEstimate' => '3-5 días', 'totalPrice' => '189.50', 'currency' => 'MXN'],
                        ['carrier' => 'estafeta', 'carrierDescription' => 'Estafeta', 'service' => 'express', 'serviceDescription' => 'Día siguiente', 'deliveryEstimate' => '1 día', 'totalPrice' => '320.00', 'currency' => 'MXN'],
                    ]])
                    : Http::response(['meta' => 'error', 'error' => ['code' => 1101]]);
            },
        ]);
    }

    private function address(): array
    {
        return ['name' => 'Ana López', 'phone' => '5512345678', 'postal_code' => '64000', 'district' => 'Centro', 'street' => 'Zaragoza', 'number' => '100'];
    }

    public function test_customer_quotes_shipping_and_it_is_added_to_the_total(): void
    {
        $this->fakeShipping();
        $token = $this->quote->public_token;

        $this->getJson("/cotizacion/$token/cp/64000")->assertOk()->assertJson(['state' => 'NL', 'city' => 'Monterrey', 'suburbs' => ['Centro', 'Obispado']]);

        $options = $this->postJson("/cotizacion/$token/envio/opciones", $this->address())->assertOk()->json('options');
        $this->assertSame(['Terrestre', 'Día siguiente'], array_column($options, 'description'));
        $this->assertEquals(199.5, $options[0]['price']); // 189.50 + 10 de empaque
        Http::assertSent(fn ($request) => str_contains($request->url(), '/ship/rate/') && $request['destination']['state'] === 'NL'
            && $request['packages'][0]['weight'] == 8 && $request->hasHeader('Authorization', 'Bearer envia-token'));

        $this->post("/cotizacion/$token/envio", ['mode' => 'ship', 'option' => $options[0]['id']])->assertRedirect();
        $quote = $this->quote->fresh('items');
        $this->assertEquals(4640 + 199.5, $quote->total);
        $this->assertSame('ship', $quote->shipping['mode']);
        $this->assertSame('Centro', $quote->shipping['address']['district']);
        $this->assertSame(1, $quote->items->where('sku', Quote::SHIPPING_SKU)->count());

        // Cambiar a recoger en tienda quita el envío.
        $this->post("/cotizacion/$token/envio", ['mode' => 'pickup'])->assertRedirect();
        $this->assertEquals(4640, $this->quote->fresh()->total);
        $this->assertSame(0, $this->quote->fresh()->items()->where('sku', Quote::SHIPPING_SKU)->count());

        // Una opción inventada (precio del navegador) no se acepta.
        $this->post("/cotizacion/$token/envio", ['mode' => 'ship', 'option' => 'inventada'])->assertSessionHasErrors('option');
    }

    public function test_payment_goes_to_mercado_pago_and_webhook_marks_the_quote_paid(): void
    {
        $token = $this->quote->public_token;
        $this->post("/cotizacion/$token/pagar")->assertSessionHasErrors(['pay' => 'Elige si recoges en tienda o te lo enviamos.']);
        $this->post("/cotizacion/$token/envio", ['mode' => 'pickup']);

        Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response(['id' => 'pref-1', 'init_point' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?pref_id=pref-1'])]);
        $this->post("/cotizacion/$token/pagar")->assertRedirect('https://www.mercadopago.com.mx/checkout/v1/redirect?pref_id=pref-1');
        $payment = $this->quote->payments()->sole();
        Http::assertSent(fn ($request) => str_contains($request->url(), '/checkout/preferences')
            && $request['external_reference'] === $payment->reference && $request['items'][0]['unit_price'] == 4640
            && str_ends_with($request['notification_url'], '/api/webhooks/mercadopago'));

        Http::fake(['api.mercadopago.com/v1/payments/123' => Http::response(['id' => 123, 'status' => 'approved', 'status_detail' => 'accredited',
            'transaction_amount' => 4640, 'currency_id' => 'MXN', 'external_reference' => $payment->reference])]);
        $this->postJson('/api/webhooks/mercadopago?data.id=123&type=payment', ['type' => 'payment', 'data' => ['id' => '123']])->assertOk();

        $quote = $this->quote->fresh();
        $this->assertSame('paid', $quote->payment_status);
        $this->assertSame('accepted', $quote->status);
        $this->assertNotNull($quote->paid_at);
        $this->assertSame(['approved', '123'], [$payment->fresh()->status, $payment->fresh()->payment_id]);
        $this->get("/cotizacion/$token")->assertSee('¡Pago recibido!');
        $this->post("/cotizacion/$token/pagar")->assertSessionHasErrors(['pay' => 'Esta cotización ya está pagada.']);
    }

    public function test_a_different_amount_is_not_marked_paid_and_bad_signatures_are_rejected(): void
    {
        $token = $this->quote->public_token;
        $this->post("/cotizacion/$token/envio", ['mode' => 'pickup']);
        Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response(['id' => 'pref-2', 'init_point' => 'https://mp.test/pay'])]);
        $this->post("/cotizacion/$token/pagar");
        $reference = $this->quote->payments()->sole()->reference;

        // Volver de Mercado Pago con un pago por otro monto: queda «por revisar».
        Http::fake(['api.mercadopago.com/v1/payments/555' => Http::response(['id' => 555, 'status' => 'approved',
            'transaction_amount' => 10, 'currency_id' => 'MXN', 'external_reference' => $reference])]);
        $this->get("/cotizacion/$token?pago=listo&payment_id=555")->assertOk();
        $this->assertSame('review', $this->quote->fresh()->payment_status);

        config(['services.mercadopago.webhook_secret' => 'secreto']);
        $this->postJson('/api/webhooks/mercadopago?data.id=555&type=payment', ['type' => 'payment'], ['x-signature' => 'ts=1,v1='.str_repeat('a', 64)])
            ->assertUnauthorized();
    }

    public function test_without_mercado_pago_the_page_only_offers_whatsapp(): void
    {
        config(['services.mercadopago.access_token' => null]);
        $this->get('/cotizacion/'.$this->quote->public_token)->assertOk()
            ->assertDontSee('Compra en línea')->assertSee('sujetos a cambio sin previo aviso');
    }
}
