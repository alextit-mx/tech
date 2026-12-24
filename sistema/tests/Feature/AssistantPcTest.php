<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Quote;
use App\Services\Assistant\AssistantTools;
use App\Services\Assistant\CatalogLookup;
use App\Services\Assistant\ChatAssistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** PCs completas: el servidor arma las propuestas A/B/C y la cotización se crea por letra. */
class AssistantPcTest extends TestCase
{
    use RefreshDatabase;

    private const SPECS = [
        'cpu' => ['series' => 'Ryzen 7000', 'power_w' => 162, 'socket' => 'AM5', 'cores' => 8, 'threads' => 16, 'tdp_w' => 120, 'igpu' => false, 'tier' => 4],
        'motherboard' => ['chipset' => 'B850', 'ram_slots' => 4, 'socket' => 'AM5', 'memory_type' => 'DDR5', 'form_factor' => 'ATX', 'm2_slots' => 2],
        'ram' => ['memory_type' => 'DDR5', 'capacity_gb' => 32, 'modules' => 2, 'speed_mhz' => 6000],
        'gpu' => ['recommended_psu_w' => 650, 'power_connector' => '8-pin', 'tdp_w' => 250, 'vram_gb' => 12, 'length_mm' => 300, 'tier' => 4],
        'storage' => ['type' => 'NVMe', 'capacity_gb' => 1000],
        'psu' => ['pcie_16pin' => true, 'pcie_8pin' => 2, 'watts' => 750, 'certification' => '80+ Gold'],
        'case' => ['includes_psu' => false, 'form_factors' => ['ATX', 'mATX'], 'max_gpu_length_mm' => 360],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openai.key' => 'test-key', 'services.assistant.enabled' => true]);
        Cache::flush();
    }

    /** Un armado compatible donde cada pieza cuesta $price; se deja "calculado" en la caché del armador. */
    private function seedLevel(string $use, string $level, float $price): array
    {
        $slots = [];
        foreach (self::SPECS as $slot => $specs) {
            $category = Category::firstOrCreate(['slug' => 'slot-'.$slot], ['name' => Str::title($slot), 'builder_slot' => $slot, 'is_visible' => true]);
            $product = Product::factory()->create(['category_id' => $category->id, 'is_published' => true, 'price' => $price, 'price_mode' => 'show', 'stock' => 3,
                'specs' => $specs, 'spec_sources' => array_fill_keys(array_keys($specs), 'manual')]);
            $slots[] = ['slot' => $slot, 'id' => $product->id];
        }
        Cache::put("assistant:propuesta:{$use}:{$level}", $slots, now()->addHour());

        return array_column($slots, 'id');
    }

    private function seedCreate(): void
    {
        $this->seedLevel('create', 'esencial', 1000);   // $7,000
        $this->seedLevel('create', 'equilibrada', 3000); // $21,000
        $this->seedLevel('create', 'alta', 6000);        // $42,000
        Cache::put('assistant:propuesta:create:extrema', [], now()->addHour());
    }

    public function test_detects_pc_use_and_budget(): void
    {
        $this->assertTrue(CatalogLookup::wantsPc('una cotizacion de una computadora gamer'));
        $this->assertSame('create', CatalogLookup::pcUse('para diseño grafico illustraitor y photoshop de maximo 30000'));
        $this->assertEquals(30000, CatalogLookup::parse('para diseño grafico de maximo 30000')['max']);
        $this->assertSame('gaming1080', CatalogLookup::pcUse('una pc para jugar fortnite'));
    }

    public function test_proposals_fit_the_budget_and_are_lettered(): void
    {
        $this->seedCreate();
        $result = app(AssistantTools::class)->proposals(['uso' => 'create', 'presupuesto' => 30000]);

        $this->assertSame(['A', 'B'], array_column($result['data']['propuestas'], 'propuesta'));
        $this->assertEquals([7000, 21000], array_column($result['data']['propuestas'], 'total'));
        $this->assertCount(7, $result['proposals']['B']['ids']);
        $this->assertSame('Propuesta B · Equilibrada', $result['cards'][1]['name']);

        $over = app(AssistantTools::class)->proposals(['uso' => 'create', 'presupuesto' => 5000]);
        $this->assertCount(1, $over['data']['propuestas']);
        $this->assertStringContainsString('Ninguna propuesta cabe', $over['data']['nota']);
    }

    public function test_quote_by_letter_uses_the_proposal_parts_plus_extras(): void
    {
        $this->seedCreate();
        $tools = app(AssistantTools::class);
        $proposals = $tools->proposals(['uso' => 'create', 'presupuesto' => 30000])['proposals'];
        $monitor = Product::factory()->create(['category_id' => Category::firstOrCreate(['slug' => 'monitores'], ['name' => 'Monitores', 'is_visible' => true])->id,
            'is_published' => true, 'price' => 1231.26, 'price_mode' => 'show']);

        $result = $tools->run('crear_cotizacion', ['nombre' => 'Alejandro', 'whatsapp' => '5544411250', 'propuesta' => 'b',
            'partidas' => [['producto_id' => $monitor->id, 'cantidad' => 1]]], ['proposals' => $proposals]);

        $quote = Quote::with('items')->sole();
        $this->assertSame($result['quote']['folio'], $quote->folio);
        $this->assertCount(8, $quote->items);
        $this->assertSame($proposals['B']['name'], $quote->build_name);

        $missing = $tools->run('crear_cotizacion', ['nombre' => 'Ana', 'whatsapp' => '5512345678', 'propuesta' => 'C'], ['proposals' => $proposals]);
        $this->assertStringContainsString('No encuentro la propuesta C', $missing['data']['error']);
    }

    public function test_pc_requests_get_proposals_before_the_model_and_remember_them(): void
    {
        $this->seedCreate();
        Http::fake([ChatAssistant::ENDPOINT => Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Te dejo dos opciones.']]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20]])]);

        $this->postJson('/asistente/mensaje', ['mensaje' => 'Quiero una computadora para diseño gráfico de máximo 30000'])->assertOk()
            ->assertJsonPath('cards.0.name', 'Propuesta A · Accesible')
            ->assertJsonPath('cards.1.price', 21000);
        $this->postJson('/asistente/mensaje', ['mensaje' => 'me gusta la B, soy Alejandro 5544411250'])->assertOk();

        Http::assertSent(fn (Request $request) => collect($request['messages'])->contains(fn ($m) => ($m['tool_calls'][0]['function']['name'] ?? null) === 'propuestas_pc'));
        // En el segundo turno la IA ve las propuestas vigentes para cotizar por letra.
        Http::assertSent(fn (Request $request) => collect($request['messages'])->contains(fn ($m) => $m['role'] === 'system' && str_contains($m['content'], 'B: PC Diseño y edición · Equilibrada')));
    }
}
