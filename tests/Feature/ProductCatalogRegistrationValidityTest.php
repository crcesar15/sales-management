<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;

function registrationValidityActor(PermissionsEnum $permission): User
{
    $user = User::factory()->create();
    $user->givePermissionTo($permission);

    return $user;
}

/** @return array<string, mixed> */
function registrationValidityPayload(): array
{
    return [
        'name' => 'Valid registration',
        'brand_id' => Brand::factory()->create()->id,
        'measurement_unit_id' => MeasurementUnit::factory()->create()->id,
        'categories_ids' => [Category::factory()->create()->id],
        'status' => 'active',
    ];
}

it('rejects retired registration references without creating any product data', function (string $reference, string $error) {
    $payload = registrationValidityPayload();

    if ($reference === 'brand') {
        Brand::query()->whereKey($payload['brand_id'])->firstOrFail()->delete();
    } elseif ($reference === 'unit') {
        MeasurementUnit::query()->whereKey($payload['measurement_unit_id'])->firstOrFail()->delete();
    } else {
        $retired = Category::factory()->create();
        $retired->delete();
        $payload['categories_ids'] = $reference === 'mixed categories'
            ? [...$payload['categories_ids'], $retired->id]
            : [$retired->id];
    }

    $this->actingAs(registrationValidityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->from(route('products.create'))
        ->post(route('products.store'), $payload)
        ->assertRedirect(route('products.create'))
        ->assertSessionHasErrors($error);

    expect(Product::withTrashed()->count())->toBe(0)
        ->and(ProductVariant::query()->count())->toBe(0);
    $this->assertDatabaseCount('category_product', 0);
})->with([
    'retired brand' => ['brand', 'brand_id'],
    'retired base unit' => ['unit', 'measurement_unit_id'],
    'only retired category' => ['retired category', 'categories_ids'],
    'mixed live and retired categories' => ['mixed categories', 'categories_ids'],
]);

it('rejects a registration name that normalizes to an empty identity', function () {
    $payload = registrationValidityPayload();
    $payload['name'] = "\u{0301}";

    $this->actingAs(registrationValidityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->from(route('products.create'))
        ->post(route('products.store'), $payload)
        ->assertRedirect(route('products.create'))
        ->assertSessionHasErrors('name');

    expect(Product::withTrashed()->count())->toBe(0)
        ->and(ProductVariant::query()->count())->toBe(0);
    $this->assertDatabaseCount('category_product', 0);
});

it('rejects an empty normalized rename without changing the product or its associations', function () {
    $payload = registrationValidityPayload();
    $product = Product::factory()->create([
        'name' => $payload['name'],
        'brand_id' => $payload['brand_id'],
        'measurement_unit_id' => $payload['measurement_unit_id'],
        'description' => 'Original description',
    ]);
    $product->categories()->sync($payload['categories_ids']);
    $variant = ProductVariant::factory()->for($product)->create();
    $originalKey = $product->normalized_name;

    $this->actingAs(registrationValidityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->from(route('products.edit', $product))
        ->put(route('products.update', $product), [
            'name' => "\u{0301}",
            'description' => 'Must not persist',
            'categories_ids' => [Category::factory()->create()->id],
        ])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors('name');

    expect($product->refresh()->name)->toBe($payload['name'])
        ->and($product->normalized_name)->toBe($originalKey)
        ->and($product->description)->toBe('Original description')
        ->and($product->brand_id)->toBe($payload['brand_id'])
        ->and($product->measurement_unit_id)->toBe($payload['measurement_unit_id'])
        ->and($product->categories()->pluck('categories.id')->all())->toBe($payload['categories_ids'])
        ->and($product->variants()->count())->toBe(1)
        ->and($variant->refresh()->product_id)->toBe($product->id);
});

it('accepts live references and preserves a letter with a combining accent', function () {
    $payload = registrationValidityPayload();
    $payload['name'] = "Cafe\u{0301}";

    $this->actingAs(registrationValidityActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('products.store'), $payload)
        ->assertSessionHasNoErrors();

    $product = Product::query()->where('brand_id', $payload['brand_id'])->firstOrFail();
    expect($product->name)->toBe("Cafe\u{0301}")
        ->and($product->normalized_name)->toBe('cafe')
        ->and($product->measurement_unit_id)->toBe($payload['measurement_unit_id'])
        ->and($product->categories()->pluck('categories.id')->all())->toBe($payload['categories_ids'])
        ->and($product->variants()->count())->toBe(1);
});
