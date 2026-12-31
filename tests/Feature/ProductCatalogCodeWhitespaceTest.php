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

function codeWhitespaceActor(PermissionsEnum $permission): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($permission);

    return $user;
}

/** @return array<string, mixed> */
function codeWhitespaceProductPayload(): array
{
    return [
        'name' => 'Code whitespace product',
        'brand_id' => Brand::factory()->create()->id,
        'measurement_unit_id' => MeasurementUnit::factory()->create()->id,
        'categories_ids' => [Category::factory()->create()->id],
        'status' => 'active',
    ];
}

dataset('code whitespace fields and sides', [
    'identifier leading' => ['identifier', ' AB123', ' ab123'],
    'identifier trailing' => ['identifier', 'AB123 ', 'ab123 '],
    'barcode leading' => ['barcode', ' AB123', ' ab123'],
    'barcode trailing' => ['barcode', 'AB123 ', 'ab123 '],
]);

it('keeps blank simple codes unset while trimming ordinary text', function () {
    $payload = codeWhitespaceProductPayload();
    $payload['identifier'] = '   ';
    $payload['barcode'] = '';
    $payload['description'] = '  ordinary description  ';

    $this->actingAs(codeWhitespaceActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)->assertSessionHasNoErrors();

    $product = Product::query()->where('name', $payload['name'])->firstOrFail();
    expect($product->description)->toBe('ordinary description')
        ->and($product->variants()->count())->toBe(1)
        ->and($product->variants()->firstOrFail()->identifier)->toBeNull()
        ->and($product->variants()->firstOrFail()->barcode)->toBeNull();
});

it('preserves padded simple codes alongside plain archived codes', function (string $field, string $padded, string $caseVariant) {
    $reserved = ProductVariant::factory()->for(Product::factory())->create([$field => 'AB123', 'status' => 'archived']);
    $payload = codeWhitespaceProductPayload();
    $payload[$field] = $padded;

    $this->actingAs(codeWhitespaceActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)->assertSessionHasNoErrors();

    $product = Product::query()->where('name', $payload['name'])->firstOrFail();
    expect($product->variants()->count())->toBe(1)
        ->and($product->variants()->firstOrFail()->{$field})->toBe($padded)
        ->and($reserved->refresh()->{$field})->toBe('AB123');
})->with('code whitespace fields and sides');

it('rejects case-only collisions with equally padded archived codes on simple creation', function (string $field, string $padded, string $caseVariant) {
    $reserved = ProductVariant::factory()->for(Product::factory())->create([$field => $padded, 'status' => 'archived']);
    $payload = codeWhitespaceProductPayload();
    $payload[$field] = $caseVariant;

    $this->actingAs(codeWhitespaceActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)->assertSessionHasErrors($field);

    expect(Product::query()->where('name', $payload['name'])->exists())->toBeFalse()
        ->and(ProductVariant::query()->count())->toBe(1)
        ->and($reserved->refresh()->{$field})->toBe($padded);
    $this->assertDatabaseCount('category_product', 0);
})->with('code whitespace fields and sides');

it('preserves plain and padded selected codes in the same configurable submission', function (string $field, string $padded, string $caseVariant) {
    $payload = codeWhitespaceProductPayload();
    $payload['has_variants'] = true;
    $payload['options'] = [['name' => 'Size', 'values' => ['S', 'M']]];
    $payload['variants'] = [
        ['option_values' => ['Size' => 'S'], $field => 'AB123'],
        ['option_values' => ['Size' => 'M'], $field => $padded],
    ];

    $this->actingAs(codeWhitespaceActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)->assertSessionHasNoErrors();

    $product = Product::query()->where('name', $payload['name'])->firstOrFail();
    expect($product->variants()->count())->toBe(2)
        ->and($product->variants()->orderBy('id')->pluck($field)->all())->toBe(['AB123', $padded]);
})->with('code whitespace fields and sides');

