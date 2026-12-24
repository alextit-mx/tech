<?php

namespace Tests\Feature;

use App\Models\Build;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Support\PcGamerCatalog;
use App\Support\Seo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PcGamerTest extends TestCase
{
    use RefreshDatabase;

    private function pc(array $attributes = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'pcs-armadas'], ['name' => 'PCs armadas', 'is_visible' => true]);

        return Product::factory()->create([
            'category_id' => $category->id, 'name' => 'PC Gamer Ryzen 5 8500G 32GB M.2 1TB',
            'price' => 15000, 'price_mode' => 'show', 'is_published' => true, 'stock' => 2, 'stock_24h' => 0,
            ...$attributes,
        ]);
    }

    private function build(Product $part, array $attributes = []): Build
    {
        $build = Build::create(['name' => 'Gamer visible', 'slug' => 'gamer-visible', 'use' => 'gaming1080', 'is_published' => true, ...$attributes]);
        $build->syncParts(['cpu' => $part->id]);

        return $build;
    }

    private function graph(string $html): array
    {
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $match);

        return collect(json_decode($match[1], true, 512, JSON_THROW_ON_ERROR)['@graph'])->keyBy('@type')->all();
    }

    public function test_public_page_has_metadata_breadcrumbs_and_navigation_links(): void
    {
        $html = $this->get('/pc-gamer?utm_source=campaign')->assertOk()
            ->assertSee('<h1 id="gamer-title">PC Gamer armadas y a tu medida</h1>', false)
            ->assertSee('<link rel="canonical" href="'.Seo::url('/pc-gamer').'"', false)
            ->assertSee('<meta name="robots" content="index,follow"', false)
            ->assertSee('/fonts/pc-gamer/chakra-petch-700.woff2')->assertDontSee('fonts.googleapis.com')
            ->assertSee('<meta property="og:url" content="'.Seo::url('/pc-gamer').'"', false)
            ->assertSee('envío a todo México')->assertSee('Plaza de la Tecnología, CDMX')->getContent();
        preg_match('~<title>(.*?)</title>~s', $html, $title);
        preg_match('~<meta name="description" content="(.*?)"~s', $html, $description);
        $this->assertLessThanOrEqual(60, mb_strlen(html_entity_decode($title[1])));
        $this->assertLessThanOrEqual(155, mb_strlen(html_entity_decode($description[1])));
        preg_match('~<header class="site-header">(.*?)</header>~s', $html, $header);
        preg_match('~<footer class="site-footer">(.*?)</footer>~s', $html, $footer);
        $this->assertMatchesRegularExpression('~href="/pc-gamer"\s+aria-current="page"\s*>PC Gamer</a>~', $header[1]);
        $this->assertStringContainsString('href="/pc-gamer">PC Gamer</a>', $footer[1]);
        $this->get('/')->assertOk()->assertSee('Conoce nuestras PC gamer');
        $this->get('/arma-tu-pc')->assertOk()->assertSee('PC gamer armadas y a tu medida');
    }

    public function test_hero_preloads_the_same_responsive_avif_as_its_decorative_picture(): void
    {
        $html = $this->get('/pc-gamer')->assertOk()->getContent();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($document);
        $preload = $xpath->query('//link[@rel="preload" and @as="image"]')->item(0);
        $picture = $xpath->query('//picture[@class="gamer-hero-picture"]')->item(0);
        $this->assertNotNull($preload);
        $this->assertNotNull($picture);
        $this->assertSame('image/avif', $preload->getAttribute('type'));
        $this->assertSame('high', $preload->getAttribute('fetchpriority'));
        foreach (['avif', 'webp'] as $format) {
            $source = $xpath->query('source[@type="image/'.$format.'"]', $picture)->item(0);
            $this->assertNotNull($source);
            foreach ([768, 1280, 1920, 2560] as $width) {
                $this->assertStringContainsString("pc-gamer-hero-{$width}.{$format} {$width}w", $source->getAttribute('srcset'));
                $this->assertFileExists(public_path("img/pc-gamer-hero-{$width}.{$format}"));
            }
            $this->assertSame($preload->getAttribute('imagesizes'), $source->getAttribute('sizes'));
            if ($format === 'avif') {
                $this->assertSame($preload->getAttribute('imagesrcset'), $source->getAttribute('srcset'));
            }
        }
        $image = $xpath->query('img', $picture)->item(0);
        $this->assertSame('', $image->getAttribute('alt'));
        $this->assertSame('high', $image->getAttribute('fetchpriority'));
        $this->assertSame('2061', $image->getAttribute('width'));
        $this->assertSame('763', $image->getAttribute('height'));
        $this->assertStringNotContainsString('pc-gamer-hero.png', $html);
        $this->assertFileDoesNotExist(public_path('img/pc-gamer-hero.png'));
    }

    public function test_schema_matches_visible_prices_images_stock_and_questions(): void
    {
        $pc = $this->pc(['name' => 'PC Gamer RTX 5060 32GB NV3 1TB Ryzen 5 5500X 3D']);
        $pc->images()->create(['path' => 'products/gamer.webp', 'sort' => 0]);
        $this->pc(['name' => 'PC mañana', 'stock' => 0, 'stock_24h' => 3, 'price' => 19000]);
        $this->pc(['name' => 'PC sobre pedido', 'stock' => 0, 'price' => 21000]);
        $this->pc(['name' => 'PC cotizable', 'price_mode' => 'quote', 'price' => 99999]);
        $html = $this->get('/pc-gamer')->assertOk()->assertSee('Ryzen 5 5500X 3D')->assertSee('RTX 5060')->assertSee('32GB')->assertSee('1TB')
            ->assertDontSee('99,999')->getContent();
        $graph = $this->graph($html);
        $this->assertSame(['CollectionPage', 'BreadcrumbList', 'FAQPage'], array_keys($graph));
        $list = $graph['CollectionPage']['mainEntity'];
        $this->assertSame('ItemList', $list['@type']);
        $this->assertSame(4, $list['numberOfItems']);
        $products = collect($list['itemListElement'])->pluck('item')->keyBy('name');
        $this->assertSame(Seo::url('/uploads/products/gamer.webp'), $products[$pc->name]['image']);
        $this->assertSame('15000.00', $products[$pc->name]['offers']['price']);
        $this->assertSame('MXN', $products[$pc->name]['offers']['priceCurrency']);
        $this->assertSame('https://schema.org/InStock', $products[$pc->name]['offers']['availability']);
        $this->assertSame('https://schema.org/BackOrder', $products['PC mañana']['offers']['availability']);
        $this->assertSame('https://schema.org/OutOfStock', $products['PC sobre pedido']['offers']['availability']);
        $this->assertArrayNotHasKey('offers', $products['PC cotizable']);
        $this->assertCount(2, $graph['BreadcrumbList']['itemListElement']);
        $this->assertCount(6, $graph['FAQPage']['mainEntity']);
        foreach ($graph['FAQPage']['mainEntity'] as $question) {
            $this->assertStringContainsString(e($question['name']), $html);
            $this->assertStringContainsString(e($question['acceptedAnswer']['text']), $html);
        }
        $this->get('/producto/'.$pc->slug)->assertOk()->assertSee('Más PC gamer');
    }

    public function test_hidden_deleted_and_empty_builds_do_not_leak_into_page_budgets_or_sitemap(): void
    {
        $visible = $this->pc(['name' => 'PC pública', 'price' => 12345]);
        $this->pc(['name' => 'PC secreta', 'price' => 500, 'is_published' => false]);
        $deleted = $this->pc(['name' => 'PC borrada', 'price' => 600]);
        $deleted->delete();
        $hiddenCategory = Category::factory()->create(['is_visible' => false]);
        $hidden = Product::factory()->create(['name' => 'Pieza privada', 'is_published' => true, 'category_id' => $hiddenCategory->id, 'price' => 1]);
        $bad = $this->build($hidden, ['name' => 'Equipo privado', 'slug' => 'private-build']);
        $draft = $this->build($visible, ['name' => 'Borrador secreto', 'slug' => 'draft-build', 'is_published' => false]);
        Build::create(['name' => 'Vacío secreto', 'slug' => 'empty-build', 'use' => 'gaming1080', 'is_published' => true]);
        $this->assertSame(['PC pública'], PcGamerCatalog::items()->pluck('name')->all());
        $budgets = PcGamerCatalog::budgets(PcGamerCatalog::items());
        $this->assertCount(1, $budgets);
        $this->assertEquals(12345, $budgets[0]['min']);
        $this->assertEquals(12345, $budgets[0]['max']);
        $this->assertSame(Seo::url('/tienda/pcs-armadas').'?min=12345.00&max=12345.00', $budgets[0]['url']);
        $this->get('/pc-gamer')->assertOk()->assertSee('PC pública')->assertDontSee('PC secreta')->assertDontSee('PC borrada')
            ->assertDontSee('Equipo privado')->assertDontSee('Pieza privada')->assertDontSee('Borrador secreto')->assertDontSee('Vacío secreto');
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/equipos/'.$bad->slug)->assertDontSee('/equipos/'.$draft->slug);
        $this->get('/equipos/'.$bad->slug)->assertNotFound();
    }

    public function test_build_component_updates_and_quantity_are_reflected_without_exposing_costs(): void
    {
        $part = Product::factory()->create(['is_published' => true, 'price_mode' => 'show', 'price' => 1500.25, 'cost' => 876.54, 'stock' => 0, 'stock_24h' => 2]);
        $build = $this->build($part);
        $build->products()->updateExistingPivot($part->id, ['quantity' => 2]);
        $item = PcGamerCatalog::items()->first();
        $this->assertSame(3000.5, $item['price']);
        $this->assertSame('low', $item['level']);
        $this->assertSame('#presupuesto-0', PcGamerCatalog::budgets(PcGamerCatalog::items())->first()['url']);
        $this->get('/pc-gamer')->assertOk()->assertDontSee('876.54')->assertDontSee('876,54');
        $part->update(['price' => 1700]);
        $this->assertSame(3400.0, PcGamerCatalog::items()->first()['price']);
        $this->get('/equipos/'.$build->slug)->assertOk()->assertSee('Más PC gamer');
        $part->delete();
        $this->assertCount(0, PcGamerCatalog::items());
    }

    public function test_eight_item_limit_and_lastmod_use_only_the_selected_equipment(): void
    {
        $this->travelTo(now()->subDays(2));
        for ($i = 0; $i < 9; $i++) {
            $pcs[] = $this->pc(['name' => 'Equipo '.$i, 'price' => 10000 + $i * 1000]);
        }
        $selectedDate = now()->toAtomString();
        $this->travelBack();
        $pcs[8]->update(['price' => 90000]);
        $this->assertCount(8, PcGamerCatalog::items());
        $this->get('/pc-gamer')->assertOk()->assertDontSee('Equipo 8')->assertDontSee('90,000');
        $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
        $entry = null;
        foreach ($xml->url as $url) {
            if ((string) $url->loc === Seo::url('/pc-gamer')) {
                $entry = $url;
            }
        }
        $this->assertNotNull($entry);
        $this->assertSame($selectedDate, (string) $entry->lastmod);
    }

    public function test_empty_catalog_and_quote_only_catalog_do_not_invent_ranges(): void
    {
        $this->get('/pc-gamer')->assertOk()->assertSee('Por ahora no hay equipos publicados')->assertDontSee('PC gamer por presupuesto');
        $this->pc(['price_mode' => 'quote', 'price' => 123456]);
        $this->get('/pc-gamer')->assertOk()->assertSee('Precio por cotización')->assertDontSee('PC gamer por presupuesto')->assertDontSee('123,456');
        $this->get('/sitemap.xml')->assertOk()->assertSee(Seo::url('/pc-gamer'));
    }

    public function test_resolution_cards_only_link_to_published_equipment(): void
    {
        $part = Product::factory()->create(['is_published' => true]);
        $first = $this->build($part, ['slug' => 'gamer-1080p', 'is_published' => false]);
        $second = $this->build($part, ['slug' => 'gamer-1440p', 'is_published' => false]);
        $this->get('/pc-gamer')->assertOk()->assertSee('href="/arma-tu-pc?uso=gaming1080"', false)
            ->assertSee('href="/arma-tu-pc?uso=gaming1440"', false)->assertDontSee('href="/equipos/gamer-1080p"', false);
        $first->update(['is_published' => true]);
        $second->update(['is_published' => true]);
        $this->get('/pc-gamer')->assertOk()->assertSee('href="/equipos/gamer-1080p"', false)
            ->assertSee('href="/equipos/gamer-1440p"', false);
    }

    public function test_builds_and_products_share_the_eight_item_limit(): void
    {
        $part = Product::factory()->create(['is_published' => true, 'price' => 1000, 'price_mode' => 'show']);
        for ($i = 0; $i < 9; $i++) {
            $this->build($part, ['name' => 'Build '.$i, 'slug' => 'build-'.$i]);
        }
        $this->pc(['name' => 'PC fuera del límite']);
        $this->assertCount(8, PcGamerCatalog::items());
        $this->get('/pc-gamer')->assertOk()->assertDontSee('Build 8')->assertDontSee('PC fuera del límite');
    }

    public function test_pc_children_follow_category_visibility_and_memory_is_not_gpu_vram(): void
    {
        $parent = $this->pc()->category;
        $visible = Category::factory()->create(['parent_id' => $parent->id, 'is_visible' => true]);
        $hidden = Category::factory()->create(['parent_id' => $parent->id, 'is_visible' => false]);
        $this->pc(['category_id' => $hidden->id, 'name' => 'PC hija oculta', 'price' => 100]);
        $this->pc(['category_id' => $visible->id, 'name' => 'PC Gamer Core i5-14400F RTX4060 8GB 32GB DDR5 SSD 512GB']);
        $items = PcGamerCatalog::items();
        $this->assertCount(2, $items);
        $highlights = collect($items->last()['highlights'])->pluck('value', 'label');
        $this->assertSame('32GB', $highlights['RAM']);
        $this->assertSame('SSD 512GB', $highlights['Almacenamiento']);
        $this->get('/pc-gamer')->assertOk()->assertDontSee('PC hija oculta');
    }

    public function test_contact_details_use_the_site_settings(): void
    {
        Setting::updateOrCreate(['key' => 'address'], ['value' => 'Dirección de prueba 64, CDMX']);
        Setting::updateOrCreate(['key' => 'whatsapp'], ['value' => '525512345678']);
        $this->get('/pc-gamer')->assertOk()->assertSee('Dirección de prueba 64, CDMX')->assertSee('tel:+525512345678', false)
            ->assertSee('https://wa.me/525512345678', false)->assertSee(rawurlencode('Plaza de la Tecnología Dirección de prueba 64, CDMX'), false);
    }
}
