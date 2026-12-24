<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\QuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «Mostrar remates y caja abierta»: un solo ajuste para la tienda, el carrito, las cotizaciones en línea y el asistente. */
class OutletVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_outlet_is_detected_by_sku_note_or_name(): void
    {
        $this->assertTrue(Product::looksOutlet('OB7502266679875', 'TABLET VORAGO PAD 7', 'Descontinuado'));
        $this->assertTrue(Product::looksOutlet('REM889523026663', 'MB GIGABYTE H510M', null));
        $this->assertTrue(Product::looksOutlet('7501', 'CAJA ABIERTA DESCONTINUADA TABLET VORAGO', null));
        $this->assertTrue(Product::looksOutlet('16933412727347', 'DISIPADOR DEEPCOOL AS500 PLUS BLANCO RGB OPEN BOX', null));
        $this->assertTrue(Product::looksOutlet('4444', 'Mouse', 'Remate'));
        $this->assertFalse(Product::looksOutlet('845973089917', 'ADAPTADOR TPLINK ARCHER T2U AC600', null));
        $this->assertFalse(Product::looksOutlet('OBSIDIAN-1', 'Gabinete Obsidian', 'Nuevo'));

        // Se recalcula al guardar.
        $product = Product::factory()->create(['sku' => '1234', 'short_description' => null]);
        $this->assertFalse($product->is_outlet);
        $product->update(['short_description' => 'Caja abierta']);
        $this->assertTrue($product->fresh()->is_outlet);
    }

    public function test_hidden_outlet_disappears_from_every_public_place_but_stays_in_the_catalog(): void
    {
        $category = Category::factory()->create(['is_visible' => true]);
        $normal = Product::factory()->create(['sku' => '1002', 'name' => 'Teclado mecánico', 'category_id' => $category->id, 'is_published' => true, 'stock' => 3]);
        $openBox = Product::factory()->create(['sku' => 'OB1002', 'name' => 'Teclado mecánico', 'short_description' => 'Caja abierta', 'category_id' => $category->id, 'is_published' => true, 'stock' => 1]);
        $ids = [$normal->id, $openBox->id];

        // Por omisión se muestran.
        $this->assertTrue(Product::outletVisible());
        $this->get(route('shop.product', $openBox))->assertOk();
        $this->assertCount(2, Product::publiclyVisible()->whereIn('id', $ids)->get());

        Product::setOutletVisible(false);
        $this->get(route('shop.product', $openBox))->assertNotFound();
        $this->get(route('shop.product', $normal))->assertOk();
        // Carrito, catálogo del asistente y cotización en línea.
        $this->getJson(route('cart.products', ['ids' => implode(',', $ids)]))->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $normal->id);
        $this->assertSame([$normal->id], Product::publiclyVisible()->whereIn('id', $ids)->pluck('id')->all());
        $quote = app(QuoteService::class)->createFromCart(['name' => 'Cliente', 'phone' => '5512345678'],
            [['product_id' => $normal->id, 'quantity' => 1], ['product_id' => $openBox->id, 'quantity' => 1]], 'web');
        $this->assertSame([$normal->id], $quote->items()->pluck('product_id')->all());
        // Sigue publicado: en el portal y el punto de venta está disponible.
        $this->assertTrue($openBox->fresh()->is_published);

        Product::setOutletVisible(true);
        $this->get(route('shop.product', $openBox))->assertOk();
    }
}
