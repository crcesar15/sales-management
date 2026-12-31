<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\RolesEnum;
use App\Models\Batch;
use App\Models\Brand;
use App\Models\Catalog;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function catalogManageActor(): User
{
    $permission = Permission::findOrCreate('product.manage', 'web');
    $role = Role::create(['name' => 'Catalog manager fixture', 'guard_name' => 'web']);
    $role->givePermissionTo($permission);

    return User::factory()->create()->assignRole($role);
}

it('allows a custom catalog role to consult, create, edit, delete and restore products', function () {
    $actor = catalogManageActor();
    $payload = [
        'name' => 'Catalog permission exercise',
        'brand_id' => Brand::factory()->create()->id,
        'measurement_unit_id' => MeasurementUnit::factory()->create()->id,
        'categories_ids' => [Category::factory()->create()->id],
        'status' => 'active',
    ];

    $this->actingAs($actor)->get(route('products'))->assertOk();
    $this->get(route('products.create'))->assertOk();
    $this->post(route('products.store'), $payload)->assertSessionHasNoErrors();

    $product = Product::query()->where('name', $payload['name'])->sole();
    $variant = $product->variants()->sole();
    $this->get(route('products.edit', $product))->assertOk();
    $this->put(route('products.update', $product), [...$payload, 'name' => 'Renamed in catalog'])->assertSessionHasNoErrors();
    expect($product->refresh()->name)->toBe('Renamed in catalog');

    Batch::factory()->for($variant)->create(['status' => 'closed', 'remaining_quantity' => 0]);
    $this->put(route('inventory.variant.update', $variant), [
        'section' => 'overview', 'status' => 'archived',
    ])->assertSessionHasNoErrors();
    $this->delete(route('products.destroy', $product))->assertSessionHasNoErrors();
    expect(Product::onlyTrashed()->whereKey($product->id)->exists())->toBeTrue();
    $this->put(route('products.restore', $product->id))->assertRedirect(route('products'));
    expect($product->refresh()->trashed())->toBeFalse()
        ->and($variant->refresh()->status)->toBe('archived');
});

it('allows a catalog manager to configure variant policy and consult store scoped stock cost', function () {
    $actor = catalogManageActor();
    $assignedStore = Store::factory()->create();
    $otherStore = Store::factory()->create();
    $actor->stores()->attach($assignedStore);
    $variant = ProductVariant::factory()->for(Product::factory())->create(['purchase_price' => '7.50']);
    foreach ([[$assignedStore, '6.00'], [$otherStore, '50.00']] as [$store, $cost]) {
        Batch::factory()->for($variant)->for($store)->create([
            'status' => 'active', 'remaining_quantity' => 2, 'unit_cost' => $cost,
        ]);
    }

    $this->actingAs($actor)->get(route('inventory.variants.show', $variant))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Show/Index')
            ->where('variant.actual_costs.average', 6)
            ->where('variant.actual_costs.known_quantity', 2));

    $this->from(route('inventory.variants.show', $variant))->put(route('inventory.variant.update', $variant), [
        'section' => 'overview', 'status' => 'active', 'minimum_stock_level' => 5, 'has_expiration' => true,
    ])->assertRedirect(route('inventory.variants.show', $variant))->assertSessionHasNoErrors();
    expect($variant->refresh()->minimum_stock_level)->toBe(5)->and($variant->has_expiration)->toBeTrue();
});

it('keeps an inventory reader on the variant detail without disclosing catalog costs', function () {
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::INVENTORY_VIEW);
    $variant = ProductVariant::factory()->for(Product::factory())->create(['purchase_price' => '7.50']);

    $this->actingAs($actor)->get(route('inventory.variants.show', $variant))->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Show/Index')
            ->where('variant.id', $variant->id)
            ->where('variant.pricing', null)
            ->where('variant.purchase_price', null)
            ->where('variant.actual_costs', null));
});

