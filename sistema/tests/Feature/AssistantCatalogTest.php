<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\Assistant\CatalogLookup;
use App\Services\Assistant\ChatAssistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** El asistente busca en el catálogo antes de preguntar (búsqueda previa del servidor). */
class AssistantCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openai.key' => 'test-key', 'services.assistant.enabled' => true]);
        Cache::flush();
    }

    private function jabra(): Product
    {
        $category = Category::firstOrCreate(['slug' => 'audifonos'], ['name' => 'Audífonos', 'is_visible' => true]);
        $brand = Brand::create(['name' => 'Jabra', 'slug' => 'jabra']);

        return Product::factory()->create(['name' => 'Audífonos Jabra Evolve2 30 USB', 'category_id' => $category->id, 'brand_id' => $brand->id,
            'is_published' => true, 'price' => 1899, 'price_mode' => 'show', 'stock' => 4]);
    }

    private function fakeReply(string $text): void
    {
        Http::fake([ChatAssistant::ENDPOINT => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => $text]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20]])]);
    }

    public function test_parses_filler_plurals_and_budget(): void
    {
        $parsed = CatalogLookup::parse('¿Manejan diademas Jabra de $2,000?');
        $this->assertSame(['diadema', 'jabra'], $parsed['words']);
        $this->assertEquals(2000, $parsed['max']);
        $this->assertEquals(25000, CatalogLookup::parse('PC gamer de 25 mil')['max']);
        $this->assertSame('monitor', CatalogLookup::stem('monitores'));
    }

    public function test_candidates_try_synonyms_then_the_brand(): void
    {
        $this->jabra();
        $candidates = CatalogLookup::candidates('manejan diademas jabra');

        $this->assertSame('diadema jabra', $candidates[0]);
        $this->assertContains('audifono jabra', $candidates);
        $this->assertContains('jabra', $candidates);
    }

    public function test_finds_the_product_through_a_synonym(): void
    {
        $product = $this->jabra();
        $found = CatalogLookup::find('manejan diademas jabra');

        $this->assertSame($product->id, $found['products']->first()?->id);
        $this->assertFalse($found['exact']);
    }

    public function test_product_questions_are_searched_before_the_model_answers(): void
    {
        $this->jabra();
        $this->fakeReply('Sí, tenemos estos audífonos Jabra.');

        $this->postJson('/asistente/mensaje', ['mensaje' => 'manejan diademas jabra'])->assertOk()
            ->assertJsonPath('cards.0.name', 'Audífonos Jabra Evolve2 30 USB');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => collect($request['messages'])->contains(fn ($m) => $m['role'] === 'assistant' && ($m['tool_calls'][0]['function']['name'] ?? null) === 'buscar_productos')
            && collect($request['messages'])->contains(fn ($m) => $m['role'] === 'tool' && str_contains($m['content'], 'Jabra Evolve2')));
    }

    public function test_missing_products_tell_the_model_not_to_ask_for_budget(): void
    {
        $this->fakeReply('No lo encontré en línea; un asesor te lo consigue por WhatsApp.');

        $this->postJson('/asistente/mensaje', ['mensaje' => '¿Tienen proyectores Epson?'])->assertOk()->assertJsonPath('cards', []);

        Http::assertSent(fn (Request $request) => collect($request['messages'])->contains(fn ($m) => $m['role'] === 'tool' && str_contains($m['content'], 'sin preguntar presupuesto')));
    }

    public function test_greetings_skip_the_catalog_and_pc_requests_get_proposals_not_a_product_search(): void
    {
        $this->fakeReply('Hola');
        $this->postJson('/asistente/mensaje', ['mensaje' => 'Hola, ¿a qué hora abren?'])->assertOk();
        Http::assertNotSent(fn (Request $request) => collect($request['messages'])->contains(fn ($m) => $m['role'] === 'tool'));

        $this->postJson('/asistente/mensaje', ['mensaje' => 'Quiero una PC gamer de 25 mil'])->assertOk();
        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $request) => collect($request['messages'])->contains(fn ($m) => ($m['tool_calls'][0]['function']['name'] ?? null) === 'buscar_productos'));
        Http::assertSent(fn (Request $request) => collect($request['messages'])->contains(fn ($m) => ($m['tool_calls'][0]['function']['name'] ?? null) === 'propuestas_pc'));
    }
}
