<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function historicalKeyActor(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);

    return $user;
}

/** @return array{Product, ProductVariant, int} */
function historicalKeyProduct(): array
{
    $product = Product::factory()->create([
        'name' => 'Jarabe  pediátrico',
        'description' => 'Original description',
        'brand_id' => Brand::factory()->create()->id,
        'measurement_unit_id' => MeasurementUnit::factory()->create()->id,
        'status' => 'active',
    ]);
    $category = Category::factory()->create();
    $product->categories()->attach($category);
    $variant = ProductVariant::factory()->for($product)->create();

    DB::table('products')->where('id', $product->id)->update(['normalized_name' => null]);
    expect(DB::table('products')->where('id', $product->id)->value('normalized_name'))->toBeNull();

    return [$product->refresh(), $variant, $category->id];
}

it('persists the canonical key on a valid legacy partial edit without changing its spelling or associations', function (string $edit) {
    [$product, $variant, $categoryId] = historicalKeyProduct();
    $originalBrand = $product->brand_id;
    $originalUnit = $product->measurement_unit_id;
    $newBrand = $edit === 'brand' ? Brand::factory()->create() : null;
    $payload = $newBrand === null
        ? ['description' => 'Corrected description']
        : ['brand_id' => $newBrand->id];

    $this->actingAs(historicalKeyActor())
        ->put(route('products.update', $product), $payload)
        ->assertSessionHasNoErrors();

    expect($product->refresh()->name)->toBe('Jarabe  pediátrico')
        ->and($product->normalized_name)->toBe('jarabe pediatrico')
        ->and($product->description)->toBe($newBrand === null ? 'Corrected description' : 'Original description')
        ->and($product->brand_id)->toBe($newBrand === null ? $originalBrand : $newBrand->id)
        ->and($product->measurement_unit_id)->toBe($originalUnit)
        ->and($product->categories()->pluck('categories.id')->all())->toBe([$categoryId])
        ->and($product->variants()->count())->toBe(1)
        ->and($variant->refresh()->product_id)->toBe($product->id);
})->with([
    'description only' => 'description',
    'brand only without saved operations' => 'brand',
]);

it('rejects a colliding legacy brand move without saving any part of the edit', function () {
    [$product, $variant, $categoryId] = historicalKeyProduct();
    $originalBrand = $product->brand_id;
    $originalUnit = $product->measurement_unit_id;
    $targetBrand = Brand::factory()->create();
    $reserved = Product::factory()->create([
        'name' => 'JARABE PEDIATRICO',
        'brand_id' => $targetBrand->id,
        'measurement_unit_id' => $originalUnit,
        'status' => 'active',
    ]);
    $replacementCategory = Category::factory()->create();

    $this->actingAs(historicalKeyActor())
        ->from(route('products.edit', $product))
        ->put(route('products.update', $product), [
            'brand_id' => $targetBrand->id,
            'description' => 'Must not persist',
            'categories_ids' => [$replacementCategory->id],
        ])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors('name');

    expect($product->refresh()->name)->toBe('Jarabe  pediátrico')
        ->and($product->normalized_name)->toBeNull()
        ->and($product->description)->toBe('Original description')
        ->and($product->brand_id)->toBe($originalBrand)
        ->and($product->measurement_unit_id)->toBe($originalUnit)
        ->and($product->categories()->pluck('categories.id')->all())->toBe([$categoryId])
        ->and($product->variants()->count())->toBe(1)
        ->and($variant->refresh()->product_id)->toBe($product->id)
        ->and($reserved->refresh()->name)->toBe('JARABE PEDIATRICO')
        ->and($reserved->brand_id)->toBe($targetBrand->id);
});
