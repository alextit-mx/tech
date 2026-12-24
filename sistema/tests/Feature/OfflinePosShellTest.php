<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OfflinePosShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_worker_is_a_public_static_file_with_revalidation_headers(): void
    {
        $path = public_path('pos-sw.js');
        $this->assertFileIsReadable($path);
        $this->assertStringContainsString("const PAGE = '/admin/punto-de-venta'", file_get_contents($path));
        $this->assertMatchesRegularExpression('/<Files "pos-sw\.js">\s+Header set Cache-Control "no-cache"\s+<\/Files>/', file_get_contents(public_path('.htaccess')));
        $this->assertStringNotContainsString('Service-Worker-Allowed', file_get_contents(public_path('.htaccess')));
    }

    public function test_pos_keeps_its_html_inertia_props_and_permissions(): void
    {
        $this->get(route('admin.pos'))->assertRedirect(route('login'));
        $seller = User::factory()->create(['role' => 'seller']);
        $session = app(CashService::class)->open($seller, ['opening_amount' => 100]);
        $this->actingAs($seller)->get(route('admin.pos'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/PointOfSale')
                ->where('auth.user.id', $seller->id)
                ->where('session.id', $session->id)
                ->has('customer')
                ->where('items', []));
        $this->getJson(route('admin.pos'), ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion()])->assertOk()
            ->assertJsonPath('component', 'admin/PointOfSale')
            ->assertJsonPath('props.session.id', $session->id);
    }
}
