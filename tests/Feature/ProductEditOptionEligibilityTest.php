<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Catalog;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @return array<string, array<mixed>> */
function productEditEligibilitySnapshot(): array
{
    $snapshot = [];
    foreach (['products', 'product_options', 'product_option_values', 'product_variants', 'product_variant_option_values', 'catalog'] as $table) {
        $query = DB::table($table);
        if ($table === 'product_variant_option_values') {
            $query->orderBy('product_variant_id')->orderBy('product_option_value_id');
        } else {
            $query->orderBy('id');
        }
        $snapshot[$table] = $query->get()->map(fn ($row) => (array) $row)->all();
    }

    return $snapshot;
}

it('reports option eligibility on the edit page without modifying catalog records', function (string $state, bool $eligible) {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->for($product)->create([
        'status' => $state === 'archived configured' ? 'archived' : 'active',
    ]);

    if (in_array($state, ['optioned offer', 'configured', 'archived configured'], true)) {
        $option = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Color']);
        $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'Rojo']);
        if ($state !== 'optioned offer') {
            $variant->values()->attach($value);
        }
    }

    if (in_array($state, ['simple offer', 'optioned offer'], true)) {
        Catalog::factory()->create([
            'vendor_id' => Vendor::factory()->create()->id,
            'product_variant_id' => $variant->id,
            'unit_id' => null,
            'price' => 10,
            'status' => 'active',
        ]);
    }

    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);
    $before = productEditEligibilitySnapshot();

    actingAs($actor)->get(route('products.edit', $product))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Edit/Index')
            ->where('canAddProductOption', $eligible)
        );

    expect(productEditEligibilitySnapshot())->toBe($before);
})->with([
    'simple default without blockers' => ['simple', true],
    'simple default with supplier offer' => ['simple offer', false],
    'already optioned with supplier offer' => ['optioned offer', true],
    'configured variant' => ['configured', false],
    'archived configured variant' => ['archived configured', false],
]);
