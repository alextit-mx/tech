<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\Hardware\Icecat;
use App\Support\Hardware\IcecatCoverage;
use App\Support\Hardware\IcecatSpecs;
use App\Support\Hardware\SpecExtractor;
use App\Support\PendingSpecs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IcecatTest extends TestCase
{
    use RefreshDatabase;

    private Icecat $icecat;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.icecat.username' => 'cuenta-de-pruebas']);
        $this->icecat = new Icecat(Storage::fake('icecat')->path(''));
        $this->app->instance(Icecat::class, $this->icecat);
        Storage::fake('uploads');
        Sleep::fake();
        Http::preventStrayRequests();
    }

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(base_path('tests/fixtures/icecat/'.$name.'.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    private function product(string $slot = 'ram', array $attributes = []): Product
    {
        return Product::factory()->create([
            'sku' => 'OB4711085948410', 'name' => 'RAM XPG DDR5 16GB AX5U6000C4816G-SLABRWH',
            'category_id' => Category::factory()->create(['builder_slot' => $slot])->id,
            'brand_id' => Brand::firstOrCreate(['name' => 'XPG'], ['slug' => 'xpg'])->id,
            'specs' => [], 'spec_sources' => [], ...$attributes,
        ]);
    }

    private function fakeFixture(string $fixture = 'ram-2576'): void
    {
        Http::fake(['live.icecat.biz/api/*' => Http::response(['data' => $this->fixture($fixture)])]);
    }

    private function catalogProduct(array $attributes = []): Product
    {
        return $this->product(attributes: [
            'category_id' => Category::factory()->create(['builder_slot' => null])->id,
            'short_description' => null, 'description' => null, ...$attributes,
        ]);
    }

    private function catalogFixture(): array
    {
        return [
            'GeneralInfo' => [
                'Title' => 'Monitor XPG ABC123',
                'SummaryDescription' => ['ShortSummaryDescription' => 'Monitor para trabajar y jugar.'],
                'Description' => ['LongDesc' => '<p>Una pantalla con colores vivos.</p>'],
            ],
            ...$this->features([
                'Diagonal de pantalla' => '27 pulgadas', 'Resolución' => '2560 x 1440',
                'Tipo de panel' => 'IPS', 'Frecuencia' => '165 Hz', 'Tiempo de respuesta' => '1 ms',
                'Brillo' => '350 cd/m²', 'HDMI' => 'Sí', 'DisplayPort' => 'Sí',
                'Altavoces' => 'Sí', 'Color' => 'Negro', 'Montaje VESA' => '100 x 100 mm',
                'Consumo' => '25 W', 'Peso' => '5 kg', 'Altura' => '45 cm', 'Ancho' => '60 cm',
                'Dato vacío' => '',
            ]),
            'Gallery' => [['Pic' => 'https://images.icecat.biz/catalog.png']],
        ];
    }

    public function test_catalog_enrichment_and_editor_preserve_generic_specs_and_business_data(): void
    {
        $product = $this->catalogProduct(['name' => 'Monitor XPG ABC123']);
        $product->refresh();
        $untouched = $product->only(['name', 'model', 'model_source', 'price', 'cost', 'stock', 'stock_24h', 'category_id', 'brand_id', 'is_published']);
        $fixture = $this->catalogFixture();
        $fixture['FeaturesGroups'][0]['Features'][] = $fixture['FeaturesGroups'][0]['Features'][0];
        $bytes = UploadedFile::fake()->image('monitor.png')->getContent();
        Http::fake([
            'live.icecat.biz/api/*' => Http::response(['data' => $fixture]),
            'https://images.icecat.biz/catalog.png' => Http::response($bytes),
        ]);
        $this->artisan('catalogo:icecat', ['--pendientes' => true, '--imagenes' => true])->assertSuccessful();
        $product->refresh();
        $this->assertSame($untouched, $product->only(array_keys($untouched)));
        $this->assertCount(14, $product->specs);
        $this->assertCount(14, array_unique(array_column($product->specs, 'name')));
        $this->assertSame('Monitor para trabajar y jugar.', $product->short_description);
        $this->assertSame('Una pantalla con colores vivos.', $product->description);
        $this->assertSame('icecat', $product->spec_sources[0]);
        $this->assertStringEndsWith('.webp', $product->images()->first()->path);
        $this->assertSame(['specs' => [], 'estimated' => []], $product->compatibilityPart());
        $this->assertFalse(PendingSpecs::products()->contains('id', $product->id));
        $this->assertCount(1, explode("\n", trim(Storage::disk('icecat')->get('pendientes.csv'))));
        $run = json_decode(Setting::find('icecat_last_run')->value, true);
        $this->assertSame([0, 1, 1], [$run['remaining'], $run['with_photos'], $run['total']]);
        $seller = User::factory()->create(['role' => 'seller']);
        $this->actingAs($seller)->getJson('/admin/products/'.$product->id.'/edit')
            ->assertOk()->assertJsonPath('product.specs', $product->specs);
        $payload = $product->only(['sku', 'name', 'category_id', 'cost_currency', 'price_mode', 'stock', 'stock_24h', 'specs']);
        $this->patch('/admin/products/'.$product->id, $payload)->assertSessionHasNoErrors();
        $this->assertSame($product->specs, $product->fresh()->specs);
        $this->assertSame('icecat', $product->fresh()->spec_sources[0]);
    }

    public function test_catalog_never_overwrites_manual_specs_or_existing_descriptions(): void
    {
        $product = $this->catalogProduct([
            'specs' => [['name' => 'Resolución', 'value' => 'Confirmada por el personal']],
            'spec_sources' => [0 => 'manual'],
            'short_description' => 'Resumen propio', 'description' => 'Descripción propia',
        ]);
        Http::fake(['live.icecat.biz/api/*' => Http::response(['data' => $this->catalogFixture()])]);
        $this->artisan('catalogo:icecat')->assertSuccessful();
        $product->refresh();
        $this->assertSame(['name' => 'Resolución', 'value' => 'Confirmada por el personal'], $product->specs[0]);
        $this->assertSame('manual', $product->spec_sources[0]);
        $this->assertSame('Resumen propio', $product->short_description);
        $this->assertSame('Descripción propia', $product->description);
        $product->update(['short_description' => null, 'spec_sources' => [...$product->spec_sources, 'short_description' => 'manual']]);
        $this->artisan('catalogo:icecat')->assertSuccessful();
        $this->assertNull($product->fresh()->short_description);
    }

    public function test_catalog_part_requires_a_model_code_and_slot_filter_still_excludes_catalog(): void
    {
        Http::fake(['*' => Http::response([], 404)]);
        foreach (['Negro' => '11111115', 'USB' => '22222220', '12345' => '33333335', 'A12' => '44444440'] as $token => $sku) {
            $product = $this->catalogProduct(['sku' => $sku, 'name' => 'Accesorio '.$token]);
            $this->icecat->find($product);
        }
        Http::assertSentCount(4);
        Http::assertNotSent(fn (Request $request) => isset($request['ProductCode']));
        $valid = $this->catalogProduct(['sku' => 'LOCAL', 'name' => 'Accesorio AB-123']);
        $this->icecat->find($valid);
        Http::assertSent(fn (Request $request) => ($request['ProductCode'] ?? null) === 'AB-123');
        $this->artisan('catalogo:icecat', ['--slot' => ['ram']])->assertSuccessful();
        Http::assertSentCount(5);
    }

    public function test_catalog_preserves_every_non_icecat_source_and_replaces_icecat_rows(): void
    {
        $rows = [
            ['name' => 'Resolución', 'value' => 'Importada'],
            ['name' => 'Derivada', 'value' => 'Valor derivado'],
            ['name' => 'Supuesto', 'value' => 'Valor supuesto'],
            ['name' => 'Sin fuente', 'value' => 'Dato previo'],
            ['name' => 'Obsoleta de Icecat', 'value' => 'Anterior'],
        ];
        $product = $this->catalogProduct([
            'specs' => $rows, 'spec_sources' => [0 => 'importacion', 1 => 'nombre', 2 => 'supuesto', 4 => 'icecat'],
        ]);
        Http::fake(['live.icecat.biz/api/*' => Http::response(['data' => $this->catalogFixture()])]);
        $this->artisan('catalogo:icecat')->assertSuccessful();
        $product->refresh();
        $this->assertSame(array_slice($rows, 0, 4), array_slice($product->specs, 0, 4));
        $this->assertSame(['importacion', 'nombre', 'supuesto'], array_slice($product->spec_sources, 0, 3));
        $this->assertArrayNotHasKey(3, $product->spec_sources);
        $this->assertNotContains('Obsoleta de Icecat', array_column($product->specs, 'name'));
        $this->assertSame(1, count(array_filter($product->specs, fn ($row) => $row['name'] === 'Resolución')));
    }

    public function test_failed_gallery_waits_thirty_days_and_does_not_block_the_next_product(): void
    {
        $product = $this->catalogProduct(['stock' => 1]);
        Http::fake([
            'live.icecat.biz/api/*' => Http::response(['data' => $this->catalogFixture()]),
            'https://images.icecat.biz/*' => Http::response('', 404),
        ]);
        $options = ['--pendientes' => true, '--imagenes' => true, '--limit' => 1];
        $this->artisan('catalogo:icecat', $options)->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertFalse($this->icecat->isPending($product->fresh(), true));
        $this->assertSame(0, json_decode(Setting::find('icecat_last_run')->value, true)['remaining']);
        $this->artisan('catalogo:icecat', $options)->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertSame(0, json_decode(Setting::find('icecat_last_run')->value, true)['processed']);
        $next = $this->catalogProduct(['sku' => '22222220', 'stock' => 0]);
        $this->artisan('catalogo:icecat', $options)->assertSuccessful();
        Http::assertSent(fn (Request $request) => ($request['GTIN'] ?? null) === $next->sku);
        $this->travel(29)->days();
        $this->assertFalse($this->icecat->isPending($product->fresh(), true));
        $this->travel(1)->days();
        $this->assertTrue($this->icecat->isPending($product->fresh(), true));
        $before = Http::recorded()->count();
        $this->artisan('catalogo:icecat', $options)->assertSuccessful();
        Http::assertSentCount($before + 1);
        $this->assertFalse($this->icecat->isPending($product->fresh(), true));
        $this->travelBack();
    }

    public function test_gallery_interrupted_by_time_is_retried_on_the_next_run(): void
    {
        $product = $this->catalogProduct();
        $bytes = UploadedFile::fake()->image('monitor.png')->getContent();
        Http::fake([
            'live.icecat.biz/api/*' => Http::response(['data' => $this->catalogFixture()]),
            'https://images.icecat.biz/*' => Http::response($bytes),
        ]);
        $options = ['--pendientes' => true, '--imagenes' => true];
        $this->artisan('catalogo:icecat', [...$options, '--max-segundos' => 1])->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertTrue($this->icecat->isPending($product->fresh(), true));
        $attempt = json_decode(Storage::disk('icecat')->get('image-attempts/'.$product->id.'.json'), true);
        $this->assertTrue($attempt['interrupted']);
        $this->assertSame(0, $attempt['downloaded']);
        $this->assertSame(1, json_decode(Setting::find('icecat_last_run')->value, true)['remaining']);
        $this->artisan('catalogo:icecat', $options)->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertSame(1, $product->images()->count());
        $this->assertFalse($this->icecat->isPending($product->fresh(), true));
    }

    public function test_completed_invalid_image_and_connection_failures_wait_thirty_days(): void
    {
        $product = $this->catalogProduct();
        $fixture = $this->catalogFixture();
        $fixture['Gallery'][] = ['Pic' => 'https://images.icecat.biz/timeout.png'];
        Http::fake([
            'live.icecat.biz/api/*' => Http::response(['data' => $fixture]),
            'https://images.icecat.biz/catalog.png' => Http::response('No es una imagen'),
            'https://images.icecat.biz/timeout.png' => Http::failedConnection(),
        ]);
        $options = ['--pendientes' => true, '--imagenes' => true];
        $this->artisan('catalogo:icecat', $options)->assertSuccessful();
        Http::assertSentCount(3);
        $this->assertFalse($this->icecat->isPending($product->fresh(), true));
        $this->artisan('catalogo:icecat', $options)->assertSuccessful();
        Http::assertSentCount(3);
        $this->travel(30)->days();
        $this->assertTrue($this->icecat->isPending($product->fresh(), true));
        $this->travelBack();
    }

    public function test_connection_failure_exhausting_the_budget_on_the_last_image_is_interrupted(): void
    {
        $product = $this->catalogProduct();
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'images.icecat.biz')) {
                $this->icecat->stopAt(microtime(true) - 1);
                throw new ConnectionException;
            }

            return Http::response(['data' => $this->catalogFixture()]);
        });
        $options = ['--pendientes' => true, '--imagenes' => true];
        $this->artisan('catalogo:icecat', $options)->assertSuccessful();
        $this->assertTrue($this->icecat->isPending($product->fresh(), true));
        $attempt = json_decode(Storage::disk('icecat')->get('image-attempts/'.$product->id.'.json'), true);
        $this->assertTrue($attempt['interrupted']);
        $this->artisan('catalogo:icecat', $options)->assertSuccessful();
        $this->assertSame(1, json_decode(Setting::find('icecat_last_run')->value, true)['processed']);
    }

    public function test_catalog_queue_priority_and_catalog_wide_progress_even_when_slot_is_filtered(): void
    {
        $rest = $this->catalogProduct(['sku' => '11111115', 'is_published' => false, 'stock' => 0, 'stock_24h' => 0]);
        $published = $this->catalogProduct(['sku' => '22222220', 'is_published' => true, 'stock' => 0, 'stock_24h' => 0]);
        $stock = $this->catalogProduct(['sku' => '33333335', 'is_published' => false, 'stock' => 0, 'stock_24h' => 1]);
        $photo = $this->catalogProduct(['sku' => '44444440', 'is_published' => true, 'stock' => 1]);
        $photo->images()->create(['path' => 'products/manual.webp', 'sort' => 1]);
        $first = $this->catalogProduct(['sku' => '55555555', 'is_published' => true, 'stock' => 1]);
        $second = $this->catalogProduct(['sku' => '66666660', 'is_published' => true, 'stock' => 1]);
        $fixture = $this->catalogFixture();
        $fixture['Gallery'] = [];
        Http::fake(['live.icecat.biz/api/*' => Http::response(['data' => $fixture])]);
        $this->artisan('catalogo:icecat', ['--pendientes' => true, '--limit' => 5])->assertSuccessful();
        $this->assertSame([$first->sku, $second->sku, $stock->sku, $photo->sku, $published->sku],
            Http::recorded()->map(fn ($pair) => $pair[0]['GTIN'])->all());
        $this->assertTrue($this->icecat->isPending($rest));
        $run = json_decode(Setting::find('icecat_last_run')->value, true);
        $this->assertSame([1, 1, 6], [$run['remaining'], $run['with_photos'], $run['total']]);
        $this->artisan('catalogo:icecat', ['--slot' => ['ram']])->assertSuccessful();
        $run = json_decode(Setting::find('icecat_last_run')->value, true);
        $this->assertSame([1, 1, 6], [$run['remaining'], $run['with_photos'], $run['total']]);
        Http::assertSentCount(5);
    }

    public function test_catalog_cached_fallback_retries_photos_without_refreshing_expired_gtin_and_new_products_are_pending(): void
    {
        $product = $this->catalogProduct(['name' => 'Monitor XPG ABC123']);
        $fixture = $this->catalogFixture();
        $bytes = UploadedFile::fake()->image('monitor.png')->getContent();
        Http::fake(fn (Request $request) => str_contains($request->url(), 'images.icecat.biz')
            ? Http::response($bytes)
            : (isset($request['GTIN']) ? Http::response([], 404) : Http::response(['data' => $fixture])));
        $this->artisan('catalogo:icecat', ['--pendientes' => true])->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertTrue($this->icecat->isPending($product->fresh(), true));
        $run = json_decode(Setting::find('icecat_last_run')->value, true);
        $this->assertSame(1, $run['remaining']);
        $this->travel(31)->days();
        $this->artisan('catalogo:icecat', ['--pendientes' => true, '--imagenes' => true])->assertSuccessful();
        Http::assertSentCount(3);
        $this->assertFalse($this->icecat->isPending($product->fresh(), true));
        $this->artisan('catalogo:icecat', ['--pendientes' => true, '--imagenes' => true])->assertSuccessful();
        Http::assertSentCount(3);
        $new = $this->catalogProduct(['sku' => '22222220', 'name' => 'Monitor XPG NUEVO123']);
        $this->assertTrue($this->icecat->isPending($new, true));
        $this->assertFalse($this->icecat->isPending($product->fresh(), true));
        $this->artisan('catalogo:icecat', ['--pendientes' => true])->assertSuccessful();
        Http::assertSentCount(5);
        $this->assertSame(1, json_decode(Setting::find('icecat_last_run')->value, true)['processed']);
        $this->assertFalse($this->icecat->isPending($new->fresh()));
        $this->artisan('catalogo:icecat', ['--pendientes' => true])->assertSuccessful();
        Http::assertSentCount(5);
        $this->travelBack();
    }

    public function test_pending_skips_positive_and_recent_negative_queries_and_retries_expired_negatives(): void
    {
        $positive = $this->product(attributes: ['sku' => '11111115', 'name' => 'RAM POSITIVE']);
        $negative = $this->product(attributes: ['sku' => '22222220', 'name' => 'RAM NEGATIVE-001']);
        Http::fake(fn (Request $request) => ($request['GTIN'] ?? null) === '11111115'
            ? Http::response(['data' => $this->fixture('ram-2576')]) : Http::response([], 404));
        $this->artisan('catalogo:icecat', ['--pendientes' => true])->assertSuccessful();
        Http::assertSentCount(3);
        $this->assertFalse($this->icecat->isPending($positive));
        $this->assertFalse($this->icecat->isPending($negative));
        $this->artisan('catalogo:icecat', ['--pendientes' => true])->assertSuccessful();
        Http::assertSentCount(3);
        $this->assertSame(0, json_decode(Setting::find('icecat_last_run')->value, true)['processed']);
        $this->travel(30)->days();
        $this->assertFalse($this->icecat->isPending($positive));
        $this->assertTrue($this->icecat->isPending($negative));
        $this->artisan('catalogo:icecat', ['--pendientes' => true])->assertSuccessful();
        Http::assertSentCount(5);
        $run = json_decode(Setting::find('icecat_last_run')->value, true);
        $this->assertSame(1, $run['processed']);
        $this->assertSame(0, $run['found']);
        $this->travelBack();
    }

    public function test_pending_prioritizes_available_products_before_applying_limit_and_records_totals(): void
    {
        $this->product(attributes: ['sku' => '11111115', 'name' => 'RAM NOSTOCK', 'stock' => 0, 'stock_24h' => 0]);
        $available = $this->product(attributes: ['sku' => '22222220', 'name' => 'RAM STOCK', 'stock' => 0, 'stock_24h' => 1]);
        $this->fakeFixture();
        $this->artisan('catalogo:icecat', ['--pendientes' => true, '--limit' => 1])->assertSuccessful();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['GTIN'] === $available->sku);
        $run = json_decode(Setting::find('icecat_last_run')->value, true);
        $this->assertSame(1, $run['processed']);
        $this->assertSame(1, $run['found']);
        $this->assertGreaterThan(0, $run['fields']);
        $this->assertSame(0, $run['photos']);
        $this->assertNotEmpty($run['date']);
        $this->artisan('catalogo:icecat', ['--pendientes' => true, '--simular' => true])->assertSuccessful();
        $this->assertSame($run, json_decode(Setting::find('icecat_last_run')->value, true));
    }

    public function test_time_budget_stops_before_another_product_or_image_and_validates_seconds(): void
    {
        $this->product(attributes: ['sku' => '11111115', 'name' => 'RAM FIRST']);
        $this->product(attributes: ['sku' => '22222220', 'name' => 'RAM SECOND']);
        $fixture = $this->fixture('ram-2576');
        $fixture['Gallery'] = [['Pic' => 'https://images.icecat.biz/test.png']];
        Http::fake(['live.icecat.biz/api/*' => Http::response(['data' => $fixture])]);
        $this->artisan('catalogo:icecat', ['--pendientes' => true, '--imagenes' => true, '--max-segundos' => 1])->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertSame(1, json_decode(Setting::find('icecat_last_run')->value, true)['processed']);
        foreach ([0, -1, 'abc', '1.5'] as $seconds) {
            $this->artisan('catalogo:icecat', ['--max-segundos' => $seconds])->assertFailed();
        }
        $this->icecat->stopAt(microtime(true) - 1);
        $this->assertNull($this->icecat->find(Product::first(), true)['data']);
        Http::assertSentCount(1);
    }

    public function test_enrichment_fills_only_empty_models_from_icecat_product_name(): void
    {
        $fixture = $this->fixture('ram-2576');
        $fixture['GeneralInfo']['ProductName'] = 'LANCER BLADE RGB';
        Http::fake(['live.icecat.biz/api/*' => Http::response(['data' => $fixture])]);
        $product = $this->product();
        $this->artisan('catalogo:icecat', ['--slot' => ['ram']])->assertSuccessful();
        $this->assertSame('LANCER BLADE RGB', $product->fresh()->model);
        $product->update(['model' => 'Modelo escrito por el personal']);
        $this->artisan('catalogo:icecat', ['--slot' => ['ram']])->assertSuccessful();
        $this->assertSame('Modelo escrito por el personal', $product->fresh()->model);
    }

    public function test_motherboard_extractor_recognizes_ddr_after_x(): void
    {
        foreach (['Mother AMD A520M-K ASUS Prime AM4 2XDDR4 64GB M-ATX 90MB1500-M0EAY0' => ['DDR4', 2], 'Mother AM5 4XDDR5' => ['DDR5', 4]] as $name => [$type, $slots]) {
            $derived = SpecExtractor::extract('motherboard', $name);
            $this->assertSame($type, $derived['specs']['memory_type']);
            $this->assertSame($slots, $derived['specs']['ram_slots']);
            $this->assertSame('nombre', $derived['sources']['memory_type']);
        }
    }

    public function test_real_fixtures_map_each_available_slot(): void
    {
        $cases = [
            ['storage', 'storage-nvme', ['type' => 'NVMe', 'capacity_gb' => 1000]],
            ['storage', 'storage-sata', ['type' => 'SATA SSD', 'capacity_gb' => 500]],
            ['storage', 'storage-hdd', ['type' => 'HDD', 'capacity_gb' => 2000]],
            ['motherboard', 'motherboard-1947', ['socket' => 'AM4', 'chipset' => 'A520', 'ram_slots' => 4, 'max_ram_gb' => 128, 'memory_type' => 'DDR4', 'form_factor' => 'mATX', 'm2_slots' => 1]],
            ['ram', 'ram-2576', ['capacity_gb' => 16, 'modules' => 1, 'memory_type' => 'DDR5', 'speed_mhz' => 6000]],
            ['ram', 'ram-228', ['capacity_gb' => 16, 'modules' => 2, 'memory_type' => 'DDR4', 'speed_mhz' => 2666]],
            ['gpu', 'gpu-3363', ['vram_gb' => 8, 'length_mm' => 304, 'tdp_w' => 180, 'recommended_psu_w' => 600, 'power_connector' => '16-pin']],
            ['gpu', 'gpu-3382', ['vram_gb' => 8, 'length_mm' => 199, 'tdp_w' => 109, 'recommended_psu_w' => 450, 'power_connector' => '8-pin']],
            ['psu', 'psu-277', ['watts' => 1000, 'certification' => '80+ Gold', 'pcie_8pin' => 6, 'pcie_16pin' => true]],
        ];
        foreach ($cases as [$slot, $fixture, $expected]) {
            $this->assertEquals($expected, IcecatSpecs::map($slot, $this->fixture($fixture)), $fixture);
        }
    }

    private function features(array $features): array
    {
        return ['FeaturesGroups' => [['Features' => collect($features)->map(fn ($value, $name) => ['Feature' => ['Name' => ['Value' => $name]], 'PresentationValue' => $value])->values()->all()]]];
    }

    public function test_storage_interface_normalization(): void
    {
        foreach (['NVMe' => 'NVMe', 'PCIe 4.0' => 'NVMe', 'M.2' => 'NVMe', 'SATA' => 'SATA SSD', 'HDD' => 'HDD'] as $value => $expected) {
            $this->assertSame(['type' => $expected], IcecatSpecs::map('storage', $this->features(['Interfaz' => $value])));
        }
        $this->assertSame([], IcecatSpecs::map('storage', $this->features(['Interfaz' => 'Desconocida'])));
    }

    public function test_case_cooler_and_normalizers_with_synthetic_features(): void
    {
        // No hubo muestras de gabinetes ni disipadores en el piloto.
        $case = $this->features(['Máxima longitud de la tarjeta de gráficos' => '360 mm', 'Fuente de alimentación incluida' => 'No', 'Formas de factor de tarjeta madre soportadas' => 'ATX, micro ATX, Mini-ITX']);
        $this->assertSame(['max_gpu_length_mm' => 360, 'includes_psu' => false, 'form_factors' => ['ATX', 'mATX', 'ITX']], IcecatSpecs::map('case', $case));
        $cooler = $this->features(['Potencia de diseño térmico (TDP)' => '250 W', 'Sockets de procesador soportados' => 'Zócalo AM4, AM5, LGA 1700, LGA1851']);
        $this->assertSame(['max_tdp_w' => 250, 'sockets' => ['AM4', 'AM5', 'LGA1700', 'LGA1851']], IcecatSpecs::map('cooler', $cooler));
        foreach (['2x 8-pin' => '2x8-pin', '3x 8-pin' => '3x8-pin', '1x 16-pin' => '16-pin', 'ninguno' => 'ninguno'] as $input => $expected) {
            $this->assertSame(['power_connector' => $expected], IcecatSpecs::map('gpu', $this->features(['Conectores de energia suplementario' => $input])));
        }
        $this->assertSame(['length_mm' => 268], IcecatSpecs::map('gpu', $this->features(['Longitud' => '268,3 mm'])));
        $this->assertSame(['pcie_8pin' => 3, 'pcie_16pin' => false], IcecatSpecs::map('psu', $this->features(['Conectores de poder PCI Express (8 pin)' => '3', 'Conectores de alimentación PCI Express (16 pines)' => '0'])));
        $this->assertSame([], IcecatSpecs::map('psu', []));
        $this->assertSame([], IcecatSpecs::map('motherboard', $this->features(['tipos de memoria compatibles' => 'DDR4-SDRAM, DDR5-SDRAM'])));
    }

    public function test_gtin_validates_standard_lengths_and_check_digit_and_restores_catalog_upcs(): void
    {
        foreach ([
            'OB00123456789012' => '00123456789012',
            'REM12345670' => '12345670',
            '1234567890128' => '1234567890128',
            '97855197726' => '097855197726',
            "OB\u{200B}840006669227" => '840006669227',
            'REM12345678' => null,
            '123456789' => null,
            '1234567890' => null,
            '97855197725' => null,
            'AB12345670CD' => null,
            '123456789012345' => null,
            '00000000' => null,
        ] as $sku => $expected) {
            $this->assertSame($expected, Icecat::gtin((string) $sku));
        }
    }

    public function test_part_extraction_and_editable_brand_aliases_use_real_catalog_names(): void
    {
        foreach ([
            ['Toshiba', 'DD Interno Toshiba 1TB New Pull DT01ABA100V 3.5', 'Toshiba', 'DT01ABA100V'],
            ['Corsair', 'Fuente Corsair 750W Ref Gold 80 PLUS RM750 Modular CP-9020195-NA/RF', 'Corsair', 'CP-9020195-NA'],
            ['MSI', 'Disipador MSI Mag Corefrozr AA13 Negro ARGB Lga 1700/1851 AM5/AM4', 'MSI', 'AA13'],
            ['Gamdias', 'Enfriamiento Gamdias Aura GL240 Digital WH ARGB Blanco 240MM AM5/LGA1851 AU-GL240 Digital WH', 'Gamdias', 'AU-GL240 Digital WH'],
            ['Canon', 'Escaner Canon Image Formula DR-C225 II Color 25PPM Oficio/adf 600X600DPI USB 2.0 Com/win/mac 3258C002AB Garantia con Fabricante', 'Canon', '3258C002AB'],
            ['Kingston', 'SSD Kingston SA400S37 480GB SATA KC-S44480-7S', 'Kingston Technology', 'KC-S44480-7S'],
            ['ADATA', 'Gabinete ADATA XPG Starker Air Btf Blanco ARGB ATX S/fuente Cristal Starkerairbtfmta-Whcww', 'XPG', 'Starkerairbtfmta-Whcww'],
            ['Sapphire', 'Tarjeta de Video Radeon RX9060 8GB GDDR6 Sapphire Bulk 11351-25-18', 'Sapphire', '11351-25-18'],
            [null, 'Cable de Corriente Xcase para Fuente ACCCABLE02180', 'Xcase', 'ACCCABLE02180'],
            ['HP', 'Monitor HP P/N: AB123 – XY 24 pulgadas', 'HP', 'AB123-XY'],
            ['HP', 'Monitor HP HDMI 1.4 1920X1080 24 pulgadas', null, null],
        ] as [$brand, $name, $expectedBrand, $expectedPart]) {
            $product = new Product(['sku' => 'LOCAL', 'name' => $name]);
            $product->setRelation('brand', $brand === null ? null : new Brand(['name' => $brand]));
            $this->assertSame($expectedBrand === null ? [] : ['part' => ['Brand' => $expectedBrand, 'ProductCode' => $expectedPart]], $this->icecat->queries($product), $name);
        }
    }

    public function test_prefixed_gtin_request_and_cached_second_run_make_no_http(): void
    {
        $p = $this->product();
        $this->fakeFixture();
        $this->artisan('catalogo:icecat')->assertSuccessful();
        Http::assertSent(fn (Request $r) => $r['GTIN'] === '4711085948410' && $r['Language'] === 'es' && $r['UserName'] === 'cuenta-de-pruebas');
        $this->assertTrue($p->fresh()->specsVerified());
        $this->assertSame(['icecat'], array_unique(array_values($p->fresh()->spec_sources)));
        $this->app->instance(Icecat::class, new Icecat(Storage::disk('icecat')->path('')));
        $this->artisan('catalogo:icecat')->expectsOutputToContain('Pendientes: 0')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertCount(1, explode("\n", trim(Storage::disk('icecat')->get('pendientes.csv'))));
        $this->artisan('catalogo:icecat', ['--refrescar' => true])->assertSuccessful();
        Http::assertSentCount(2);
        $this->travel(60)->days();
        $this->icecat->find($p);
        Http::assertSentCount(2);
    }

    public function test_fallback_by_brand_and_last_name_token_and_cached_fallback(): void
    {
        $p = $this->product();
        Http::fake(fn (Request $request) => isset($request['GTIN']) ? Http::response([], 404) : Http::response(['data' => $this->fixture('ram-2576')]));
        $result = $this->icecat->find($p);
        $this->assertSame('part', $result['method']);
        Http::assertSent(fn (Request $r) => isset($r['Brand']) && $r['Brand'] === 'XPG' && $r['ProductCode'] === 'AX5U6000C4816G-SLABRWH' && ! isset($r['GTIN']));
        $this->assertSame($result, $this->icecat->find($p));
        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_no_valid_gtin_uses_part_directly(): void
    {
        $p = $this->product(attributes: ['sku' => 'LOCAL-PART-01']);
        $this->fakeFixture();
        $this->assertSame('part', $this->icecat->find($p)['method']);
        Http::assertSent(fn (Request $r) => isset($r['Brand'], $r['ProductCode']) && ! isset($r['GTIN']));
        Http::assertSentCount(1);
    }

    public function test_negative_403_and_404_are_cached_and_expire_after_thirty_days(): void
    {
        $products = [$this->product(attributes: ['sku' => 'REM1234567890128']), $this->product(attributes: ['sku' => 'OB9876543210128', 'name' => 'RAM XPG DDR4 8GB OTRO-123'])];
        Http::fake(fn (Request $r) => Http::response(['msg' => 'Sin acceso o sin ficha'], (($r['GTIN'] ?? null) === '1234567890128' || ($r['ProductCode'] ?? null) === 'AX5U6000C4816G-SLABRWH') ? 403 : 404));
        foreach ($products as $i => $p) {
            $result = $this->icecat->find($p);
            $this->assertNull($result['data']);
            $this->assertSame($i === 0 ? 403 : 404, $result['code']);
            $this->assertSame($result, $this->icecat->find($p));
        }
        Http::assertSentCount(4);
        $this->travel(29)->days();
        foreach ($products as $p) {
            $this->icecat->find($p);
        }
        Http::assertSentCount(4);
        $this->travel(2)->days();
        foreach ($products as $p) {
            $this->icecat->find($p);
        }
        Http::assertSentCount(8);
        $this->icecat->find($products[0], true);
        Http::assertSentCount(10);
        $cached = collect(Storage::disk('icecat')->allFiles())->map(fn ($path) => json_decode(Storage::disk('icecat')->get($path), true));
        $this->assertEqualsCanonicalizing([403, 403, 404, 404], $cached->pluck('code')->all());
    }

    private function cacheQuery(array $query, int $code, array $attributes = []): string
    {
        $key = hash('sha256', json_encode(['UserName' => config('services.icecat.username'), 'Language' => 'es', ...$query])).'.json';
        Storage::disk('icecat')->put($key, json_encode([
            'queried_at' => now()->timestamp, 'code' => $code, 'data' => null, ...$attributes,
        ]));

        return $key;
    }

    public function test_old_errors_retry_after_one_day_and_stop_at_three_total_attempts_per_query(): void
    {
        $codes = ['11111115' => 400, '22222220' => 0, '33333335' => 503];
        $calls = 0;
        Http::fake(function (Request $request) use ($codes, &$calls) {
            $calls++;
            $code = $codes[$request['GTIN']];
            if ($code === 0) {
                throw new ConnectionException('No guardar el URL de la solicitud');
            }

            return Http::response(['message' => 'Error para cuenta-de-pruebas'], $code);
        });
        $paths = $products = [];
        foreach ($codes as $sku => $code) {
            $products[] = $this->product(attributes: ['sku' => (string) $sku, 'name' => 'Local', 'brand_id' => null]);
            $paths[$code] = $this->cacheQuery(['GTIN' => (string) $sku], $code);
        }
        $this->travel(23)->hours();
        foreach ($products as $product) {
            $this->assertFalse($this->icecat->isPending($product));
            $this->icecat->find($product);
        }
        $this->assertSame(0, $calls);
        $this->travel(1)->hours();
        foreach ($products as $product) {
            $this->assertTrue($this->icecat->isPending($product));
            $this->icecat->find($product);
            $this->assertFalse($this->icecat->isPending($product));
        }
        $this->assertSame(3, $calls);
        $this->travel(1)->days();
        foreach ($products as $product) {
            $this->icecat->find($product);
        }
        foreach ($paths as $code => $path) {
            $cache = Storage::disk('icecat')->json($path);
            $this->assertSame($code, $cache['code']);
            $this->assertSame(3, $cache['attempts']);
            $this->assertSame($code === 0 ? 'No se recibió respuesta de Icecat.' : 'Error para [redactado]', $cache['message']);
        }
        $this->travel(31)->days();
        foreach ($products as $product) {
            $this->assertFalse($this->icecat->isPending($product));
            $this->icecat->find($product);
        }
        $this->assertSame(6, $calls);
    }

    public function test_forced_retry_reuses_other_results_and_respects_simulation_limit_and_time(): void
    {
        $first = $this->product(attributes: ['sku' => '11111115', 'name' => 'RAM PRIMERA-123']);
        $duplicate = $this->product(attributes: ['sku' => 'OB11111115', 'name' => $first->name]);
        $second = $this->product(attributes: ['sku' => '22222220', 'name' => 'RAM SEGUNDA-123']);
        foreach ([$first, $second] as $product) {
            $queries = $this->icecat->queries($product);
            $this->cacheQuery($queries['gtin'], 400, ['attempts' => 3, 'queried_at' => now()->subDay()->timestamp]);
            $this->cacheQuery($queries['part'], $product->is($first) ? 403 : 404);
        }
        $sent = [];
        Http::fake(function (Request $request) use (&$sent) {
            $sent[] = $request->data();

            return Http::response([], 400);
        });
        $options = ['--simular' => true, '--imagenes' => true, '--reintentar-errores' => true];
        $this->artisan('catalogo:icecat', $options + ['--limit' => 1])->assertSuccessful();
        $this->assertSame([$first->sku], array_column($sent, 'GTIN'));
        $sent = [];
        $this->travel(1)->minutes();
        $this->artisan('catalogo:icecat', $options + ['--max-segundos' => 1])->assertSuccessful();
        $this->assertSame([$second->sku], array_column($sent, 'GTIN'));
        $sent = [];
        $this->artisan('catalogo:icecat', $options)->assertSuccessful();
        $this->assertEqualsCanonicalizing([$first->sku, $second->sku], array_column($sent, 'GTIN'));
        $this->assertCount(2, $sent);
        $this->assertSame([], $duplicate->fresh()->specs);
        $this->assertDatabaseCount('product_images', 0);
        $this->assertNull(IcecatCoverage::latest());
    }

    public function test_new_query_key_runs_without_waiting_for_old_part_error(): void
    {
        $product = $this->product(attributes: ['sku' => 'LOCAL', 'name' => 'RAM XPG CODIGO-123']);
        $oldKey = $this->cacheQuery($this->icecat->queries($product)['part'], 400, ['attempts' => 3]);
        $product->update(['name' => 'RAM XPG CODIGO-456']);
        Http::fake(['*' => Http::response([], 404)]);

        $this->assertTrue($this->icecat->isPending($product));
        $this->icecat->find($product);
        Http::assertSent(fn (Request $request) => $request['ProductCode'] === 'CODIGO-456');
        $this->assertSame(3, Storage::disk('icecat')->json($oldKey)['attempts']);
    }

    public function test_coverage_snapshot_groups_each_product_once_and_is_shared_with_csv_and_terminal(): void
    {
        $brand = Brand::factory()->create(['name' => 'Zeta']);
        $cases = [
            ['11111115', 'FIRST-123', 200, 403],
            ['22222220', 'SECOND-123', 400, 403],
            ['33333335', 'THIRD-123', 404, 404],
            ['44444440', 'FOURTH-123', 0, 404],
            ['55555555', 'FIFTH-123', 404, null],
            ['LOCAL', 'Sin código', null, null],
        ];
        foreach ($cases as $index => [$sku, $name, $gtin, $part]) {
            $product = $this->catalogProduct(['sku' => $sku, 'name' => $name, 'brand_id' => $brand->id, 'stock' => 0, 'stock_24h' => 1]);
            $queries = $this->icecat->queries($product);
            if ($gtin !== null) {
                $this->cacheQuery($queries['gtin'], $gtin, ['data' => $gtin === 200 ? ['GeneralInfo' => ['Title' => 'Prueba']] : null]);
            }
            if ($part !== null) {
                $this->cacheQuery($queries['part'], $part);
            }
            if ($index === 0) {
                $product->images()->create(['path' => 'products/manual.webp', 'sort' => 1]);
            }
        }
        $this->catalogProduct(['sku' => '66666660', 'name' => 'OTHER-123', 'stock' => 1, 'stock_24h' => 0]);
        $this->artisan('catalogo:icecat', ['--slot' => ['cpu'], '--pendientes' => true])->assertSuccessful();
        Http::assertNothingSent();
        $expected = ['Zeta', 6, 1, 5, 1, 1, 1, 1, 1, 1];
        $report = IcecatCoverage::latest();
        $this->assertSame($expected, IcecatCoverage::values($report['rows'][0]));
        $this->assertSame('XPG', $report['rows'][1]['brand']);

        $this->catalogProduct(['sku' => 'LOCAL-NEW', 'brand_id' => $brand->id]);
        $this->actingAs(User::factory()->create(['role' => 'seller']));
        $this->get(route('admin.specs.pending'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('photoCoverage.rows.0.brand_id', $brand->id)->where('photoCoverage.rows.0.total', 6));
        $csv = $this->get(route('admin.specs.coverage'))->assertOk()->assertDownload('cobertura-fotos-icecat.csv')->streamedContent();
        $this->assertStringContainsString('Zeta,6,1,5,1,1,1,1,1,1', $csv);
        $this->artisan('catalogo:icecat-reporte')->expectsTable(array_values(IcecatCoverage::COLUMNS), array_map(IcecatCoverage::values(...), $report['rows']))->assertSuccessful();
    }

    public function test_empty_success_and_connection_failure_are_negative_and_use_fallback(): void
    {
        $p = $this->product();
        Http::fake(['*' => Http::sequence()->push(['data' => []])->push(['statusCode' => 403])->pushFailedConnection()->pushFailedConnection()]);
        $result = $this->icecat->find($p);
        $this->assertSame([['method' => 'gtin', 'code' => 404], ['method' => 'part', 'code' => 403]], $result['attempts']);
        $result = $this->icecat->find($p, true);
        $this->assertNull($result['data']);
        $this->assertSame(0, $result['code']);
    }

    public function test_merge_replaces_name_table_assumed_and_unattributed_but_never_manual(): void
    {
        $p = $this->product('gpu', ['specs' => ['length_mm' => 340, 'tdp_w' => 100, 'power_connector' => '2x8-pin', 'recommended_psu_w' => 400, 'vram_gb' => 8, 'tier' => 2], 'spec_sources' => ['length_mm' => 'manual', 'tdp_w' => 'tabla', 'power_connector' => 'supuesto', 'recommended_psu_w' => 'nombre']]);
        $this->fakeFixture('gpu-3363');
        $this->artisan('catalogo:icecat', ['--slot' => ['gpu']])->assertSuccessful();
        $p->refresh();
        $this->assertSame(340, $p->specs['length_mm']);
        $this->assertSame('manual', $p->spec_sources['length_mm']);
        $this->assertSame(180, $p->specs['tdp_w']);
        $this->assertSame('16-pin', $p->specs['power_connector']);
        $this->assertSame(600, $p->specs['recommended_psu_w']);
        $this->assertSame(8, $p->specs['vram_gb']);
        foreach (['tdp_w', 'power_connector', 'recommended_psu_w', 'vram_gb'] as $field) {
            $this->assertSame('icecat', $p->spec_sources[$field]);
        }
        $this->assertSame(2, $p->specs['tier']);
        $this->assertFalse($p->specsVerified());
    }

    public function test_ram_variant_conflict_is_persisted_keeps_name_capacity_and_is_cleared_only_on_confirmation(): void
    {
        $name = 'RAM ADATA D41 DDR4 8GB 2666 AX4U266638G16-ST41';
        $derived = SpecExtractor::extract('ram', $name);
        $p = $this->product(attributes: ['name' => $name, 'specs' => $derived['specs'], 'spec_sources' => $derived['sources']]);
        $this->fakeFixture('ram-228');
        $this->artisan('catalogo:icecat')->expectsOutputToContain('Pendientes: 1')->assertSuccessful();
        $p->refresh();
        $conflicts = [['field' => 'capacity_gb', 'actual' => 8, 'icecat' => 16]];
        $this->assertSame($conflicts, $p->spec_conflicts);
        $this->assertSame(8, $p->specs['capacity_gb']);
        $this->assertSame(2, $p->specs['modules']);
        $this->assertSame('nombre', $p->spec_sources['capacity_gb']);
        $this->assertFalse($p->specsVerified());
        $this->assertContains('capacity_gb', $p->estimatedSpecs());
        $this->assertStringContainsString('capacity_gb', Storage::disk('icecat')->get('pendientes.csv'));
        $this->artisan('catalogo:icecat')->assertSuccessful();
        $this->assertSame($conflicts, $p->fresh()->spec_conflicts);
        Http::assertSentCount(1);
        $seller = User::factory()->create(['role' => 'seller']);
        $this->actingAs($seller)->getJson('/admin/products/'.$p->id.'/edit')->assertOk()->assertJsonPath('product.spec_conflicts', $conflicts);
        $payload = [...$p->only(['sku', 'name', 'slug', 'category_id', 'cost_currency', 'price_mode', 'stock', 'stock_24h', 'specs']), 'spec_conflicts' => []];
        $this->patch('/admin/products/'.$p->id, $payload)->assertSessionHasNoErrors();
        $this->assertSame($conflicts, $p->fresh()->spec_conflicts);
        $this->patch('/admin/products/'.$p->id, [...$payload, 'confirm_specs' => true])->assertSessionHasNoErrors();
        $this->assertSame([], $p->fresh()->spec_conflicts);
        $this->assertTrue($p->fresh()->specsVerified());
        $this->artisan('catalogo:icecat', ['--refrescar' => true])->assertSuccessful();
        $this->assertSame(8, $p->fresh()->specs['capacity_gb']);
        $this->assertSame([], $p->fresh()->spec_conflicts);
    }

    public function test_all_identity_fields_keep_the_name_value_on_conflict(): void
    {
        foreach (['ram' => ['modules' => [1, 2]], 'psu' => ['watts' => [650, 850]], 'gpu' => ['vram_gb' => [8, 16]], 'motherboard' => ['chipset' => ['A520', 'B550'], 'socket' => ['AM4', 'AM5']]] as $slot => $fields) {
            $actual = $official = [];
            foreach ($fields as $field => [$old, $new]) {
                $actual[$field] = $old;
                $official[$field] = $new;
            }
            $p = $this->product($slot, ['sku' => 'TEST-'.$slot, 'specs' => $actual, 'spec_sources' => array_fill_keys(array_keys($actual), 'nombre')]);
            $p->fill(IcecatSpecs::merge($p, $official));
            $this->assertSame($actual, $p->specs);
            $this->assertCount(count($fields), $p->spec_conflicts);
            $this->assertFalse($p->specsVerified());
        }
    }

    public function test_images_use_gallery_originals_in_order_only_for_products_without_photos(): void
    {
        $p = $this->product();
        $existing = $this->product(attributes: ['sku' => '9876543210128']);
        $existing->images()->create(['path' => 'products/manual.jpg', 'sort' => 1]);
        $fixture = $this->fixture('ram-2576');
        $file = UploadedFile::fake()->image('foto.png', 1800, 900);
        $bytes = file_get_contents($file->getRealPath());
        $urls = Icecat::gallery($fixture);
        Http::fake(['live.icecat.biz/api/*' => Http::response(['data' => $fixture]), $urls[0] => Http::response($bytes), $urls[1] => Http::response($bytes)]);
        $this->artisan('catalogo:icecat', ['--imagenes' => true])->assertSuccessful();
        $images = $p->images()->get();
        $this->assertCount(2, $images);
        $this->assertSame([1, 2], $images->pluck('sort')->all());
        foreach ($images as $image) {
            Storage::disk('uploads')->assertExists($image->path);
            $this->assertSame([1600, 800], array_slice(getimagesizefromstring(Storage::disk('uploads')->get($image->path)), 0, 2));
        }
        $this->assertSame(['products/manual.jpg'], $existing->images()->pluck('path')->all());
        Http::assertSentCount(4);
        $this->artisan('catalogo:icecat', ['--imagenes' => true])->assertSuccessful();
        Http::assertSentCount(4);
        $this->assertCount(2, $p->images()->get());
    }

    public function test_images_skip_timeouts_invalid_content_and_http_errors_and_stop_after_six(): void
    {
        $p = $this->product();
        $fixture = $this->fixture('ram-2576');
        $fixture['Gallery'] = array_map(fn ($i) => ['Pic' => 'https://images.icecat.biz/'.$i.'.png'], range(0, 10));
        $file = UploadedFile::fake()->image('foto.png');
        $bytes = file_get_contents($file->getRealPath());
        Http::fake([
            'live.icecat.biz/api/*' => Http::response(['data' => $fixture]),
            'https://images.icecat.biz/0.png' => Http::failedConnection(),
            'https://images.icecat.biz/1.png' => Http::response('no es imagen'),
            'https://images.icecat.biz/2.png' => Http::response('', 404),
            'https://images.icecat.biz/*' => Http::response($bytes),
        ]);
        $this->artisan('catalogo:icecat', ['--imagenes' => true])->assertSuccessful();
        $this->assertCount(6, $p->images()->get());
        $this->assertSame([1, 2, 3, 4, 5, 6], $p->images()->pluck('sort')->all());
        Http::assertSentCount(10);
        Http::assertNotSent(fn (Request $r) => in_array($r->url(), ['https://images.icecat.biz/9.png', 'https://images.icecat.biz/10.png'], true));
    }

    public function test_simulation_does_not_save_or_download_images_or_review_and_csv_previews_missing_fields(): void
    {
        $p = $this->product('gpu');
        $this->fakeFixture('gpu-3363');
        Artisan::command('equipos:revisar', function () {
            throw new \RuntimeException('No debe revisar equipos durante la simulación.');
        });
        $this->artisan('catalogo:icecat', ['--simular' => true, '--imagenes' => true])->assertSuccessful();
        $this->assertSame([], $p->fresh()->specs);
        $this->assertDatabaseCount('product_images', 0);
        Http::assertSentCount(1);
        $this->assertStringContainsString('tier', Storage::disk('icecat')->get('pendientes.csv'));
        $this->assertStringNotContainsString('length_mm', Storage::disk('icecat')->get('pendientes.csv'));
    }

    public function test_command_filters_slots_limit_reports_missing_codes_and_calls_review(): void
    {
        $this->product();
        $this->product(attributes: ['sku' => '9876543210128']);
        $this->product('psu', ['sku' => '1111111511111']);
        Http::fake(['*' => Http::response([], 403)]);
        $reviewed = false;
        Artisan::command('equipos:revisar', function () use (&$reviewed) {
            $reviewed = true;
        });
        $this->artisan('catalogo:icecat', ['--slot' => ['ram'], '--limit' => 1])->expectsOutputToContain('403')->expectsOutputToContain('XPG')->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertTrue($reviewed);
        $rows = array_map('str_getcsv', explode("\n", trim(Storage::disk('icecat')->get('pendientes.csv'))));
        $this->assertCount(3, $rows);
        $this->assertSame(['ram', 'ram'], [$rows[1][3], $rows[2][3]]);
    }

    public function test_missing_username_invalid_options_and_missing_identifiers_do_not_call_http(): void
    {
        $p = $this->product(attributes: ['sku' => 'LOCAL', 'brand_id' => null]);
        $this->assertNull($this->icecat->find($p)['data']);
        $this->artisan('catalogo:icecat', ['--slot' => ['invalid']])->assertFailed();
        $this->artisan('catalogo:icecat', ['--limit' => 0])->assertFailed();
        config(['services.icecat.username' => '']);
        $this->artisan('catalogo:icecat')->expectsOutputToContain('ICECAT_USERNAME')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertSame([], Storage::disk('icecat')->allFiles());
    }
}
