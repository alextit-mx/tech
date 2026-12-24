<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\PriceChange;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog\SupplierPriceList;
use App\Support\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Productos → "Subir Excel de precios": actualiza y agrega por SKU; nunca borra, oculta ni restaura. */
class PriceListImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function owner(): User
    {
        return User::factory()->create(['role' => 'owner']);
    }

    /** @param  list<list<mixed>>  $rows  primera fila = encabezados */
    private function xlsx(array $rows, string $name = 'lista.xlsx'): UploadedFile
    {
        $titles = array_shift($rows);
        $columns = array_fill_keys($titles, ['text', 20]);
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        Xlsx::write($path, 'Hoja', $columns, array_map(fn ($r) => array_combine($titles, $r), $rows));

        return new UploadedFile($path, $name, null, null, true);
    }

    private function supplierFile(): UploadedFile
    {
        return $this->xlsx([
            ['ID', 'PRODUCTO', 'PRECIO', 'CENTRO', '24H'],
            ['1001', 'MOUSE LOGITECH G502 HERO NEGRO 12M DE GARANTIA', '150.5', '3', '0'],
            ['1002', 'TECLADO REDRAGON KUMARA RGB', '499', '2', '1'],
            ['1003', 'REMATE MOUSE GENERICO USB', '35', '0', '0'],
            ['2002', 'MOUSE ARCHIVADO', '10', '1', '0'],
            ['3003', 'MOUSE PRECIO MALO', 'abc', '1', '0'],
        ]);
    }

    private function seedSupplierCase(): array
    {
        $mouse = Category::factory()->create(['slug' => 'mouse', 'name' => 'Mouse']);
        Category::factory()->create(['slug' => 'teclados', 'name' => 'Teclados']);
        $edited = Product::factory()->create(['sku' => '1001', 'name' => 'Mouse editado a mano', 'category_id' => $mouse->id,
            'price' => 100, 'stock' => 1, 'stock_24h' => 0, 'is_published' => false, 'short_description' => 'Nota del dueño']);
        $other = Product::factory()->create(['sku' => '9999', 'price' => 50, 'stock' => 4, 'is_published' => true]);
        $archived = Product::factory()->create(['sku' => '2002', 'price' => 5]);
        $archived->delete();

        return [$edited, $other, $archived];
    }

    public function test_supplier_list_preview_changes_nothing(): void
    {
        [$edited] = $this->seedSupplierCase();
        $owner = $this->owner();

        $res = $this->actingAs($owner)->post(route('admin.products.import.preview'), ['file' => $this->supplierFile()])
            ->assertOk()->assertJsonPath('summary.format', 'supplier');
        $summary = $res->json('summary');
        $this->assertSame(2, $summary['created']);
        $this->assertSame(1, $summary['updated']);
        $this->assertSame(1, $summary['price_changes']);
        $this->assertSame(1, $summary['archived']);
        $this->assertSame(1, $summary['errors']);
        $this->assertNotNull($res->json('token'));

        $this->assertEquals(100, (float) $edited->fresh()->price);
        $this->assertDatabaseMissing('products', ['sku' => '1002']);
        $this->assertSame(0, PriceChange::count());
    }

    public function test_supplier_list_apply_updates_adds_and_hides_what_is_missing(): void
    {
        [$edited, $other, $archived] = $this->seedSupplierCase();
        $owner = $this->owner();

        $token = $this->actingAs($owner)->post(route('admin.products.import.preview'), ['file' => $this->supplierFile()])
            ->assertOk()->json('token');
        $this->actingAs($owner)->post(route('admin.products.import.apply'), ['token' => $token])
            ->assertOk()->assertJsonPath('summary.applied', true)->assertJsonPath('summary.created', 2);

        $edited->refresh();
        $this->assertEquals(150.5, (float) $edited->price);
        $this->assertSame(3, $edited->stock);
        $this->assertSame(12, $edited->warranty_months);
        // Lo editado a mano se respeta: nombre, visibilidad y nota.
        $this->assertSame('Mouse editado a mano', $edited->name);
        $this->assertFalse((bool) $edited->is_published);
        $this->assertSame('Nota del dueño', $edited->short_description);
        $this->assertDatabaseHas('price_changes', ['product_id' => $edited->id, 'user_id' => $owner->id]);

        $new = Product::where('sku', '1002')->firstOrFail();
        $this->assertSame('Teclado Redragon Kumara RGB', $new->name);
        $this->assertSame('teclados', $new->category->slug);
        $this->assertSame('Redragon', $new->brand->name);
        $this->assertTrue((bool) $new->is_published);
        $remate = Product::where('sku', '1003')->firstOrFail();
        $this->assertSame('Remate', $remate->short_description);
        $this->assertFalse((bool) $remate->is_published);

        // La lista manda: el que no venía se oculta de la tienda (sin borrarse ni cambiar su precio) y queda marcado.
        $other->refresh();
        $this->assertEquals(50, (float) $other->price);
        $this->assertFalse((bool) $other->is_published);
        $this->assertTrue($other->hidden_by_price_list);
        $this->assertSame(now()->toDateString(), $other->price_list_missing_since->toDateString());
        $this->assertTrue(Product::withTrashed()->find($archived->id)->trashed());
        $this->assertDatabaseMissing('products', ['sku' => '3003']);

        // El archivo se borra al aplicar: el mismo token ya no sirve.
        $this->actingAs($owner)->post(route('admin.products.import.apply'), ['token' => $token])->assertStatus(422);
    }

    public function test_portal_export_round_trip_only_changes_edited_price(): void
    {
        $owner = $this->owner();
        $a = Product::factory()->create(['price' => 1000, 'stock' => 2, 'is_published' => true]);
        $b = Product::factory()->create(['price' => 2000, 'stock' => 5, 'is_published' => true]);

        $download = $this->actingAs($owner)->get(route('admin.products.export'))->assertOk();
        $rows = array_values(Xlsx::read($download->baseResponse->getFile()->getPathname()));
        $header = $rows[0];
        $skuCol = array_search('SKU', $header, true);
        $priceCol = array_search('Precio con IVA', $header, true);
        foreach ($rows as $i => $row) {
            if ($i > 0 && ($row[$skuCol] ?? '') === $a->sku) {
                $rows[$i][$priceCol] = '1,249.90';
            }
            $rows[$i] = array_pad($rows[$i], count($header), '');
        }

        $file = $this->xlsx($rows, 'productos.xlsx');
        $token = $this->actingAs($owner)->post(route('admin.products.import.preview'), ['file' => $file])
            ->assertOk()->assertJsonPath('summary.format', 'portal')
            ->assertJsonPath('summary.updated', 1)->assertJsonPath('summary.unchanged', 1)
            ->assertJsonPath('summary.errors', 0)->json('token');
        $this->actingAs($owner)->post(route('admin.products.import.apply'), ['token' => $token])->assertOk();

        $this->assertEquals(1249.90, (float) $a->fresh()->price);
        $this->assertEquals(2000, (float) $b->fresh()->price);
        $this->assertSame(1, PriceChange::count());
    }

    public function test_portal_format_creates_new_product_and_reports_bad_rows(): void
    {
        $owner = $this->owner();
        Category::factory()->create(['name' => 'Monitores', 'slug' => 'monitores']);

        $file = $this->xlsx([
            ['SKU', 'Producto', 'Categoría', 'Marca', 'Precio con IVA', 'Existencia', 'Publicado'],
            ['NUEVO-1', 'Monitor Gamer 27"', 'Monitores', 'AOC', '$4,599.00', '3', ''],
            ['NUEVO-2', 'Sin categoría válida', 'No existe', '', '100', '1', ''],
            ['NUEVO-3', 'Precio raro', 'Monitores', '', 'mil', '1', ''],
            ['NUEVO-4', 'Publicado raro', 'Monitores', '', '10', '1', 'tal vez'],
        ]);
        $token = $this->actingAs($owner)->post(route('admin.products.import.preview'), ['file' => $file])
            ->assertOk()->assertJsonPath('summary.created', 1)->assertJsonPath('summary.errors', 3)->json('token');
        $this->actingAs($owner)->post(route('admin.products.import.apply'), ['token' => $token])->assertOk();

        $p = Product::where('sku', 'NUEVO-1')->firstOrFail();
        $this->assertEquals(4599, (float) $p->price);
        $this->assertSame('AOC', $p->brand->name);
        $this->assertTrue((bool) $p->is_published);
        $this->assertSame(1, Product::count());
    }

    public function test_new_product_with_missing_category_goes_to_otros_accesorios(): void
    {
        $owner = $this->owner();
        $file = $this->xlsx([
            ['ID', 'PRODUCTO', 'PRECIO', 'CENTRO', '24H'],
            ['5005', 'MOUSE SIN CATEGORIA EN EL PORTAL', '99', '1', '0'],
        ]);
        $token = $this->actingAs($owner)->post(route('admin.products.import.preview'), ['file' => $file])
            ->assertOk()->assertJsonPath('summary.created', 1)->assertJsonPath('summary.errors', 0)
            ->assertJsonPath('summary.notes.0', fn ($n) => str_contains($n, 'Otros accesorios') && str_contains($n, 'mouse (1)'))
            ->json('token');
        $this->actingAs($owner)->post(route('admin.products.import.apply'), ['token' => $token])->assertOk();
        $this->assertSame('otros-accesorios', Product::where('sku', '5005')->firstOrFail()->category->slug);
    }

    /** Revisa y aplica la lista del proveedor; devuelve el resumen aplicado. */
    private function applySupplier(User $owner, array $extra = []): array
    {
        $token = $this->actingAs($owner)->post(route('admin.products.import.preview'), ['file' => $this->supplierFile()] + $extra)
            ->assertOk()->json('token');

        return $this->actingAs($owner)->post(route('admin.products.import.apply'), ['token' => $token])->assertOk()->json('summary');
    }

    public function test_the_list_rules_hides_missing_restores_returning_and_respects_manual_products(): void
    {
        $mouse = Category::factory()->create(['slug' => 'mouse', 'name' => 'Mouse']);
        Category::factory()->create(['slug' => 'teclados', 'name' => 'Teclados']);
        // Estaba oculto por una lista anterior y vuelve a venir: se publica solo.
        $back = Product::factory()->create(['sku' => '1001', 'category_id' => $mouse->id, 'is_published' => false,
            'hidden_by_price_list' => true, 'price_list_missing_since' => now()->subWeek()->toDateString()]);
        // Dado de alta a mano: aunque no venga en la lista, no se toca.
        $manual = Product::factory()->create(['sku' => 'PC-ARMADA-1', 'is_published' => true, 'keep_without_price_list' => true]);
        $gone = Product::factory()->create(['sku' => '7777', 'is_published' => true]);

        $summary = $this->applySupplier($this->owner());
        $this->assertSame(1, $summary['hidden']);
        $this->assertSame(1, $summary['restored']);

        $back->refresh();
        $this->assertTrue((bool) $back->is_published);
        $this->assertFalse($back->hidden_by_price_list);
        $this->assertNull($back->price_list_missing_since);
        $this->assertTrue((bool) $manual->fresh()->is_published);
        $this->assertFalse((bool) $gone->fresh()->is_published);

        // En cotizaciones internas sigue apareciendo, con la fecha para el aviso.
        $this->actingAs($this->owner())->getJson(route('admin.quotes.products', ['q' => '7777']))
            ->assertOk()->assertJsonPath('0.missing_since', now()->format('d/m/Y'));

        // Publicarlo a mano le quita la marca de «oculto por la lista».
        $gone->refresh()->update(['is_published' => true]);
        $this->assertFalse($gone->fresh()->hidden_by_price_list);
    }

    public function test_hiding_can_be_turned_off_and_an_incomplete_list_hides_nothing(): void
    {
        Category::factory()->create(['slug' => 'mouse', 'name' => 'Mouse']);
        Category::factory()->create(['slug' => 'teclados', 'name' => 'Teclados']);
        $gone = Product::factory()->create(['sku' => '7777', 'is_published' => true]);

        $summary = $this->applySupplier($this->owner(), ['hide_missing' => '0']);
        $this->assertFalse($summary['hide_missing']);
        $this->assertTrue((bool) $gone->fresh()->is_published);

        // Catálogo grande y lista chica: parece incompleta, no se oculta nada.
        Product::factory()->count(20)->create(['is_published' => true]);
        $summary = $this->applySupplier($this->owner());
        $this->assertSame(0, $summary['hidden']);
        $this->assertStringContainsString('parece incompleta', implode(' ', $summary['notes']));
        $this->assertTrue((bool) $gone->fresh()->is_published);
    }

    public function test_without_outlet_skips_remates_and_hides_them_everywhere_until_shown_again(): void
    {
        Category::factory()->create(['slug' => 'mouse', 'name' => 'Mouse']);
        Category::factory()->create(['slug' => 'teclados', 'name' => 'Teclados']);
        $openBox = Product::factory()->create(['sku' => 'OB0001', 'is_published' => true]);
        $labeled = Product::factory()->create(['sku' => '4444', 'short_description' => 'Remate', 'is_published' => true]);
        $normal = Product::factory()->create(['sku' => '1002', 'is_published' => true]);
        $ids = [$openBox->id, $labeled->id, $normal->id];

        $summary = $this->applySupplier($this->owner(), ['include_outlet' => '0', 'hide_missing' => '0']);
        $this->assertSame(1, $summary['outlet_skipped']);            // la fila REMATE del Excel no se subió
        $this->assertSame(2, $summary['outlet_hidden']);             // los dos que ya existían dejan de verse
        $this->assertDatabaseMissing('products', ['sku' => '1003']);
        // Se ocultan con el ajuste (tienda, carrito, cotización en línea, asistente), no despublicándolos uno por uno.
        $this->assertFalse(Product::outletVisible());
        $this->assertTrue((bool) $openBox->fresh()->is_published);
        $this->assertSame([$normal->id], Product::outletAllowed()->whereIn('id', $ids)->pluck('id')->all());

        // Con remates otra vez: la fila REMATE se sube y todos vuelven a verse.
        $summary = $this->applySupplier($this->owner(), ['hide_missing' => '0']);
        $this->assertTrue($summary['include_outlet']);
        $this->assertTrue(Product::outletVisible());
        $this->assertDatabaseHas('products', ['sku' => '1003']);
        $this->assertCount(3, Product::outletAllowed()->whereIn('id', $ids)->get());
    }

    public function test_without_outlet_also_applies_to_the_portal_excel(): void
    {
        $owner = $this->owner();
        $openBox = Product::factory()->create(['sku' => 'OB0002', 'price' => 100, 'is_published' => true]);
        // El Excel que descarga el portal, con el precio del remate cambiado.
        $download = $this->actingAs($owner)->get(route('admin.products.export'))->assertOk();
        $rows = array_values(Xlsx::read($download->baseResponse->getFile()->getPathname()));
        $priceCol = array_search('Precio con IVA', $rows[0], true);
        foreach ($rows as $i => $row) {
            $rows[$i] = array_pad($row, count($rows[0]), '');
            if ($i > 0) {
                $rows[$i][$priceCol] = '150';
            }
        }
        $token = $this->actingAs($owner)->post(route('admin.products.import.preview'), ['file' => $this->xlsx($rows, 'productos.xlsx'), 'include_outlet' => '0'])
            ->assertOk()->assertJsonPath('summary.format', 'portal')->json('token');
        $summary = $this->actingAs($owner)->post(route('admin.products.import.apply'), ['token' => $token])->assertOk()->json('summary');

        $this->assertFalse($summary['include_outlet']);              // antes el Excel del portal ignoraba la casilla
        $this->assertSame(1, $summary['outlet_skipped']);
        $this->assertEquals(100, $openBox->fresh()->price);
        $this->assertFalse(Product::outletVisible());
    }

    public function test_original_supplier_file_with_notice_row_and_upc_column(): void
    {
        Category::factory()->create(['slug' => 'mouse', 'name' => 'Mouse']);
        // Archivo tal como lo manda el proveedor: aviso en la fila 1, encabezados (UPC, CENT) en la fila 2.
        $file = $this->xlsx([
            ['LOS PRECIOS ESTÁN SUJETOS A CAMBIO SIN PREVIO AVISO', ' ', '  ', '   ', '13/12/2026'],
            ['UPC', 'PRODUCTO', 'PRECIO', 'CENT', '24H'],
            ['750100200300', 'MOUSE LOGITECH G203 NEGRO', '299', '5', '2'],
        ]);
        $summary = $this->actingAs($this->owner())->post(route('admin.products.import.preview'), ['file' => $file])
            ->assertOk()->json('summary');
        $this->assertSame('supplier', $summary['format']);
        $this->assertSame(1, $summary['rows']);
        $this->assertSame(1, $summary['created']);
        $this->assertSame(0, $summary['errors']);
    }

    public function test_only_the_owner_can_upload(): void
    {
        $seller = User::factory()->create(['role' => 'seller']);
        $this->actingAs($seller)->post(route('admin.products.import.preview'), ['file' => $this->supplierFile()])->assertForbidden();
        $this->actingAs($seller)->post(route('admin.products.import.apply'), ['token' => str_repeat('a', 40)])->assertForbidden();
    }

    public function test_bad_files_get_a_clear_message(): void
    {
        $owner = $this->owner();
        $csv = UploadedFile::fake()->createWithContent('lista.csv', "ID,PRODUCTO\n1,X\n");
        $this->actingAs($owner)->post(route('admin.products.import.preview'), ['file' => $csv])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, '.xlsx'));

        $unknown = $this->xlsx([['Código', 'Descripción'], ['1', 'Algo']]);
        $this->actingAs($owner)->post(route('admin.products.import.preview'), ['file' => $unknown])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'No reconozco'));

        $broken = UploadedFile::fake()->createWithContent('roto.xlsx', 'esto no es un zip');
        $this->actingAs($owner)->post(route('admin.products.import.preview'), ['file' => $broken])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Excel'));
        $this->assertSame([], Storage::disk('local')->files('imports'));
    }

    public function test_supplier_rules_match_lista_precios_py(): void
    {
        $idx = array_flip(SupplierPriceList::HEADERS);
        $row = fn (string $name, string $price = '100', string $centro = '1', string $h24 = '0') => SupplierPriceList::row(['X1', $name, $price, $centro, $h24], $idx);

        // Casos verificados contra herramientas/lista_precios.py (ese script y esta clase deben dar lo mismo).
        $r = $row('CAJA ABIERTA MOTHER AMD A520 ASUS PRIME A520M-K 6M DE GARANTIA');
        $this->assertSame(['Caja abierta', 'tarjetas-madre', 'ASUS', 6], [$r['condition'], $r['category'], $r['brand'], $r['warranty_months']]);
        $this->assertSame('memoria-laptop', $row('RAM KINGSTON FURY IMPACT SODDR4 LAP 8GB')['category']);
        $this->assertSame('almacenamiento-externo-y-usb', $row('CASE ADATA EX500')['category']);
        $this->assertSame('Western Digital', $row('DISCO DURO WESTERN DIGITAL 1TB')['brand']);
        $this->assertSame('TP-Link', $row('ROUTER TPLINK ARCHER C6')['brand']);
        $this->assertSame('Mouse Logitech G502 Hero Negro', $row('MOUSE LOGITECH G502 HERO NEGRO')['name']);
        $this->assertSame(628.15, $row('MOUSE X', '628.155')['price']);
        $this->assertFalse($row('MOUSE X', '100', '0', '0')['published']);
        $this->assertTrue($row('MOUSE X', '100', '0', '2')['published']);
        $this->assertNull($row('MOUSE X', 'abc')['price']);
    }

    public function test_markup_turns_the_file_price_into_cost_plus_profit_and_apply_uses_the_reviewed_markup(): void
    {
        [$edited] = $this->seedSupplierCase();
        $owner = $this->owner();

        $res = $this->actingAs($owner)->post(route('admin.products.import.preview'), ['file' => $this->supplierFile(), 'markup' => '20'])
            ->assertOk();
        $this->assertEquals(20, $res->json('summary.markup'));
        $changed = $res->json('summary.price_examples.0');
        $this->assertEquals(['1001', 150.5, 30.1, 180.6, 100], [$changed['sku'], $changed['base'], $changed['profit'], $changed['new'], $changed['old']]);
        $new = collect($res->json('summary.new_examples'))->firstWhere('sku', '1002');
        $this->assertEquals([499, 99.8, 598.8], [$new['base'], $new['profit'], $new['price']]);
        $this->assertEquals(100, (float) $edited->fresh()->price);

        // Se aplica la ganancia que se revisó, aunque la petición traiga otra.
        $this->actingAs($owner)->post(route('admin.products.import.apply'), ['token' => $res->json('token'), 'markup' => '50'])
            ->assertOk()->assertJsonPath('summary.markup', fn ($v) => (float) $v === 20.0);
        $this->assertEquals(180.6, (float) $edited->fresh()->price);
        $this->assertEquals(598.8, (float) Product::where('sku', '1002')->value('price'));
        $this->assertSame([], Storage::disk('local')->files('imports'));
    }

    public function test_without_markup_prices_stay_as_in_the_file_and_bad_markup_is_rejected(): void
    {
        $this->seedSupplierCase();
        $owner = $this->owner();

        $res = $this->actingAs($owner)->post(route('admin.products.import.preview'), ['file' => $this->supplierFile(), 'markup' => ''])
            ->assertOk()->assertJsonPath('summary.markup', null);
        $this->assertArrayNotHasKey('base', $res->json('summary.price_examples.0'));
        $this->assertEquals(150.5, $res->json('summary.price_examples.0.new'));

        $this->actingAs($owner)->postJson(route('admin.products.import.preview'), ['file' => $this->supplierFile(), 'markup' => '-5'])
            ->assertUnprocessable()->assertJsonValidationErrors('markup');
    }
}
