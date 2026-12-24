<?php

namespace Tests\Feature;

use App\Models\Build;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://techcomputer.com.mx']);
    }

    public function test_www_redirects_directly_to_https_preserving_path_and_query(): void
    {
        $this->app['env'] = 'production';
        foreach (['http', 'https'] as $scheme) {
            $this->get($scheme.'://www.techcomputer.com.mx/tienda/componentes?page=2&utm_source=prueba%20seo')
                ->assertStatus(301)->assertRedirect('https://techcomputer.com.mx/tienda/componentes?page=2&utm_source=prueba%20seo');
        }
        config(['app.url' => 'https://www.techcomputer.com.mx']);
        $this->get('https://www.techcomputer.com.mx/ruta-inexistente')->assertNotFound();
    }

    public function test_www_redirect_is_disabled_outside_production(): void
    {
        $this->get('https://www.techcomputer.com.mx/ruta-inexistente')->assertNotFound();
    }

    public function test_page_two_has_its_own_canonical_title_and_different_products(): void
    {
        $category = Category::factory()->create(['is_visible' => true]);
        Product::factory()->count(25)->create(['category_id' => $category->id, 'is_published' => true]);
        $first = $this->get('/tienda/'.$category->slug)->assertOk()->viewData('products');
        $response = $this->get('https://www.techcomputer.com.mx/tienda/'.$category->slug.'?page=2&orden=nombre&utm_source=prueba&modo=rgb');
        $response->assertOk()->assertSee('<link rel="canonical" href="https://techcomputer.com.mx/tienda/'.$category->slug.'?page=2"', false)
            ->assertSee('Página 2')->assertSee('property="og:url" content="https://techcomputer.com.mx/tienda/'.$category->slug.'?page=2"', false)
            ->assertDontSee('noindex');
        // El orden de ambas páginas debe coincidir para comparar la serie.
        $second = $this->get('/tienda/'.$category->slug.'?page=2')->viewData('products');
        $this->assertEmpty(array_intersect($first->modelKeys(), $second->modelKeys()));
    }

    public function test_invalid_and_out_of_range_pages_are_real_404s(): void
    {
        $category = Category::factory()->create(['is_visible' => true]);
        foreach (['2', '99999', '0', '-1', 'abc', '1.5', '', '999999999999999999999999'] as $page) {
            $this->get('/tienda/'.$category->slug.'?page='.$page)->assertNotFound();
        }
        $this->get('/buscar?q=ninguno&page=2')->assertNotFound();
    }

    public function test_filters_and_empty_categories_are_noindex_follow(): void
    {
        $category = Category::factory()->create(['is_visible' => true]);
        Product::factory()->create(['category_id' => $category->id, 'is_published' => true, 'stock' => 1, 'price' => 100]);
        foreach (['marca=desconocida', 'min=1', 'max=9999', 'inmediata=1', 'manana=1', 'sub=otro', 'marca=otra&min=999999&inmediata=1'] as $query) {
            $this->get('/tienda/'.$category->slug.'?'.$query)->assertOk()->assertSee('content="noindex,follow"', false);
        }
        $empty = Category::factory()->create(['is_visible' => true]);
        $this->get('/tienda/'.$empty->slug)->assertOk()->assertSee('content="noindex,follow"', false)->assertSee('Prueba otros filtros');
        $this->get('/buscar')->assertOk()->assertSee('content="noindex"', false);
        $this->get('/buscar?q=nada')->assertOk()->assertSee('content="noindex"', false);
    }

    public function test_sort_and_campaign_parameters_are_removed_from_canonical(): void
    {
        $category = Category::factory()->create(['is_visible' => true]);
        $this->get('/tienda/'.$category->slug.'?orden=precio&vista=lista&utm_source=correo&modo=rgb')
            ->assertOk()->assertSee('<link rel="canonical" href="https://techcomputer.com.mx/tienda/'.$category->slug.'"', false);
    }

    public function test_robots_is_dynamic_and_advertises_absolute_sitemap_without_blocking_rendering(): void
    {
        $this->assertFileDoesNotExist(base_path('public/robots.txt'));
        $this->get('https://www.techcomputer.com.mx/robots.txt')->assertOk()
            ->assertSee('Sitemap: https://techcomputer.com.mx/sitemap.xml')
            ->assertSee('Disallow: /admin')->assertDontSee('Disallow: /build')->assertDontSee('Disallow: /uploads')
            ->assertDontSee('Disallow: /buscar');
    }

    public function test_sitemap_and_product_schema_use_app_host_and_exclude_hidden_or_empty_categories(): void
    {
        $visible = Product::factory()->create(['is_published' => true]);
        $hiddenCategory = Category::factory()->create(['is_visible' => false]);
        $hidden = Product::factory()->create(['is_published' => true, 'category_id' => $hiddenCategory->id]);
        $empty = Category::factory()->create(['is_visible' => true]);
        $this->get('/producto/'.$hidden->slug)->assertNotFound();
        $this->get('https://www.techcomputer.com.mx/producto/'.$visible->slug)->assertOk()
            ->assertSee('"url":"https://techcomputer.com.mx/producto/'.$visible->slug.'"', false);
        $xml = $this->get('https://www.techcomputer.com.mx/sitemap.xml')->assertOk()
            ->assertSee('https://techcomputer.com.mx/producto/'.$visible->slug)
            ->assertDontSee('/producto/'.$hidden->slug)->assertDontSee('/tienda/'.$hiddenCategory->slug)
            ->assertDontSee('/tienda/'.$empty->slug)->assertDontSee('www.techcomputer.com.mx')->getContent();
        preg_match_all('~<url><loc>.*?</url>~s', $xml, $entries);
        foreach ($entries[0] as $entry) {
            $this->assertStringContainsString('<lastmod>', $entry);
        }
    }

    public function test_image_and_build_part_changes_update_lastmod_sources(): void
    {
        $this->travelTo(now()->subDays(2));
        $product = Product::factory()->create(['is_published' => true]);
        $build = Build::create(['name' => 'Equipo SEO', 'slug' => 'equipo-seo', 'is_published' => true]);
        $before = $product->updated_at;
        $this->travelBack();
        $product->images()->create(['path' => 'seo.jpg', 'sort' => 0]);
        $this->assertTrue($product->fresh()->updated_at->greaterThan($before));
        $build->syncParts(['cpu' => $product->id]);
        $this->assertTrue($build->fresh()->updated_at->greaterThan($before));
        $this->get('/sitemap.xml')->assertOk()->assertSee('https://techcomputer.com.mx/equipos/equipo-seo');
    }
}
