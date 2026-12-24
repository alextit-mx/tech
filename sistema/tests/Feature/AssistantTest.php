<?php

namespace Tests\Feature;

use App\Models\AssistantConversation;
use App\Models\Category;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Setting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\Assistant\AssistantTools;
use App\Services\Assistant\ChatAssistant;
use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openai.key' => 'test-key', 'services.assistant.enabled' => true, 'services.assistant.daily_budget_usd' => 3]);
        Cache::flush();
    }

    private function product(array $attributes = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'tarjetas-de-video'], ['name' => 'Tarjetas de video', 'is_visible' => true]);

        return Product::factory()->create(['category_id' => $category->id, 'is_published' => true, 'price' => 7999, 'price_mode' => 'show', 'stock' => 3, ...$attributes]);
    }

    private function toolCall(string $name, array $args): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [
            ['id' => 'call_'.Str::random(6), 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode($args)]],
        ]]]], 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 200]];
    }

    private function text(string $content): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]], 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 200, 'prompt_tokens_details' => ['cached_tokens' => 0]]];
    }

    private function fakeOpenAi(array ...$responses): void
    {
        $sequence = Http::sequence();
        foreach ($responses as $response) {
            $sequence->push($response);
        }
        Http::fake([ChatAssistant::ENDPOINT => $sequence]);
    }

    public function test_without_key_the_chat_is_hidden_and_answers_with_whatsapp(): void
    {
        config(['services.openai.key' => null]);
        Http::fake();

        $this->get('/contacto')->assertOk()->assertDontSee('data-assistant-open', false);
        $this->postJson('/asistente/mensaje', ['mensaje' => 'Hola'])->assertOk()
            ->assertJsonPath('limited', true)->assertJsonFragment(['quote' => null]);
        Http::assertNothingSent();
    }

    public function test_button_shows_on_site_pages_but_not_in_the_builder(): void
    {
        $this->get('/contacto')->assertOk()->assertSee('data-assistant-open', false);
        $this->get('/arma-tu-pc')->assertOk()->assertDontSee('assistant-fab', false);
    }

    public function test_search_tool_uses_the_catalog_and_returns_cards(): void
    {
        $gpu = $this->product(['name' => 'Tarjeta de video RTX 5060 8GB Prueba']);
        $this->fakeOpenAi($this->toolCall('buscar_productos', ['consulta' => 'RTX 5060']), $this->text('Te recomiendo la **RTX 5060**.'));

        $this->postJson('/asistente/mensaje', ['mensaje' => '¿Tienen RTX 5060?'])->assertOk()
            ->assertJsonPath('reply', 'Te recomiendo la **RTX 5060**.')
            ->assertJsonPath('cards.0.name', $gpu->name)
            ->assertJsonPath('cards.0.price', 7999);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer test-key')
            && $request['model'] === 'gpt-5-mini' && $request['reasoning_effort'] === 'low' && count($request['tools']) === 5
            // El primer mensaje (instrucciones fijas) no cambia entre turnos: lo aprovecha la caché de OpenAI.
            && $request['messages'][0]['role'] === 'system' && ! str_contains($request['messages'][0]['content'], 'ya mostrados'));
        // El resultado de la herramienta (con el id real) vuelve al modelo.
        Http::assertSent(fn (Request $request) => collect($request['messages'])->contains(fn ($m) => $m['role'] === 'tool' && str_contains($m['content'], '"producto_id":'.$gpu->id)));
    }

    public function test_quote_tool_saves_a_quote_with_catalog_prices(): void
    {
        $gpu = $this->product(['price' => 1500]);
        $this->fakeOpenAi(
            $this->toolCall('crear_cotizacion', ['nombre' => 'Ana Gamer', 'whatsapp' => '55 1234 5678', 'partidas' => [['producto_id' => $gpu->id, 'cantidad' => 2]]]),
            $this->text('Listo, tu cotización quedó guardada.'),
        );

        $response = $this->postJson('/asistente/mensaje', ['mensaje' => 'Cotízame dos, soy Ana, 5512345678'])->assertOk();

        $quote = Quote::with('items')->sole();
        $this->assertSame('assistant', $quote->source);
        $this->assertEquals(1500, $quote->items->first()->unit_price);
        $this->assertSame(2, (int) $quote->items->first()->quantity);
        $response->assertJsonPath('quote.folio', $quote->folio)
            ->assertJsonPath('quote.pdf', route('quotes.public.pdf', $quote->public_token))
            ->assertJsonPath('quote.pdf_anexos', route('quotes.public.pdf.annex', $quote->public_token));
        $this->getJson('/asistente/historial')->assertJsonPath('quote.folio', $quote->folio)->assertJsonCount(2, 'messages');
    }

    public function test_quote_tool_rejects_bad_data_without_saving(): void
    {
        $tools = app(AssistantTools::class);
        $gpu = $this->product();

        $this->assertStringContainsString('10 dígitos', $tools->run('crear_cotizacion', ['nombre' => 'Ana', 'whatsapp' => '123', 'partidas' => [['producto_id' => $gpu->id, 'cantidad' => 1]]])['data']['error']);
        $this->assertStringContainsString('999999', $tools->run('crear_cotizacion', ['nombre' => 'Ana', 'whatsapp' => '5512345678', 'partidas' => [['producto_id' => 999999, 'cantidad' => 1]]])['data']['error']);
        $this->assertStringContainsString('varias cotizaciones', $tools->run('crear_cotizacion', ['nombre' => 'Ana', 'whatsapp' => '5512345678', 'partidas' => [['producto_id' => $gpu->id, 'cantidad' => 1]]], ['quotes_today' => 3])['data']['error']);
        $this->assertSame(0, Quote::count());
    }

    public function test_incompatible_build_is_not_quoted(): void
    {
        $cpuCategory = Category::create(['slug' => 'slot-cpu', 'name' => 'CPU', 'builder_slot' => 'cpu', 'is_visible' => true]);
        $boardCategory = Category::create(['slug' => 'slot-motherboard', 'name' => 'Tarjetas madre', 'builder_slot' => 'motherboard', 'is_visible' => true]);
        $cpuSpecs = ['series' => 'Core Ultra 200S', 'power_w' => 160, 'socket' => 'LGA1851', 'tdp_w' => 125, 'igpu' => true, 'tier' => 4];
        $boardSpecs = ['chipset' => 'B850', 'ram_slots' => 4, 'socket' => 'AM5', 'memory_type' => 'DDR5', 'form_factor' => 'ATX'];
        $cpu = Product::factory()->create(['category_id' => $cpuCategory->id, 'is_published' => true, 'price' => 5000, 'specs' => $cpuSpecs, 'spec_sources' => array_fill_keys(array_keys($cpuSpecs), 'manual')]);
        $board = Product::factory()->create(['category_id' => $boardCategory->id, 'is_published' => true, 'price' => 4000, 'specs' => $boardSpecs, 'spec_sources' => array_fill_keys(array_keys($boardSpecs), 'manual')]);

        $result = app(AssistantTools::class)->run('crear_cotizacion', ['nombre' => 'Ana', 'whatsapp' => '5512345678', 'partidas' => [['producto_id' => $cpu->id, 'cantidad' => 1], ['producto_id' => $board->id, 'cantidad' => 1]]]);

        $this->assertSame('Las piezas no son compatibles.', $result['data']['error']);
        $this->assertNotEmpty($result['data']['detalles']);
        $this->assertSame(0, Quote::count());
    }

    public function test_daily_budget_stops_calls_and_spend_is_tracked(): void
    {
        $this->fakeOpenAi($this->text('Hola, ¿qué buscas?'));
        $this->postJson('/asistente/mensaje', ['mensaje' => 'Hola'])->assertOk()->assertJsonPath('limited', false);
        // gpt-5-mini: 1000 × 0.25 + 200 × 2.00 = 650 millonésimas de dólar.
        $this->assertEqualsWithDelta(0.00065, ChatAssistant::spentToday(), 0.000001);

        Cache::put('assistant:spend:'.now()->toDateString(), 3_000_001, now()->addDay());
        Http::fake();
        $this->postJson('/asistente/mensaje', ['mensaje' => 'Hola otra vez'])->assertOk()->assertJsonPath('limited', true);
        Http::assertNothingSent();
    }

    public function test_rate_limiter_is_defined_outside_the_routes_file(): void
    {
        // Producción usa `route:cache`: routes/site.php no se ejecuta, así que el limitador debe venir del proveedor.
        $limiter = new RateLimiter(app('cache')->store());
        \Illuminate\Support\Facades\RateLimiter::swap($limiter);
        (new AppServiceProvider(app()))->boot();

        $this->assertNotNull($limiter->limiter('assistant'));
        $this->assertStringNotContainsString('RateLimiter::for', file_get_contents(base_path('routes/site.php')));
    }

    public function test_knowledge_sales_flow_and_whatsapp_rules_reach_the_model(): void
    {
        Setting::updateOrCreate(['key' => 'assistant_knowledge'], ['value' => 'Horario: lunes a sábado de 10 a 19.']);
        Cache::flush();
        $this->fakeOpenAi($this->text('Abrimos de 10 a 19.'));

        $this->postJson('/asistente/mensaje', ['mensaje' => '¿A qué hora abren?'])->assertOk();

        Http::assertSent(function (Request $request) {
            $system = $request['messages'][0]['content'];

            return str_contains($system, 'Horario: lunes a sábado de 10 a 19.')
                && str_contains($system, 'hasta 3 opciones')
                && str_contains($system, 'Nunca digas que nosotros le enviaremos');
        });
    }

    public function test_session_expires_after_inactivity_and_starts_a_new_conversation(): void
    {
        $this->fakeOpenAi($this->text('Hola'), $this->text('Hola de nuevo'));
        $this->postJson('/asistente/mensaje', ['mensaje' => 'Hola'])->assertOk();
        $this->getJson('/asistente/historial')->assertJsonCount(2, 'messages')->assertJsonPath('last_at', fn ($at) => $at !== null);

        $this->travel(ChatAssistant::SESSION_MINUTES + 1)->minutes();
        $this->getJson('/asistente/historial')->assertJsonCount(0, 'messages')->assertJsonPath('last_at', null);
        $this->postJson('/asistente/mensaje', ['mensaje' => 'Sigo aquí'])->assertOk();
        $this->assertSame(2, AssistantConversation::count());
    }

    public function test_search_broadens_before_giving_up(): void
    {
        $this->product(['name' => 'Audífonos HyperX Cloud']);
        $tools = app(AssistantTools::class);

        $found = $tools->run('buscar_productos', ['consulta' => 'audífonos hyperx cloud 3 inalámbricos'])['data'];
        $this->assertSame('Audífonos HyperX Cloud', $found['resultados'][0]['nombre']);
        $this->assertStringContainsString('búsqueda más amplia', $found['nota']);

        $none = $tools->run('buscar_productos', ['consulta' => 'refrigerador'])['data'];
        $this->assertSame([], $none['resultados']);
        $this->assertStringContainsString('sinónimo', $none['sugerencia']);
    }

    public function test_owner_behavior_settings_shape_the_prompt_model_and_cost(): void
    {
        foreach (['assistant_model' => 'gpt-5-nano', 'assistant_reasoning' => 'medium', 'assistant_tone' => 'formal', 'assistant_questions' => '0', 'assistant_options' => '1', 'assistant_max_words' => '50'] as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::flush();
        $this->fakeOpenAi($this->text('Le propongo esta opción.'));

        $this->postJson('/asistente/mensaje', ['mensaje' => 'Quiero una PC'])->assertOk();

        Http::assertSent(function (Request $request) {
            $system = $request['messages'][0]['content'];

            return $request['model'] === 'gpt-5-nano' && $request['reasoning_effort'] === 'medium'
                && str_contains($system, 'de usted') && str_contains($system, 'Máximo 50 palabras')
                && str_contains($system, 'No hagas preguntas antes de proponer') && str_contains($system, 'la mejor opción real')
                && str_contains($system, 'Antes de decir que algo no lo tenemos') && str_contains($system, 'ofrécelo una sola vez')
                && str_contains($system, 'Nunca muestres al cliente ids');
        });
        // Precio de gpt-5-nano (elegido en el portal): 1000 × 0.05 + 200 × 0.40.
        $this->assertEqualsWithDelta(0.00013, ChatAssistant::spentToday(), 0.000001);
    }

    public function test_conversations_are_recorded_with_cost_and_quote(): void
    {
        $gpu = $this->product(['price' => 1500]);
        $this->fakeOpenAi(
            $this->text('¿Para qué juegos la quieres?'),
            $this->toolCall('crear_cotizacion', ['nombre' => 'Ana', 'whatsapp' => '5512345678', 'partidas' => [['producto_id' => $gpu->id, 'cantidad' => 1]]]),
            $this->text('Listo, folio generado.'),
            $this->text('Hola'),
        );

        $this->postJson('/asistente/mensaje', ['mensaje' => 'Quiero una PC'])->assertOk();
        $this->postJson('/asistente/mensaje', ['mensaje' => 'Cotízala, soy Ana 5512345678'])->assertOk();

        $conversation = AssistantConversation::sole();
        $this->assertSame(4, $conversation->message_count);
        $this->assertSame('Quiero una PC', $conversation->messages[0]['text']);
        $this->assertSame(['crear_cotizacion'], $conversation->messages[3]['tools']);
        $this->assertSame(Quote::sole()->id, $conversation->quote_id);
        $this->assertSame(650 * 3, $conversation->cost_micro);

        // Nueva conversación al reiniciar.
        $this->postJson('/asistente/reiniciar')->assertOk();
        $this->postJson('/asistente/mensaje', ['mensaje' => 'Hola'])->assertOk();
        $this->assertSame(2, AssistantConversation::count());
    }

    public function test_quote_tool_tells_the_model_the_free_whatsapp_button_without_urls(): void
    {
        $gpu = $this->product();
        $data = app(AssistantTools::class)->run('crear_cotizacion', ['nombre' => 'Ana', 'whatsapp' => '5512345678', 'partidas' => [['producto_id' => $gpu->id, 'cantidad' => 1]]])['data'];

        $this->assertStringContainsString('Enviar por WhatsApp', $data['siguiente_paso']);
        $this->assertArrayNotHasKey('pdf', $data);
        $this->assertArrayNotHasKey('pdf_anexos', $data);
        $this->assertArrayNotHasKey('whatsapp', $data);
    }

    public function test_only_the_owner_reviews_conversations_and_old_ones_are_pruned(): void
    {
        AssistantConversation::create(['uuid' => (string) Str::uuid(), 'messages' => [['role' => 'user', 'text' => 'Hola nueva']], 'message_count' => 1]);
        $old = AssistantConversation::create(['uuid' => (string) Str::uuid(), 'messages' => [['role' => 'user', 'text' => 'Vieja']], 'message_count' => 1]);
        $old->forceFill(['updated_at' => now()->subDays(31)])->saveQuietly();

        $this->actingAs(User::factory()->create(['role' => 'seller']))->get('/admin/asistente')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'owner']))->get('/admin/asistente')->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/AssistantConversations')->where('conversations.data.0.preview', 'Hola nueva'));

        $this->artisan('model:prune', ['--model' => [AssistantConversation::class]])->assertSuccessful();
        $this->assertSame(['Hola nueva'], AssistantConversation::pluck('messages')->map(fn ($m) => $m[0]['text'])->all());
    }

    public function test_owner_saves_the_assistant_knowledge(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'owner']))->put('/admin/settings', [
            'exchange_rate' => 18, 'quote_validity_days' => 7, 'business_name' => 'Tech Computer',
            'assistant_knowledge' => 'Formas de pago: efectivo y transferencia.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Formas de pago: efectivo y transferencia.', setting('assistant_knowledge'));
    }

    public function test_cached_input_is_charged_at_ten_percent(): void
    {
        $response = $this->text('Hola');
        $response['usage']['prompt_tokens_details']['cached_tokens'] = 800;
        $this->fakeOpenAi($response);

        $this->postJson('/asistente/mensaje', ['mensaje' => 'Hola'])->assertOk();
        // gpt-5-mini: (200 + 800 × 0.1) × 0.25 + 200 × 2.00 = 470 millonésimas.
        $this->assertEqualsWithDelta(0.00047, ChatAssistant::spentToday(), 0.000001);
    }

    public function test_honeypot_and_validation(): void
    {
        Http::fake();
        $this->postJson('/asistente/mensaje', ['mensaje' => 'Hola', 'website' => 'spam'])->assertOk();
        $this->postJson('/asistente/mensaje', ['mensaje' => str_repeat('a', 501)])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_openai_errors_answer_gracefully_and_reset_clears_history(): void
    {
        Http::fake([ChatAssistant::ENDPOINT => Http::sequence()->push(['error' => ['message' => 'fallo']], 500)->push($this->text('Hola'))]);
        $this->postJson('/asistente/mensaje', ['mensaje' => 'Hola'])->assertOk()->assertJsonPath('limited', false)
            ->assertJsonFragment(['quote' => null]);
        $this->getJson('/asistente/historial')->assertJsonCount(0, 'messages');

        $this->postJson('/asistente/mensaje', ['mensaje' => 'Hola'])->assertOk();
        $this->getJson('/asistente/historial')->assertJsonCount(2, 'messages');
        $this->postJson('/asistente/reiniciar')->assertOk();
        $this->getJson('/asistente/historial')->assertJsonCount(0, 'messages');
    }
}