it('denies catalog actions to accounts without manage without changing products or variants', function (?PermissionsEnum $legacy) {
    $actor = User::factory()->create();
    if ($legacy !== null) {
        $actor->givePermissionTo($legacy);
    }
    $variant = ProductVariant::factory()->for(Product::factory())->create(['minimum_stock_level' => 2]);
    $product = $variant->product()->sole();
    $beforeProduct = $product->getRawOriginal();
    $beforeVariant = $variant->refresh()->getRawOriginal();

    $this->actingAs($actor)->getJson(route('products'))->assertForbidden();
    $this->putJson(route('products.update', $product), ['name' => 'Forbidden'])->assertForbidden();
    $this->deleteJson(route('products.destroy', $product))->assertForbidden();
    $this->putJson(route('inventory.variant.update', $variant), [
        'section' => 'overview', 'status' => 'active', 'minimum_stock_level' => 99,
    ])->assertForbidden();
    expect($product->refresh()->getRawOriginal())->toBe($beforeProduct)
        ->and($variant->refresh()->getRawOriginal())->toBe($beforeVariant);
})->with([null, PermissionsEnum::PRODUCTS_VIEW, PermissionsEnum::PRODUCTS_EDIT, PermissionsEnum::INVENTORY_EDIT]);

it('keeps auxiliary creation, stock movements, supplier offers and audit separate', function () {
    $actor = catalogManageActor();
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    $this->actingAs($actor);
    $models = ['brands' => Brand::class, 'categories' => Category::class, 'measurement-units' => MeasurementUnit::class];
    foreach ($models as $routeName => $model) {
        $before = $model::query()->count();
        $this->postJson(route("api.v1.{$routeName}.store"), ['name' => 'Not authorized'])->assertForbidden();
        $this->postJson(route("{$routeName}.store"), ['name' => 'Not authorized'])->assertForbidden();
        expect($model::query()->count())->toBe($before);
    }

    $this->getJson(route('stock-transfers'))->assertForbidden();
    $this->putJson(route('inventory.variants.locations.update', $variant), ['locations' => []])->assertForbidden();
    expect($variant->storeLocations()->exists())->toBeFalse();
    $this->getJson(route('activity-logs'))->assertForbidden();
    $this->getJson(route('api.v1.variants.vendors', $variant))->assertForbidden();
    $this->putJson(route('api.v1.variants.vendors.update', $variant), ['vendors' => []])->assertForbidden();
    expect($variant->catalogEntries()->exists())->toBeFalse();
    expect($actor->can(PermissionsEnum::DASHBOARD_PROFIT_VIEW->value))->toBeFalse();
});

it('scopes API variant costs and supplier offers independently without breaking shared selection', function () {
    $variant = ProductVariant::factory()->for(Product::factory())->create(['purchase_price' => '7.50']);
    Catalog::factory()->for(Vendor::factory())->create(['product_variant_id' => $variant->id, 'price' => '9.25']);
    $index = route('api.v1.variants', ['includes' => 'vendors']);
    $operational = User::factory()->create();
    $operational->givePermissionTo(PermissionsEnum::CATALOG_VIEW);
    $this->actingAs($operational)->getJson($index)->assertOk()
        ->assertJsonPath('data.0.id', $variant->id)
        ->assertJsonMissingPath('data.0.purchase_price')
        ->assertJsonPath('data.0.pivot.price', 9.25);

    $this->actingAs(catalogManageActor())->getJson($index)->assertOk()
        ->assertJsonPath('data.0.id', $variant->id)
        ->assertJsonPath('data.0.purchase_price', 7.5)
        ->assertJsonMissingPath('data.0.pivot');

    $this->actingAs(User::factory()->create())->getJson($index)->assertOk()
        ->assertJsonPath('data.0.id', $variant->id)
        ->assertJsonMissingPath('data.0.purchase_price')
        ->assertJsonMissingPath('data.0.pivot');
    $this->getJson(route('api.v1.variants.search', ['filter' => $variant->product()->sole()->name]))->assertOk()
        ->assertJsonPath('data.0.id', $variant->id)
        ->assertJsonMissingPath('data.0.purchase_price');
});

it('keeps the existing administrator role authorized without a separate assignment', function () {
    $actor = User::factory()->create()->assignRole(RolesEnum::ADMIN->value);
    expect($actor->can('product.manage'))->toBeTrue();
    $this->actingAs($actor)->get(route('products'))->assertOk();
});
