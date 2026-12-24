<?php

namespace Tests\Feature\Admin;

use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_editor_urls_redirect_to_the_list_and_offer_json_data(): void
    {
        $seller = User::factory()->create(['role' => 'seller']);
        $product = Product::factory()->create();
        $customer = Customer::create(['name' => 'Cliente de prueba']);

        $this->actingAs($seller)->get(route('admin.products.create'))
            ->assertRedirect(route('admin.products', ['nuevo' => 1]));
        $this->get(route('admin.products.edit', ['product' => $product, 'fotos' => 1]))
            ->assertRedirect(route('admin.products', ['editar' => $product->id, 'fotos' => 1]));
        $this->get(route('admin.quotes.create', ['customer_id' => $customer->id]))
            ->assertOk()->assertInertia(fn ($page) => $page->component('admin/QuoteEditor')->where('customer.id', $customer->id));
        $this->getJson(route('admin.products.edit', $product))
            ->assertOk()->assertJsonPath('product.id', $product->id)->assertJsonMissingPath('product.margin');
        $this->getJson(route('admin.customers.show', $customer))
            ->assertOk()->assertJsonPath('id', $customer->id)->assertJsonPath('quotes_count', 0);
    }

    public function test_json_mutations_keep_validation_and_authorization(): void
    {
        $seller = User::factory()->create(['role' => 'seller']);
        $owner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($seller)->postJson(route('admin.brands.store'), [])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $brandId = $this->postJson(route('admin.brands.store'), ['name' => 'Marca de prueba'])
            ->assertOk()->json('id');
        $this->patchJson(route('admin.brands.update', $brandId), ['name' => 'Marca actualizada'])
            ->assertOk()->assertJsonPath('id', $brandId);
        $this->postJson(route('admin.categories.store'), ['name' => 'Categoría de prueba'])->assertForbidden();
        $this->patchJson(route('admin.users.update', $owner), [])->assertForbidden();
        $this->actingAs($owner)->patchJson(route('admin.users.update', $owner), [
            'name' => $owner->name, 'email' => $owner->email, 'role' => 'owner', 'is_active' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
    }
}
