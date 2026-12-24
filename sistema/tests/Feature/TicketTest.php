<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use App\Services\CashService;
use App\Services\SaleService;
use App\Support\Branding;
use chillerlan\QRCode\QRCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    private function settings(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::flush();
    }

    private function sale(string $role = 'seller'): Sale
    {
        $seller = User::factory()->create(['role' => $role, 'name' => 'Vendedor de prueba']);
        app(CashService::class)->open($seller, ['opening_amount' => 500]);
        $customer = Customer::create(['name' => '  María   José Álvarez Núñez ', 'email' => 'privado@example.test', 'phone' => '5512347890']);
        $sale = app(SaleService::class)->complete([
            'customer_id' => $customer->id,
            'notes' => 'NOTA PRIVADA DE LA VENTA',
            'items' => [['description' => 'Memoria DDR5 de prueba', 'quantity' => 2, 'unit_price' => 116, 'warranty' => '24 MESES', 'serials' => ['DDR5-001', 'DDR5-002']]],
            'payments' => [['method' => 'cash', 'amount' => 132, 'received' => 200], ['method' => 'debit', 'amount' => 100, 'reference' => 'REF-PRIVADA']],
        ], $seller);
        $this->actingAs($seller);

        return $sale;
    }

    public function test_sale_ticket_has_business_sale_items_payments_change_and_decodable_qr(): void
    {
        $this->settings(['business_name' => 'Negocio de prueba', 'legal_name' => 'Empresa de prueba SA', 'rfc' => 'AAA010101AAA', 'address' => 'Domicilio de prueba 64', 'phone' => '5555550000', 'ticket_footer' => 'Gracias por elegirnos']);
        $sale = $this->sale();
        $response = $this->get(route('admin.sales.ticket', $sale))->assertOk()
            ->assertSeeInOrder(['Negocio de prueba', 'Empresa de prueba SA', 'AAA010101AAA', 'Domicilio de prueba 64', '5555550000', $sale->folio])
            ->assertSee($sale->created_at->format('d/m/Y H:i'))->assertSee('Vendedor de prueba')
            ->assertSee('María')->assertSee('Memoria DDR5 de prueba')->assertSee('24 MESES')
            ->assertSee('DDR5-001')->assertSee('DDR5-002')->assertSee('Subtotal')->assertSee('$200.00')->assertSee('$32.00')->assertSee('$232.00')
            ->assertSee('Efectivo')->assertSee('débito')->assertSee('$132.00')->assertSee('$100.00')->assertSee('Cambio')->assertSee('$68.00')
            ->assertSee('Gracias por elegirnos')->assertSee('Consulta tu compra y garantía en línea')
            ->assertSee(url('/venta/'.$sale->public_token), false)->assertSee('<svg', false);

        // Se rasterizan los módulos del SVG servido para leer el QR, no otra imagen generada.
        $svg = new \SimpleXMLElement($response->viewData('qr'));
        $size = (int) explode(' ', (string) $svg['viewBox'])[2];
        $image = imagecreatetruecolor($size * 6, $size * 6);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $black = imagecolorallocate($image, 0, 0, 0);
        foreach ($svg->path as $path) {
            if ((string) $path['fill'] !== '#000') {
                continue;
            }
            preg_match_all('/M(\d+) (\d+) h1 v1 h-1Z/', (string) $path['d'], $modules, PREG_SET_ORDER);
            foreach ($modules as $module) {
                imagefilledrectangle($image, (int) $module[1] * 6, (int) $module[2] * 6, (int) $module[1] * 6 + 5, (int) $module[2] * 6 + 5, $black);
            }
        }
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);
        $decoded = (new QRCode)->readFromBlob($png);
        $this->assertSame(url('/venta/'.$sale->public_token), $decoded->data);
        $this->assertSame('M', (string) $decoded->eccLevel);
    }

    public function test_ticket_width_defaults_to_80_and_switches_to_58(): void
    {
        $sale = $this->sale();
        $this->get(route('admin.sales.ticket', $sale))->assertSee('data-ticket-width="80"', false)->assertSee('size: 80mm', false);
        $this->settings(['ticket_width' => '58']);
        $this->get(route('admin.sales.ticket', $sale))->assertSee('data-ticket-width="58"', false)->assertSee('size: 58mm', false)->assertSee('$232.00');
    }

    public function test_only_owner_can_change_ticket_settings_and_logo(): void
    {
        $this->sale();
        $values = ['exchange_rate' => 20, 'quote_validity_days' => 7, 'business_name' => 'Tienda', 'ticket_width' => '58', 'ticket_footer' => 'Vuelve pronto', 'ticket_auto_print' => '1'];
        $this->put(route('admin.settings.update'), $values)->assertForbidden();
        $this->post('/admin/settings/logos/ticket', ['image' => UploadedFile::fake()->image('ticket.png', 400, 150)])->assertForbidden();
        $this->delete('/admin/settings/logos/ticket')->assertForbidden();
        $this->assertDatabaseMissing('settings', ['key' => 'ticket_width']);
        $this->actingAs(User::factory()->create(['role' => 'owner']))->put(route('admin.settings.update'), $values)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('58', (string) setting('ticket_width'));
        $this->assertSame('Vuelve pronto', setting('ticket_footer'));
        $this->assertSame('1', (string) setting('ticket_auto_print'));
        $this->put(route('admin.settings.update'), [...$values, 'ticket_width' => '90', 'ticket_footer' => str_repeat('a', 2001), 'ticket_auto_print' => 'maybe'])
            ->assertSessionHasErrors(['ticket_width', 'ticket_footer', 'ticket_auto_print']);
        $this->put(route('admin.settings.update'), [...$values, 'ticket_footer' => ''])->assertSessionHasNoErrors();
        $this->assertSame('', setting('ticket_footer'));
    }

    public function test_ticket_logo_falls_back_to_pdf_and_restores_after_deletion(): void
    {
        Storage::fake('uploads');
        $sale = $this->sale('owner');
        $this->assertStringContainsString('img/ats-computer.png', Branding::ticketLogo()['url']);
        $this->post('/admin/settings/logos/pdf', ['image' => UploadedFile::fake()->image('pdf.png', 600, 200)])->assertSessionHasNoErrors();
        $pdf = setting('logo_pdf');
        $this->get(route('admin.sales.ticket', $sale))->assertSee(basename($pdf))->assertSee('class="logo logo-fallback"', false);
        $this->post('/admin/settings/logos/ticket', ['image' => UploadedFile::fake()->image('ticket.png', 400, 150)])->assertSessionHasNoErrors();
        $ticket = setting('logo_ticket');
        Storage::disk('uploads')->assertExists($ticket);
        $this->get(route('admin.sales.ticket', $sale))->assertSee(basename($ticket))->assertDontSee(basename($pdf))->assertSee('class="logo"', false);
        $this->get(route('admin.settings'))->assertInertia(fn (Assert $page) => $page->where('logos.ticket.custom', true));
        $this->delete('/admin/settings/logos/ticket')->assertRedirect();
        Storage::disk('uploads')->assertMissing($ticket);
        $this->get(route('admin.sales.ticket', $sale))->assertSee(basename($pdf))->assertSee('class="logo logo-fallback"', false);
    }

    public function test_public_purchase_masks_customer_and_excludes_private_data(): void
    {
        $sale = $this->sale();
        auth()->logout();
        $this->get(route('sales.public', $sale->public_token))->assertOk()
            ->assertSee($sale->folio)->assertSee('M. J. Á. N.')->assertDontSee('María')->assertDontSee('Álvarez')
            ->assertDontSee('privado@example.test')->assertDontSee('5512347890')->assertDontSee('NOTA PRIVADA')->assertDontSee('REF-PRIVADA')
            ->assertSee('Memoria DDR5 de prueba')->assertSee('$232')->assertSee('DDR5-001')->assertSee('DDR5-002')
            ->assertSee('Vigente')->assertSee($sale->warranty->items->first()->endsAt()->format('d/m/Y'))
            ->assertSee(route('tracking.warranty'), false)->assertSee('name="robots" content="noindex, nofollow"', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertDontSee('Facturar mi compra');
    }

    public function test_public_unknown_or_malformed_token_is_404(): void
    {
        $this->get('/venta/'.str_repeat('x', 40))->assertNotFound();
        $this->get('/venta/incorrecto')->assertNotFound();
    }

    public function test_public_cancelled_sale_and_ticket_indicate_cancellation_and_void_warranties(): void
    {
        $sale = $this->sale('owner');
        app(SaleService::class)->cancel($sale, $sale->user, 'MOTIVO PRIVADO');
        $this->get(route('admin.sales.ticket', $sale))->assertOk()->assertSee('VENTA CANCELADA');
        auth()->logout();
        $this->get(route('sales.public', $sale->public_token))->assertOk()->assertSee('VENTA CANCELADA')->assertSee('Anulada')->assertDontSee('MOTIVO PRIVADO');
    }

    public function test_public_warranty_expiration_is_per_piece(): void
    {
        $sale = $this->sale();
        $sale->warranty->update(['starts_at' => today()->subMonthsNoOverflow(13)]);
        $sale->warranty->items->first()->update(['months' => 12]);
        auth()->logout();
        $this->get(route('sales.public', $sale->public_token))->assertOk()->assertSee('Vencida')->assertSee('Vigente');
    }

    public function test_public_purchase_has_request_limit(): void
    {
        $sale = $this->sale();
        auth()->logout();
        for ($i = 0; $i < 30; $i++) {
            $this->get(route('sales.public', $sale->public_token))->assertOk();
        }
        $this->get(route('sales.public', $sale->public_token))->assertStatus(429);
    }

    public function test_cash_ticket_includes_saved_cut_totals_movements_and_permissions(): void
    {
        $sale = $this->sale();
        $session = $sale->cashSession;
        $cash = app(CashService::class);
        $this->get(route('admin.cash.ticket', $session))->assertNotFound();
        $cash->move($sale->user, ['type' => 'in', 'amount' => 50, 'reason' => 'Cambio adicional']);
        $cash->move($sale->user, ['type' => 'out', 'amount' => 20, 'reason' => 'Mensajería']);
        $cash->close($sale->user, ['counted_amount' => 660, 'notes' => 'Faltante registrado']);
        $this->get(route('admin.cash.ticket', $session))->assertOk()
            ->assertSee('CORTE DE CAJA #'.$session->id)->assertSee('Vendedor de prueba')->assertSee('Apertura')->assertSee('Cierre')
            ->assertSee('Fondo inicial')->assertSee('$500.00')->assertSee('$132.00')->assertSee('$100.00')->assertSee('$50.00')->assertSee('$20.00')
            ->assertSee('Efectivo esperado')->assertSee('$662.00')->assertSee('$660.00')->assertSee('$-2.00')
            ->assertSee('Cambio adicional')->assertSee('Mensajería')->assertSee('Faltante registrado');
        $this->settings(['ticket_width' => '58']);
        $this->get(route('admin.cash.ticket', $session))->assertSee('data-ticket-width="58"', false);
        $this->actingAs(User::factory()->create(['role' => 'seller']))->get(route('admin.cash.ticket', $session))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'owner']))->get(route('admin.cash.ticket', $session))->assertOk();
        auth()->logout();
        $this->get(route('admin.cash.ticket', $session))->assertRedirect(route('login'));
        $this->get(route('admin.sales.ticket', $sale))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => 'tech']))->get(route('admin.sales.ticket', $sale))->assertForbidden();
    }

    public function test_auto_print_is_only_enabled_once_immediately_after_charging(): void
    {
        $sale = $this->sale();
        $this->settings(['ticket_auto_print' => '1']);
        $this->get(route('admin.sales.show', $sale))->assertInertia(fn (Assert $page) => $page->where('autoPrint', false));
        $data = ['items' => [['description' => 'Instalación', 'quantity' => 1, 'unit_price' => 116]], 'payments' => [['method' => 'cash', 'amount' => 116, 'received' => 200]]];
        $response = $this->post(route('admin.sales.store'), $data)->assertSessionHasNoErrors();
        $newSale = Sale::latest('id')->firstOrFail();
        $response->assertRedirect(route('admin.sales.show', $newSale));
        $this->get(route('admin.sales.show', $newSale))->assertInertia(fn (Assert $page) => $page->where('autoPrint', true));
        $this->get(route('admin.sales.show', $newSale))->assertInertia(fn (Assert $page) => $page->where('autoPrint', false));
        $this->settings(['ticket_auto_print' => '0']);
        $this->post(route('admin.sales.store'), $data)->assertSessionHasNoErrors();
        $this->get(route('admin.sales.show', Sale::latest('id')->firstOrFail()))->assertInertia(fn (Assert $page) => $page->where('autoPrint', false));
    }
}
