<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Publicidad: ventana al entrar, franja antes del pie, ubicaciones, orden y conteo de vistas y clics. */
class SiteAdsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    public function test_seller_creates_a_popup_and_moves_it_before_the_footer(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'seller']))->post('/admin/banners', [
            'placement' => 'popup', 'pages' => 'all', 'image' => UploadedFile::fake()->image('promo.jpg', 1200, 1200),
            'alt' => 'Laptops en oferta', 'link' => '/tienda/laptops', 'is_active' => true,
            'delay_seconds' => 3, 'duration_seconds' => 8, 'frequency' => 'session',
        ])->assertRedirect();

        $ad = Banner::sole();
        $this->assertSame(['popup', 3, 8, 'session'], [$ad->placement, $ad->delay_seconds, $ad->duration_seconds, $ad->frequency]);
        $this->get('/contacto')->assertOk()
            ->assertSee('data-ad-pop hidden', false)
            ->assertSee('data-ad-id="'.$ad->id.'" data-delay="3" data-duration="8" data-frequency="session"', false)
            ->assertDontSee('data-ad-strip', false);

        $this->post("/admin/banners/{$ad->id}", ['alt' => $ad->alt, 'placement' => 'footer'])->assertRedirect();
        $this->get('/contacto')->assertOk()->assertDontSee('data-ad-pop', false)
            ->assertSeeInOrder(['data-ad-strip', 'Laptops en oferta', '<footer class="site-footer">'], false);

        $this->postJson('/admin/banners', ['placement' => 'lateral', 'alt' => 'x', 'image' => UploadedFile::fake()->image('a.jpg')])
            ->assertUnprocessable()->assertJsonValidationErrors('placement');
    }

    public function test_ads_respect_pages_dates_and_stay_out_of_the_checkout(): void
    {
        Banner::create(['placement' => 'footer', 'pages' => 'shop', 'image' => 'banners/shop.webp', 'alt' => 'Solo tienda', 'is_active' => true]);
        Banner::create(['placement' => 'footer', 'pages' => 'all', 'image' => 'banners/old.webp', 'alt' => 'Vencida', 'is_active' => true, 'ends_at' => now()->subDay()]);
        Banner::create(['placement' => 'popup', 'pages' => 'home', 'image' => 'banners/home.webp', 'alt' => 'Solo portada', 'is_active' => true]);

        $this->get('/tienda')->assertOk()->assertSee('Solo tienda')->assertDontSee('Vencida')->assertDontSee('data-ad-pop', false);
        $this->get('/contacto')->assertOk()->assertDontSee('Solo tienda')->assertDontSee('Solo portada');
        $this->get('/')->assertOk()->assertSee('data-ad-pop', false);
        $this->get('/carrito')->assertOk()->assertDontSee('data-ad-strip', false)->assertDontSee('data-ad-pop', false);
    }

    public function test_external_links_are_sponsored_and_the_carousel_only_shows_its_own_ads(): void
    {
        Banner::create(['placement' => 'footer', 'image' => 'banners/ext.webp', 'alt' => 'Marca aliada', 'link' => 'https://marca.example.com/promo', 'is_active' => true]);
        Banner::create(['placement' => 'carousel', 'image' => 'banners/car.webp', 'alt' => 'Carrusel', 'link' => '/tienda', 'is_active' => true]);

        $this->get('/tienda')->assertOk()
            ->assertSeeInOrder(['href="https://marca.example.com/promo"', 'rel="sponsored noopener" target="_blank"'], false)
            ->assertSee('data-banners', false);
        $this->get('/contacto')->assertOk()->assertDontSee('data-banners', false);
    }

    public function test_views_and_clicks_are_counted_but_bots_are_ignored(): void
    {
        $ad = Banner::create(['placement' => 'popup', 'image' => 'banners/p.webp', 'alt' => 'Promo', 'is_active' => true]);

        $this->post("/publicidad/{$ad->id}/evento", ['tipo' => 'vista'])->assertNoContent();
        $this->post("/publicidad/{$ad->id}/evento", ['tipo' => 'clic'])->assertNoContent();
        $this->post("/publicidad/{$ad->id}/evento", ['tipo' => 'otro'])->assertNoContent();
        $this->withHeader('User-Agent', 'Googlebot/2.1')->post("/publicidad/{$ad->id}/evento", ['tipo' => 'vista'])->assertNoContent();

        $this->assertSame([1, 1], [$ad->fresh()->views, $ad->fresh()->clicks]);
    }

    public function test_video_is_uploaded_shown_over_the_image_and_can_be_removed(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'seller']))->post('/admin/banners', [
            'placement' => 'popup', 'image' => UploadedFile::fake()->image('portada.jpg', 1600, 680),
            'video' => UploadedFile::fake()->create('promo.mp4', 2048, 'video/mp4'),
            'alt' => 'Grizzly en video', 'is_active' => true,
        ])->assertRedirect();

        $ad = Banner::sole();
        $this->assertStringEndsWith('.mp4', $ad->video);
        Storage::disk('uploads')->assertExists($ad->video);
        $this->get('/contacto')->assertOk()
            ->assertSee('data-src="'.$ad->video_url.'" data-type="video/mp4" muted loop playsinline preload="none"', false)
            ->assertSee('alt="Grizzly en video"', false)
            // Sonido: botón fuera del enlace, oculto hasta que el navegador confirme que el video trae audio.
            ->assertSee('data-ad-video-sound aria-pressed="false" hidden', false);

        $this->postJson("/admin/banners/{$ad->id}", ['alt' => $ad->alt, 'video' => UploadedFile::fake()->create('x.avi', 10, 'video/x-msvideo')])
            ->assertUnprocessable()->assertJsonValidationErrors('video');
        $this->postJson("/admin/banners/{$ad->id}", ['alt' => $ad->alt, 'video' => UploadedFile::fake()->create('big.mp4', 21000, 'video/mp4')])
            ->assertUnprocessable()->assertJsonValidationErrors('video');

        $this->post("/admin/banners/{$ad->id}", ['alt' => $ad->alt, 'remove_video' => true])->assertRedirect();
        Storage::disk('uploads')->assertMissing($ad->video);
        $this->assertNull($ad->fresh()->video);
        $this->get('/contacto')->assertOk()->assertDontSee('data-ad-video', false);
    }

    public function test_an_ad_can_be_only_video_but_never_empty(): void
    {
        $seller = User::factory()->create(['role' => 'seller']);
        $this->actingAs($seller)->postJson('/admin/banners', ['placement' => 'popup', 'alt' => 'Nada'])
            ->assertUnprocessable()->assertJsonPath('errors.image.0', 'Sube una imagen o un video.');

        $this->post('/admin/banners', [
            'placement' => 'footer', 'video' => UploadedFile::fake()->create('solo.mp4', 1024, 'video/mp4'),
            'alt' => 'Solo video', 'is_active' => true,
        ])->assertRedirect();
        $ad = Banner::sole();
        $this->assertNull($ad->image);
        $this->assertNull($ad->image_url);
        $this->get('/contacto')->assertOk()
            ->assertSee('class="ad-video is-solo"', false)->assertSee('aria-label="Solo video"', false)
            ->assertDontSee('<img src="" alt="Solo video"', false);
        $this->get('/admin/banners')->assertOk();

        // Sin imagen, quitar el video lo dejaría vacío: no se permite.
        $this->postJson("/admin/banners/{$ad->id}", ['alt' => $ad->alt, 'remove_video' => true])
            ->assertUnprocessable()->assertJsonPath('errors.image.0', 'El anuncio necesita una imagen o un video.');
        Storage::disk('uploads')->assertExists($ad->video);

        // Con imagen nueva sí puede quitarse el video; y quitar la imagen deja solo el video.
        $this->post("/admin/banners/{$ad->id}", ['alt' => $ad->alt, 'image' => UploadedFile::fake()->image('p.jpg', 2400, 400), 'remove_video' => true])->assertRedirect();
        $this->assertNull($ad->fresh()->video);
        $this->assertNotNull($ad->fresh()->image);
        $this->postJson("/admin/banners/{$ad->id}", ['alt' => $ad->alt, 'remove_image' => true])->assertUnprocessable();
    }

    public function test_popup_shape_is_automatic_by_default_and_can_be_forced(): void
    {
        $ad = Banner::create(['placement' => 'popup', 'image' => 'banners/v.webp', 'video' => 'banners/h.mp4', 'alt' => 'Forma', 'is_active' => true]);
        $this->assertSame('auto', $ad->fresh()->shape);
        $this->get('/contacto')->assertOk()->assertSee('data-shape="auto"', false);

        $this->actingAs(User::factory()->create(['role' => 'seller']))
            ->post("/admin/banners/{$ad->id}", ['alt' => $ad->alt, 'shape' => 'horizontal'])->assertRedirect();
        $this->get('/contacto')->assertOk()->assertSee('data-shape="horizontal"', false);

        $this->postJson("/admin/banners/{$ad->id}", ['alt' => $ad->alt, 'shape' => 'redonda'])
            ->assertUnprocessable()->assertJsonValidationErrors('shape');
    }

    public function test_moving_only_reorders_inside_the_same_placement(): void
    {
        $a = Banner::create(['placement' => 'footer', 'image' => 'a.webp', 'alt' => 'A', 'sort' => 1]);
        $b = Banner::create(['placement' => 'footer', 'image' => 'b.webp', 'alt' => 'B', 'sort' => 2]);
        $carousel = Banner::create(['placement' => 'carousel', 'image' => 'c.webp', 'alt' => 'C', 'sort' => 0]);

        $this->actingAs(User::factory()->create(['role' => 'seller']))
            ->post("/admin/banners/{$b->id}/move", ['direction' => -1])->assertRedirect();

        $this->assertSame([0, 1], [$b->fresh()->sort, $a->fresh()->sort]);
        $this->assertSame(0, $carousel->fresh()->sort);

        // La página del portal recibe las ubicaciones y lista primero el carrusel.
        $this->get('/admin/banners')->assertOk()->assertInertia(fn ($page) => $page
            ->component('admin/Banners')
            ->has('placements', 3)->has('pages', 3)->has('frequencies', 3)->has('shapes', 4)
            ->where('banners.0.placement', 'carousel')->where('banners.1.alt', 'B'));
    }
}
