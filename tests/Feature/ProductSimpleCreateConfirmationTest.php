<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Http\Request;

/** @return array<string, string> */
function simpleConfirmationInertiaHeaders(): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create(route('products.create'))),
    ];
}

/** @return array<string, mixed> */
function simpleConfirmationPayload(): array
{
    return [
        'name' => 'Simple confirmation product',
        'brand_id' => Brand::factory()->create()->id,
        'measurement_unit_id' => MeasurementUnit::factory()->create()->id,
        'categories_ids' => [Category::factory()->create()->id],
        'status' => 'active',
    ];
}

/** @param list<PermissionsEnum> $permissions */
function simpleConfirmationActor(array $permissions): User
{
    $user = User::factory()->create();
    foreach ($permissions as $permission) {
        $user->givePermissionTo($permission);
    }

    return $user;
}

it('opens the saved simple variant detail with view permission but not edit permission', function () {
    $user = simpleConfirmationActor([PermissionsEnum::PRODUCTS_CREATE, PermissionsEnum::INVENTORY_VIEW]);
    $payload = simpleConfirmationPayload();
    $response = $this->actingAs($user)->post(route('products.store'), $payload);

    $product = Product::query()->where('name', $payload['name'])->firstOrFail();
    expect(Product::query()->count())->toBe(1)
        ->and($product->variants()->count())->toBe(1);
    $variant = $product->variants()->firstOrFail();
    expect($variant->identifier)->toBeNull()->and($variant->barcode)->toBeNull();

    $response->assertSessionHasNoErrors()->assertRedirect(route('inventory.variants.show', $variant));
    $this->get(route('inventory.variants.show', $variant))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventory/Show/Index')
            ->where('variant.id', $variant->id));
    $this->putJson(route('inventory.variant.update', $variant), [])->assertForbidden();
});

it('returns restricted simple creators to Create with a one-time confirmation', function (array $extraPermissions) {
    $user = simpleConfirmationActor([PermissionsEnum::PRODUCTS_CREATE, ...array_values($extraPermissions)]);
    $payload = simpleConfirmationPayload();
    $response = $this->actingAs($user)->post(route('products.store'), $payload);

    $product = Product::query()->where('name', $payload['name'])->firstOrFail();
    expect(Product::query()->count())->toBe(1)
        ->and($product->variants()->count())->toBe(1);
    $variant = $product->variants()->firstOrFail();
    expect($variant->identifier)->toBeNull()->and($variant->barcode)->toBeNull();

    $response->assertSessionHasNoErrors()->assertRedirect(route('products.create'));
    $this->get(route('products.create'), simpleConfirmationInertiaHeaders())
        ->assertOk()
        ->assertJsonPath('component', 'Products/Create/Index')
        ->assertJsonPath('flash.catalogConfigurableProductSaved', true);
    $this->get(route('products.create'), simpleConfirmationInertiaHeaders())
        ->assertOk()
        ->assertJsonMissingPath('flash.catalogConfigurableProductSaved');
    $this->getJson(route('inventory.variants.show', $variant))->assertForbidden();
    expect(Product::query()->count())->toBe(1)
        ->and(ProductVariant::query()->count())->toBe(1);
})->with([
    'create only' => [[]],
    'product edit is not inventory view' => [[PermissionsEnum::PRODUCTS_EDIT]],
    'inventory edit is not inventory view' => [[PermissionsEnum::INVENTORY_EDIT]],
    'both edit permissions are not inventory view' => [[PermissionsEnum::PRODUCTS_EDIT, PermissionsEnum::INVENTORY_EDIT]],
]);

it('does not confirm or persist an invalid simple registration', function () {
    $payload = simpleConfirmationPayload();
    $payload['name'] = '';
    $user = simpleConfirmationActor([PermissionsEnum::PRODUCTS_CREATE]);

    $this->actingAs($user)->from(route('products.create'))
        ->post(route('products.store'), $payload)
        ->assertRedirect(route('products.create'))
        ->assertSessionHasErrors('name');

    $this->get(route('products.create'), simpleConfirmationInertiaHeaders())
        ->assertOk()
        ->assertJsonMissingPath('flash.catalogConfigurableProductSaved');
    expect(Product::query()->count())->toBe(0)
        ->and(ProductVariant::query()->count())->toBe(0);
});

it('preserves explicit valid codes on a simple Create HTTP write', function () {
    $payload = simpleConfirmationPayload();
    $payload['identifier'] = 'Sku-Mixed-01';
    $payload['barcode'] = 'Barcode-Mixed-01';

    $this->actingAs(simpleConfirmationActor([PermissionsEnum::PRODUCTS_CREATE]))
        ->post(route('products.store'), $payload)
        ->assertSessionHasNoErrors();

    $product = Product::query()->where('name', $payload['name'])->firstOrFail();
    expect($product->variants()->count())->toBe(1);
    $variant = $product->variants()->firstOrFail();
    expect($variant->identifier)->toBe('Sku-Mixed-01')
        ->and($variant->barcode)->toBe('Barcode-Mixed-01');
});

it('preserves explicit valid codes on selected configurable Create rows', function () {
    $payload = simpleConfirmationPayload();
    $payload['has_variants'] = true;
    $payload['options'] = [['name' => 'Size', 'values' => ['S', 'M']]];
    $payload['variants'] = [
        ['option_values' => ['Size' => 'S'], 'identifier' => 'Sku-S', 'barcode' => 'Barcode-S'],
        ['option_values' => ['Size' => 'M'], 'identifier' => 'Sku-M', 'barcode' => 'Barcode-M'],
    ];

    $this->actingAs(simpleConfirmationActor([PermissionsEnum::PRODUCTS_CREATE]))
        ->post(route('products.store'), $payload)
        ->assertSessionHasNoErrors();

    $product = Product::query()->where('name', $payload['name'])->firstOrFail();
    expect($product->variants()->count())->toBe(2);
    foreach ($payload['variants'] as $row) {
        $variant = $product->variants()->where('identifier', $row['identifier'])->firstOrFail();
        expect($variant->identifier)->toBe($row['identifier'])
            ->and($variant->barcode)->toBe($row['barcode'])
            ->and($variant->values()->pluck('value')->all())->toBe([$row['option_values']['Size']]);
    }
});
