<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\User;

it('rejects renaming a product to a deleted identity without changing categories or reservations', function () {
    $brand = Brand::factory()->create();
    $unit = MeasurementUnit::factory()->create();
    $reservedCategory = Category::factory()->create();
    $originalCategory = Category::factory()->create();
    $replacementCategory = Category::factory()->create();
    $reserved = Product::factory()->create([
        'name' => 'Jarabe pediátrico',
        'brand_id' => $brand->id,
        'measurement_unit_id' => $unit->id,
    ]);
    $reserved->categories()->attach($reservedCategory);
    $reserved->delete();

    $candidate = Product::factory()->create([
        'name' => 'Solución oral',
        'brand_id' => $brand->id,
        'measurement_unit_id' => $unit->id,
    ]);
    $candidate->categories()->attach($originalCategory);
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);

    $editUrl = route('products.edit', $candidate);
    $this->actingAs($actor)
        ->from($editUrl)
        ->put(route('products.update', $candidate), [
            'name' => ' JARABE  PEDIATRICO ',
            'categories_ids' => [$replacementCategory->id],
        ])
        ->assertRedirect($editUrl)
        ->assertSessionHasErrors(['name' => __('This product identity is already reserved.')]);

    expect($candidate->refresh()->name)->toBe('Solución oral')
        ->and($candidate->normalized_name)->toBe('solucion oral')
        ->and($candidate->brand_id)->toBe($brand->id)
        ->and($candidate->categories()->pluck('categories.id')->all())->toBe([$originalCategory->id])
        ->and($candidate->trashed())->toBeFalse()
        ->and($reserved->refresh()->name)->toBe('Jarabe pediátrico')
        ->and($reserved->normalized_name)->toBe('jarabe pediatrico')
        ->and($reserved->brand_id)->toBe($brand->id)
        ->and($reserved->categories()->pluck('categories.id')->all())->toBe([$reservedCategory->id])
        ->and($reserved->trashed())->toBeTrue()
        ->and(Product::withTrashed()->count())->toBe(2);
});
