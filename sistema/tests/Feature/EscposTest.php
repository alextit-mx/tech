<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use App\Services\CashService;
use App\Services\SaleService;
use App\Support\Escpos\Printer;
use App\Support\Escpos\TicketRenderer;
use App\Support\Ticket;
use chillerlan\QRCode\QRCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EscposTest extends TestCase
{
    use RefreshDatabase;

    private function setting(string $key, string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::flush();
    }

    private function sale(string $method = 'cash'): Sale
    {
        $user = User::factory()->create(['role' => 'seller', 'name' => 'José Núñez']);
        app(CashService::class)->open($user, ['opening_amount' => 500]);
        $sale = app(SaleService::class)->complete([
            'items' => [['description' => 'Instalación de memoria', 'quantity' => 2, 'unit_price' => 116, 'warranty' => '12 MESES', 'serials' => ['SERIE-001', 'SERIE-002']]],
            'payments' => [['method' => $method, 'amount' => 232, 'received' => $method === 'cash' ? 300 : null]],
        ], $user);
        $this->actingAs($user);

        return $sale;
    }

    public function test_initialization_codepages_accents_and_control_character_sanitizing(): void
    {
        foreach (['1252' => 16, '850' => 2, '858' => 19] as $codepage => $page) {
            $printer = new Printer(58, (string) $codepage);
            $output = $printer->line('ñ á é í ó ú ü ¿ ¡ $')->line("Texto\x1bp\x00\x19\xfa seguro")->finish();
            $this->assertStringStartsWith("\x1b@\x1bt".chr($page), $output);
            $this->assertStringContainsString(iconv('UTF-8', 'CP'.$codepage, 'ñ á é í ó ú ü ¿ ¡ $'), $output);
            $this->assertStringNotContainsString("\x1bp", $output);
            $this->assertStringEndsWith("\x1dVB\x00", $output);
        }
    }

    public function test_columns_wrap_and_align_amounts_at_both_widths(): void
    {
        foreach ([58 => 32, 80 => 48] as $width => $columns) {
            $p = new Printer($width);
            $output = $p->line(str_repeat('Á', 100))->pair('Tarjeta de crédito', '$1,234.56')->separator()->finish();
            $this->assertStringContainsString(str_repeat("\xc1", $columns)."\n", $output);
            $line = 'Tarjeta de crédito';
            $encoded = iconv('UTF-8', 'CP1252', $line);
            $this->assertStringContainsString($encoded.str_repeat(' ', $columns - strlen($encoded) - 9)."$1,234.56\n", $output);
            $this->assertStringContainsString(str_repeat('-', $columns)."\n", $output);
        }
    }

    public function test_raster_header_has_correct_dimensions_and_monochrome_threshold(): void
    {
        foreach ([58 => 384, 80 => 576] as $width => $dots) {
            $image = imagecreatetruecolor($dots, 2);
            imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
            imagesetpixel($image, 0, 0, imagecolorallocate($image, 0, 0, 0));
            $output = (new Printer($width))->raster($image)->finish();
            $header = "\x1dv0\x00".pack('vv', intdiv($dots, 8), 2);
            $this->assertStringContainsString($header."\x80".str_repeat("\x00", intdiv($dots, 8) * 2 - 1), $output);
            imagedestroy($image);
        }
    }

    public function test_sale_content_logo_dimensions_and_qr_decode(): void
    {
        Storage::fake('uploads');
        $file = UploadedFile::fake()->image('logo.png', 40, 20);
        Storage::disk('uploads')->put('branding/test.png', $file->getContent());
        $this->setting('logo_ticket', 'branding/test.png');
        $this->setting('business_name', 'Negocio de prueba');
        $this->setting('ticket_footer', 'Gracias por tu visita');
        $sale = $this->sale();
        foreach ([58 => 384, 80 => 576] as $width => $dots) {
            $output = app(TicketRenderer::class)->sale($sale, $width);
            $header = "\x1dv0\x00".pack('vv', intdiv($dots, 8), intdiv($dots, 2));
            $this->assertStringContainsString($header, $output);
            foreach (['Negocio de prueba', $sale->folio, 'Instalación de memoria', 'José Núñez', 'SERIE-001', 'SERIE-002', '12 MESES', '$200.00', '$32.00', '$232.00', '$68.00', 'Gracias por tu visita', 'Consulta tu compra y garantía en línea'] as $text) {
                $encoded = iconv('UTF-8', 'CP1252', $text);
                $this->assertStringContainsString($encoded, str_replace("\n", ' ', $output));
            }
            $logoOffset = strpos($output, $header) + 8 + intdiv($dots, 8) * intdiv($dots, 2);
            $qrOffset = strpos($output, "\x1dv0\x00", $logoOffset);
            $dimensions = unpack('vbytes/vheight', substr($output, $qrOffset + 4, 4));
            $qr = imagecreatetruecolor($dimensions['bytes'] * 8, $dimensions['height']);
            $white = imagecolorallocate($qr, 255, 255, 255);
            imagefill($qr, 0, 0, $white);
            $black = imagecolorallocate($qr, 0, 0, 0);
            for ($y = 0; $y < $dimensions['height']; $y++) {
                for ($x = 0; $x < $dimensions['bytes'] * 8; $x++) {
                    $byte = ord($output[$qrOffset + 8 + $y * $dimensions['bytes'] + intdiv($x, 8)]);
                    if ($byte & (1 << (7 - $x % 8))) {
                        imagesetpixel($qr, $x, $y, $black);
                    }
                }
            }
            ob_start();
            imagepng($qr);
            $png = ob_get_clean();
            imagedestroy($qr);
            $decoded = (new QRCode)->readFromBlob($png);
            $this->assertSame(url('/venta/'.$sale->public_token), $decoded->data);
            $this->assertSame('M', (string) $decoded->eccLevel);
        }
    }

    public function test_sale_routes_validate_width_and_use_setting_when_omitted(): void
    {
        $sale = $this->sale();
        $url = route('admin.sales.escpos', $sale);
        foreach ([58 => 32, 80 => 48] as $width => $columns) {
            $response = $this->getJson($url.'?ancho='.$width)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            $this->assertStringContainsString(str_repeat('-', $columns)."\n", base64_decode($response->json('data'), true));
        }
        $this->setting('ticket_width', '58');
        $this->assertStringContainsString(str_repeat('-', 32)."\n", base64_decode($this->getJson($url)->json('data'), true));
        $this->getJson($url.'?ancho=90&cajon=2')->assertUnprocessable()->assertJsonValidationErrors(['ancho', 'cajon']);
    }

    public function test_drawer_pulse_requires_cash_request_setting_and_completed_sale(): void
    {
        $sale = $this->sale();
        $url = route('admin.sales.escpos', $sale);
        $this->assertTrue(Ticket::drawerEnabled());
        $pulse = "\x1bp\x00\x19\xfa";
        $this->assertStringNotContainsString($pulse, base64_decode($this->getJson($url)->json('data')));
        $this->assertStringEndsWith("\x1dVB\x00".$pulse, base64_decode($this->getJson($url.'?cajon=1')->json('data')));
        $this->setting('cash_drawer_enabled', '0');
        $this->assertStringNotContainsString($pulse, base64_decode($this->getJson($url.'?cajon=1')->json('data')));
        $this->setting('cash_drawer_enabled', '1');
        $sale->user->update(['role' => 'owner']);
        app(SaleService::class)->cancel($sale, $sale->user, 'Prueba');
        $this->assertStringNotContainsString($pulse, base64_decode($this->getJson($url.'?cajon=1')->json('data')));
        $debit = $this->sale('debit');
        $this->assertStringNotContainsString($pulse, base64_decode($this->getJson(route('admin.sales.escpos', $debit).'?cajon=1')->json('data')));
    }

    public function test_cash_escpos_and_drawer_log_do_not_change_expected_cash(): void
    {
        $sale = $this->sale();
        $cash = app(CashService::class);
        $session = $sale->cashSession;
        $expected = $cash->summary($session)['expected'];
        $this->postJson(route('admin.cash.drawer'), ['amount' => 1000, 'type' => 'out', 'reason' => 'Manipulado'])->assertOk();
        $this->assertDatabaseHas('cash_movements', ['cash_session_id' => $session->id, 'user_id' => $sale->user_id, 'type' => 'drawer', 'amount' => 0, 'reason' => 'Apertura manual']);
        $this->assertSame($expected, $cash->summary($session)['expected']);
        $url = route('admin.cash.escpos', $session);
        $this->getJson($url)->assertNotFound();
        $cash->close($sale->user, ['counted_amount' => $expected]);
        $this->postJson(route('admin.cash.drawer'))->assertUnprocessable();
        foreach ([58 => 32, 80 => 48] as $width => $columns) {
            $output = base64_decode($this->getJson($url.'?ancho='.$width.'&cajon=1')->assertOk()->json('data'));
            $this->assertStringContainsString('CORTE DE CAJA #'.$session->id, $output);
            $this->assertStringContainsString('Apertura manual', $output);
            $this->assertStringContainsString(str_repeat('-', $columns), $output);
            $this->assertStringEndsWith("\x1dVB\x00", $output);
        }
        $this->get(route('admin.cash.ticket', $session))->assertOk()->assertSee('Apertura manual')->assertSee('Cajón');
        $this->getJson($url.'?ancho=90')->assertUnprocessable();
    }

    public function test_sale_cash_and_drawer_permissions(): void
    {
        $sale = $this->sale();
        $session = $sale->cashSession;
        app(CashService::class)->close($sale->user, ['counted_amount' => 732]);
        $urls = [route('admin.sales.escpos', $sale), route('admin.cash.escpos', $session)];
        $this->actingAs(User::factory()->create(['role' => 'seller']));
        $this->getJson($urls[0])->assertOk();
        $this->getJson($urls[1])->assertForbidden();
        $this->postJson(route('admin.cash.drawer'))->assertUnprocessable();
        $this->actingAs(User::factory()->create(['role' => 'owner']));
        $this->getJson($urls[1])->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'tech']));
        foreach ($urls as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $this->postJson(route('admin.cash.drawer'))->assertForbidden();
        auth()->logout();
        foreach ($urls as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
        $this->postJson(route('admin.cash.drawer'))->assertUnauthorized();
    }

    public function test_new_settings_are_owner_only_and_validated(): void
    {
        $this->sale();
        $values = ['exchange_rate' => 20, 'quote_validity_days' => 7, 'business_name' => 'Tienda', 'ticket_codepage' => '858', 'cash_drawer_enabled' => '0'];
        $url = route('admin.settings.update');
        $this->put($url, $values)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'owner']));
        $this->put($url, $values)->assertSessionHasNoErrors();
        $this->assertSame('858', setting('ticket_codepage'));
        $this->assertFalse(Ticket::drawerEnabled());
        $this->put($url, [...$values, 'ticket_codepage' => 'bad', 'cash_drawer_enabled' => 'yes'])->assertSessionHasErrors(['ticket_codepage', 'cash_drawer_enabled']);
    }
}