it('rejects equally padded case-only selected code conflicts atomically', function (string $field, string $padded, string $caseVariant) {
    $payload = codeWhitespaceProductPayload();
    $payload['has_variants'] = true;
    $payload['options'] = [['name' => 'Size', 'values' => ['S', 'M']]];
    $payload['variants'] = [
        ['option_values' => ['Size' => 'S'], $field => $padded],
        ['option_values' => ['Size' => 'M'], $field => $caseVariant],
    ];

    $this->actingAs(codeWhitespaceActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)->assertSessionHasErrors("variants.1.{$field}");

    expect(Product::query()->count())->toBe(0)
        ->and(ProductVariant::query()->count())->toBe(0)
        ->and(ProductOption::query()->count())->toBe(0)
        ->and(ProductOptionValue::query()->count())->toBe(0);
    $this->assertDatabaseCount('category_product', 0);
    $this->assertDatabaseCount('product_variant_option_values', 0);
})->with('code whitespace fields and sides');

it('preserves a padded manual variant code alongside a plain reserved code', function (string $field, string $padded, string $caseVariant) {
    $reserved = ProductVariant::factory()->for(Product::factory())->create([$field => 'AB123', 'status' => 'archived']);
    $product = Product::factory()->create();
    $option = ProductOption::factory()->create(['product_id' => $product->id]);
    $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id]);

    $this->actingAs(codeWhitespaceActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('variant.store', $product), [$field => $padded, 'option_value_ids' => [$value->id]])
        ->assertSessionHasNoErrors();

    expect($product->variants()->count())->toBe(1)
        ->and($product->variants()->firstOrFail()->{$field})->toBe($padded)
        ->and($reserved->refresh()->{$field})->toBe('AB123');
})->with('code whitespace fields and sides');

it('rejects equally padded case-only manual conflicts without a variant or association', function (string $field, string $padded, string $caseVariant) {
    $reserved = ProductVariant::factory()->for(Product::factory())->create([$field => $padded, 'status' => 'archived']);
    $product = Product::factory()->create();
    $option = ProductOption::factory()->create(['product_id' => $product->id]);
    $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id]);

    $this->actingAs(codeWhitespaceActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('variant.store', $product), [$field => $caseVariant, 'option_value_ids' => [$value->id]])
        ->assertSessionHasErrors($field);

    expect($product->variants()->count())->toBe(0)
        ->and($reserved->refresh()->{$field})->toBe($padded);
    $this->assertDatabaseMissing('product_variant_option_values', ['product_option_value_id' => $value->id]);
})->with('code whitespace fields and sides');

it('preserves a padded overview code alongside a plain reserved code', function (string $field, string $padded, string $caseVariant) {
    $reserved = ProductVariant::factory()->for(Product::factory())->create([$field => 'AB123', 'status' => 'archived']);
    $variant = ProductVariant::factory()->for(Product::factory())->create([$field => 'ORIGINAL']);

    $this->actingAs(codeWhitespaceActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put(route('inventory.variant.update', $variant), [
            'section' => 'overview', $field => $padded, 'status' => 'active', 'has_expiration' => false,
        ])->assertSessionHasNoErrors();

    expect($variant->refresh()->{$field})->toBe($padded)
        ->and($reserved->refresh()->{$field})->toBe('AB123');
})->with('code whitespace fields and sides');

it('rejects equally padded case-only overview conflicts without partial updates', function (string $field, string $padded, string $caseVariant) {
    $reserved = ProductVariant::factory()->for(Product::factory())->create([$field => $padded, 'status' => 'archived']);
    $variant = ProductVariant::factory()->for(Product::factory())->create([$field => 'ORIGINAL', 'status' => 'active']);

    $this->actingAs(codeWhitespaceActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put(route('inventory.variant.update', $variant), [
            'section' => 'overview', $field => $caseVariant, 'status' => 'inactive', 'has_expiration' => false,
        ])->assertSessionHasErrors($field);

    expect($variant->refresh()->{$field})->toBe('ORIGINAL')
        ->and($variant->status)->toBe('active')
        ->and($reserved->refresh()->{$field})->toBe($padded);
})->with('code whitespace fields and sides');
