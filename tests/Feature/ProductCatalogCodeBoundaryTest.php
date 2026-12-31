<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\User;

function codeBoundaryActor(PermissionsEnum $permission): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($permission);

    return $user;
}

it('removes previously trimmed invisible boundaries without removing adjacent code spaces', function () {
    $payload = [
        'name' => 'Boundary code product',
        'brand_id' => Brand::factory()->create()->id,
        'measurement_unit_id' => MeasurementUnit::factory()->create()->id,
        'categories_ids' => [Category::factory()->create()->id],
        'status' => 'active',
        'identifier' => "\u{00AD} AB123 \u{00AD}",
        'barcode' => "\0 XY456 \0",
    ];

    $this->actingAs(codeBoundaryActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $product = Product::query()->where('name', $payload['name'])->firstOrFail();
    expect($product->variants()->count())->toBe(1);
    $variant = $product->variants()->firstOrFail();
    expect($variant->identifier)->toBe(' AB123 ')
        ->and($variant->barcode)->toBe(' XY456 ');
});

it('preserves manual variant code spaces on an encoded equivalent route', function () {
    $product = Product::factory()->create();
    $option = ProductOption::factory()->create(['product_id' => $product->id]);
    $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id]);
    $url = str_replace('/variants', '/%76ariants', route('variant.store', $product));

    $this->actingAs(codeBoundaryActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post($url, [
            'identifier' => ' MANUAL-SKU ',
            'barcode' => ' MANUAL-BARCODE ',
            'option_value_ids' => [$value->id],
        ])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasNoErrors();

    expect($product->variants()->count())->toBe(1);
    $variant = $product->variants()->firstOrFail();
    expect($variant->identifier)->toBe(' MANUAL-SKU ')
        ->and($variant->barcode)->toBe(' MANUAL-BARCODE ');
});

it('preserves overview code spaces on an encoded equivalent route', function () {
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    $url = str_replace('/inventory/', '/%69nventory/', route('inventory.variant.update', $variant));

    $this->actingAs(codeBoundaryActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put($url, [
            'section' => 'overview',
            'identifier' => ' OVERVIEW-SKU ',
            'barcode' => ' OVERVIEW-BARCODE ',
            'status' => 'active',
            'has_expiration' => false,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($variant->refresh()->identifier)->toBe(' OVERVIEW-SKU ')
        ->and($variant->barcode)->toBe(' OVERVIEW-BARCODE ');
});
