<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArProductApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_is_off_without_token_and_rejects_a_wrong_token(): void
    {
        config(['services.arsystems.token' => null]);
        $this->getJson('/api/ar/products?q=disco')->assertNotFound()
            ->assertJson(['message' => 'La API para ARsystems está desactivada.']);

        config(['services.arsystems.token' => 'token-correcto']);
        $this->getJson('/api/ar/products?q=disco')->assertUnauthorized();
        $this->withToken('otro')->getJson('/api/ar/products?q=disco')->assertUnauthorized()
            ->assertJson(['message' => 'Token incorrecto.']);
    }

    public function test_search_returns_products_without_iva_with_cost_and_markup(): void
    {
        config(['services.arsystems.token' => 'token-correcto', 'services.arsystems.share_cost' => true, 'services.arsystems.tax_rate' => 16]);
        $disk = Product::factory()->create([
            'name' => 'Disco duro WD Purple 1 TB', 'sku' => 'WD10PURZ', 'model' => 'WD10PURZ',
            'brand_id' => Brand::factory()->create(['name' => 'WD'])->id,
            'price' => 1392, 'price_mode' => 'show', 'cost' => 1000, 'cost_currency' => 'MXN', 'stock' => 3, 'stock_24h' => 2,
        ]);
        Product::factory()->create(['name' => 'Disco en dólares', 'price' => 2320, 'price_mode' => 'show', 'cost' => 50, 'cost_currency' => 'USD']);
        Product::factory()->create(['name' => 'Disco a cotizar', 'price' => 0, 'price_mode' => 'quote', 'cost' => null]);

        $rows = collect($this->withToken('token-correcto')->getJson('/api/ar/products?q=disco&limit=10')->assertOk()->json('data'))
            ->keyBy('name');

        $this->assertEquals([
            'id' => (string) $disk->id, 'sku' => 'WD10PURZ', 'brand' => 'WD', 'model' => 'WD10PURZ',
            'cost' => 1000, 'markup_percent' => 20, 'price' => 1200, 'stock' => 5,
        ], collect($rows['Disco duro WD Purple 1 TB'])->only(['id', 'sku', 'brand', 'model', 'cost', 'markup_percent', 'price', 'stock'])->all());
        // Costo en dólares: no se manda (no hay tipo de cambio); el precio sí, sin IVA.
        $this->assertNull($rows['Disco en dólares']['cost']);
        $this->assertEquals(2000, $rows['Disco en dólares']['price']);
        // «A cotizar»: sin precio.
        $this->assertNull($rows['Disco a cotizar']['price']);

        $this->withToken('token-correcto')->getJson("/api/ar/products/{$disk->id}")->assertOk()->assertJsonPath('data.price', 1200);
        $this->withToken('token-correcto')->getJson('/api/ar/products/999999')->assertNotFound();
        $this->withToken('token-correcto')->getJson('/api/ar/products?q=a')->assertStatus(422);
    }

    public function test_cost_can_be_hidden_from_ar(): void
    {
        config(['services.arsystems.token' => 'token-correcto', 'services.arsystems.share_cost' => false]);
        Product::factory()->create(['name' => 'Mouse óptico', 'price' => 116, 'price_mode' => 'show', 'cost' => 50, 'cost_currency' => 'MXN']);

        $row = $this->withToken('token-correcto')->getJson('/api/ar/products?q=mouse')->assertOk()->json('data.0');
        $this->assertNull($row['cost']);
        $this->assertNull($row['markup_percent']);
        $this->assertEquals(100, $row['price']);
    }
}
