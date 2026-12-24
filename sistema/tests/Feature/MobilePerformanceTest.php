<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Support\Branding;
use App\Support\ImageVariants;
use App\Support\WebpImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MobilePerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        WebpImage::$webp = null;
        parent::tearDown();
    }

    public function test_upload_and_download_create_webp_variants_with_correct_dimensions_and_alpha(): void
    {
        Storage::fake('uploads');
        $image = UploadedFile::fake()->image('foto.png', 1200, 600);
        $paths = [WebpImage::store($image, 'products'), WebpImage::storeContent($image->getContent(), 'products')];
        foreach ($paths as $path) {
            foreach ([400 => 200, 800 => 400] as $width => $height) {
                $variant = ImageVariants::path($path, $width);
                Storage::disk('uploads')->assertExists($variant);
                $this->assertSame([$width, $height, IMAGETYPE_WEBP], array_slice(getimagesize(Storage::disk('uploads')->path($variant)), 0, 3));
            }
        }
        $transparent = imagecreatetruecolor(1000, 1000);
        imagealphablending($transparent, false);
        imagesavealpha($transparent, true);
        imagefill($transparent, 0, 0, imagecolorallocatealpha($transparent, 255, 0, 0, 127));
        ob_start();
        imagepng($transparent);
        $path = WebpImage::storeContent(ob_get_clean(), 'products');
        imagedestroy($transparent);
        $result = imagecreatefromwebp(Storage::disk('uploads')->path(ImageVariants::path($path, 400)));
        $this->assertGreaterThan(120, (imagecolorat($result, 0, 0) >> 24) & 0x7F);
        imagedestroy($result);
    }

    public function test_small_images_are_not_upscaled_and_without_webp_the_original_still_works(): void
    {
        Storage::fake('uploads');
        $file = UploadedFile::fake()->image('chica.jpg', 100, 50);
        $path = WebpImage::store($file, 'products');
        $srcset = ImageVariants::srcset(Storage::disk('uploads')->url($path));
        $this->assertStringContainsString('100w', $srcset);
        $this->assertStringNotContainsString('400w,', $srcset);
        $this->assertSame([100, 50], array_slice(getimagesize(Storage::disk('uploads')->path(ImageVariants::path($path, 400))), 0, 2));
        WebpImage::$webp = false;
        $fallback = WebpImage::store($file, 'products');
        Storage::disk('uploads')->assertExists($fallback);
        $this->assertSame('', ImageVariants::srcset(Storage::disk('uploads')->url($fallback)));
    }

    public function test_cards_and_gallery_publish_available_sources_and_prioritize_only_the_first_photo(): void
    {
        Storage::fake('uploads');
        $path = WebpImage::store(UploadedFile::fake()->image('foto.jpg', 1200, 900), 'products');
        $product = Product::factory()->create(['is_published' => true, 'stock' => 2]);
        $product->images()->createMany([['path' => $path, 'sort' => 0], ['path' => 'products/missing.webp', 'sort' => 1]]);
        $this->get(route('shop.category', $product->category))->assertOk()
            ->assertSee('srcset=', false)->assertSee('.400w.webp 400w', false)->assertSee('sizes=', false);
        $response = $this->get(route('shop.product', $product))->assertOk();
        $doc = new \DOMDocument;
        @$doc->loadHTML($response->getContent());
        $xpath = new \DOMXPath($doc);
        $main = $xpath->query('//div[@data-gallery-stage]//img')->item(0);
        $this->assertSame('high', $main->getAttribute('fetchpriority'));
        $this->assertFalse($main->hasAttribute('loading'));
        $other = $xpath->query('//div[@data-gallery-stage]//img')->item(1);
        $this->assertSame('lazy', $other->getAttribute('loading'));
        $this->assertFalse($other->hasAttribute('srcset'));
        $this->assertStringEndsWith('/uploads/products/missing.webp', $other->getAttribute('src'));
        Storage::disk('uploads')->delete(ImageVariants::path($path, 800));
        $srcset = ImageVariants::srcset(Storage::disk('uploads')->url($path));
        $this->assertStringNotContainsString('800w.webp', $srcset);
        $this->assertStringContainsString('1200w', $srcset);
        ImageVariants::delete($path);
        $this->assertSame('', ImageVariants::srcset(Storage::disk('uploads')->url($path)));
    }

    public function test_command_is_bounded_idempotent_and_does_not_update_catalog_rows(): void
    {
        Storage::fake('uploads');
        $products = Product::factory()->count(2)->create();
        foreach ($products as $i => $product) {
            $path = 'products/'.$i.'.jpg';
            Storage::disk('uploads')->put($path, UploadedFile::fake()->image('foto.jpg', 1000, 500)->getContent());
            $product->images()->create(['path' => $path]);
        }
        $updatedAt = $products->first()->fresh()->updated_at;
        $this->artisan('imagenes:variantes --limit=1')->expectsOutput('Originales procesados: 1; con variantes: 1.')->assertSuccessful();
        Storage::disk('uploads')->assertExists('products/0.jpg.400w.webp');
        Storage::disk('uploads')->assertMissing('products/1.jpg.400w.webp');
        $this->artisan('imagenes:variantes --limit=1')->assertSuccessful();
        $this->artisan('imagenes:variantes --limit=1')->expectsOutput('Originales procesados: 0; con variantes: 0.')->assertSuccessful();
        $this->assertEquals($updatedAt, $products->first()->fresh()->updated_at);
        $this->artisan('imagenes:variantes --limit=0')->assertFailed();
    }

    public function test_header_uses_sizes_at_most_twice_the_displayed_logo(): void
    {
        Storage::fake('uploads');
        Branding::replace('site', UploadedFile::fake()->image('logo.png', 1600, 600));
        foreach ([88, 120] as $height) {
            $path = setting('logo_site').'.header-'.$height.'.png';
            $size = getimagesize(Storage::disk('uploads')->path($path));
            $this->assertLessThanOrEqual($height, $size[1]);
            $this->get('/contacto')->assertOk()->assertSee(basename($path), false);
        }
    }

    public function test_site_errors_keep_their_status_spanish_design_and_noindex(): void
    {
        config(['app.debug' => false]);
        $this->get('/r38-direccion-inexistente')->assertNotFound()
            ->assertSee('<title>Página no encontrada | Tech Computer</title>', false)
            ->assertSee('noindex,follow')->assertSee('class="site-header"', false)
            ->assertSee('id="error-search"', false)
            ->assertSee('href="/tienda/pcs-armadas"', false)
            ->assertDontSee('Not Found');
        foreach ([500, 503] as $status) {
            Route::get('/r38-error-'.$status, fn () => abort($status, 'INTERNAL_SECRET'));
            $this->get('/r38-error-'.$status)->assertStatus($status)->assertSee('noindex,nofollow')
                ->assertSee('Tech Computer')->assertDontSee('INTERNAL_SECRET');
        }
        $this->getJson('/r38-direccion-inexistente')->assertNotFound()->assertHeader('Content-Type', 'application/json');
    }

    public function test_home_still_mounts_the_particle_emblem_with_a_static_poster(): void
    {
        $this->get('/')->assertOk()->assertSee('<canvas id="scene"', false)
            ->assertSee('emblem-poster-390.webp')->assertSee('emblem-poster-1440.webp');
        $this->get('/arma-tu-pc')->assertOk()->assertSee('#build-lab { min-height:', false);
    }

    public function test_static_cache_rules_are_scoped_to_assets_and_compression_is_optional(): void
    {
        $htaccess = file_get_contents(public_path('.htaccess'));
        $this->assertStringContainsString('SetEnvIf Request_URI "^/build/" hashed_asset', $htaccess);
        $this->assertStringContainsString('max-age=31536000, immutable" env=hashed_asset', $htaccess);
        $this->assertStringContainsString('max-age=2592000" env=uploaded_asset', $htaccess);
        $this->assertStringContainsString('<IfModule mod_deflate.c>', $htaccess);
        $this->assertStringNotContainsString('text/html', $htaccess);
    }
}
