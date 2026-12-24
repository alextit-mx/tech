<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Services\QuoteService;
use App\Support\Branding;
use App\Support\ImageVariants;
use App\Support\QuotePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QuoteAnnexTest extends TestCase
{
    use RefreshDatabase;

    private function quote(array $items = []): Quote
    {
        return app(QuoteService::class)->saveFromAdmin(null, [
            'customer_id' => Customer::create(['name' => 'Cliente de anexos'])->id,
            'items' => $items ?: [['description' => 'Servicio de instalación', 'quantity' => 1, 'unit_price' => 8765.43]],
        ], User::factory()->create());
    }

    public function test_annex_routes_require_the_same_access_as_normal_pdfs(): void
    {
        $quote = $this->quote();
        $portal = route('admin.quotes.pdf.annex', $quote);
        $public = route('quotes.public.pdf.annex', $quote->public_token);

        $this->get($portal)->assertRedirect('/login');
        $this->get('/cotizacion/token-invalido/pdf-anexos')->assertNotFound();
        $this->get($public)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename='.$quote->folio.'-anexos.pdf');
        foreach (['seller', 'owner'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get($portal)
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $this->actingAs(User::factory()->create(['is_active' => false]))->get($portal)->assertRedirect('/login');
        $this->assertGuest();

        $this->get($quote->publicUrl())->assertOk()->assertSee($public)->assertSee('PDF con fichas técnicas');
        $this->withSession(['created' => true])->get($quote->publicUrl())->assertOk()->assertSee($public);
    }

    public function test_annex_renders_product_details_and_summed_quantities_without_prices(): void
    {
        $product = Product::factory()->create([
            'name' => 'Memoria para estación de trabajo', 'sku' => 'RAM-R51-UNICA', 'model' => 'R51 DDR5',
            'brand_id' => Brand::factory()->create(['name' => 'Marca de prueba'])->id,
            'short_description' => str_repeat('Descripción completa del producto. ', 20),
            'warranty_months' => 36,
            'specs' => ['memory_type' => 'DDR5', 'capacity_gb' => 32, 'igpu' => false, 'sockets' => ['AM4', 'AM5'], 'tier' => 4,
                ['name' => 'Tecnología especial', 'value' => 'ECC']],
        ]);
        $line = app(QuoteService::class)->lineFromProduct($product);
        $quote = $this->quote([
            array_replace($line, ['quantity' => 2, 'unit_price' => 8765.43]),
            ['description' => 'Instalación personalizada R51', 'quantity' => 1, 'unit_price' => 9876.54],
            array_replace($line, ['quantity' => 3, 'unit_price' => 7654.32]),
        ]);
        $cards = QuotePdf::annexCards($quote);
        $this->assertCount(2, $cards);
        $this->assertSame(5, $cards[0]['quantity']);
        $this->assertLessThanOrEqual(353, mb_strlen($cards[0]['description']));
        $this->assertStringEndsWith('del...', $cards[0]['description']);
        $this->assertNull($cards[1]['image']);

        $html = view('pdf.quote-annex', ['quote' => $quote, 'annexCards' => $cards, 'logo' => Branding::pdfLogoPath()])->render();
        foreach (['Anexo · Fichas de productos', $quote->folio, $quote->created_at->format('d/m/Y'),
            'Marca de prueba', 'R51 DDR5', 'Tipo de memoria', 'DDR5', 'Capacidad (GB)', '32', 'No', 'AM4, AM5',
            'Tecnología especial', 'ECC', 'Garantía: 36 meses', 'Instalación personalizada R51', 'Cantidad cotizada: 5'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertSame(1, substr_count($html, $product->name));
        $this->assertSame(1, substr_count($html, $product->sku));
        foreach (['8765.43', '8,765.43', '9876.54', '9,876.54', '7654.32', '7,654.32', '17530.86', '17,530.86', '$', 'unit_price', 'unit_cost', 'line_total', 'Nivel'] as $price) {
            $this->assertStringNotContainsString($price, $html);
        }

        $normal = view('pdf.quote', ['quote' => $quote->load('user'), 'logo' => Branding::pdfLogoPath()])->render();
        $this->assertStringNotContainsString('annex-grid', $normal);
        $this->assertStringContainsString('P. unitario', $normal);
    }

    public function test_deleted_products_keep_the_copied_details_and_free_items_remain_separate(): void
    {
        $product = Product::factory()->create(['sku' => 'BORRADO-R51', 'name' => 'Producto original', 'model' => 'Modelo original', 'warranty_months' => 6]);
        $line = app(QuoteService::class)->lineFromProduct($product);
        $quote = $this->quote([$line, $line,
            ['description' => 'Servicio libre', 'quantity' => 2, 'unit_price' => null],
            ['description' => 'Servicio libre', 'quantity' => 3, 'unit_price' => null],
        ]);
        $product->update(['name' => 'Nombre posterior', 'model' => 'Modelo posterior']);
        $product->delete();

        $cards = QuotePdf::annexCards($quote->fresh());
        $this->assertCount(3, $cards);
        $this->assertSame(2, $cards[0]['quantity']);
        $this->assertSame($line['description'], $cards[0]['name']);
        $this->assertSame('Modelo original', $cards[0]['model']);
        $this->assertSame('6 MESES', $cards[0]['warranty']);
        $this->assertNull($cards[0]['image']);
        $this->assertCount(0, $cards[0]['specs']);

        $product->forceDelete();
        $html = view('pdf.quote-annex', ['quote' => $quote, 'annexCards' => QuotePdf::annexCards($quote->fresh()), 'logo' => Branding::pdfLogoPath()])->render();
        foreach (['Producto original', 'Modelo original', 'BORRADO-R51', '6 MESES'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('posterior', $html);
    }

    public static function imageSources(): array
    {
        return ['variante pequeña' => [true], 'original sin variantes' => [false]];
    }

    #[DataProvider('imageSources')]
    public function test_annex_embeds_webp_images_and_limits_specs(bool $variant): void
    {
        $disk = Storage::fake('uploads');
        $product = Product::factory()->create(['specs' => array_fill_keys(array_map(fn ($n) => 'dato_'.$n, range(1, 12)), 'Valor')]);
        $product->images()->create(['path' => 'products/annex.webp']);
        $path = $variant ? ImageVariants::path('products/annex.webp', 400) : 'products/annex.webp';
        $image = imagecreatetruecolor(40, 40);
        ob_start();
        imagewebp($image);
        $disk->put($path, ob_get_clean());
        imagedestroy($image);
        $quote = $this->quote([app(QuoteService::class)->lineFromProduct($product)]);
        $cards = QuotePdf::annexCards($quote);
        $this->assertSame($disk->path($path), $cards[0]['image']);
        $this->assertCount(10, $cards[0]['specs']);
        $previousWarnings = $GLOBALS['_dompdf_warnings'] ?? [];
        try {
            $GLOBALS['_dompdf_warnings'] = [];
            $pdf = QuotePdf::withAnnex($quote);
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
            $this->assertSame([], $GLOBALS['_dompdf_warnings']);
            $this->assertStringContainsString('/Subtype /Image', $pdf->getContent());
        } finally {
            $GLOBALS['_dompdf_warnings'] = $previousWarnings;
        }
        $disk->delete($path);
        $this->assertNull(QuotePdf::annexCards($quote)[0]['image']);
    }
}
