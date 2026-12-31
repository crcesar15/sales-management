<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

/** @return array<string, array<mixed>> */
function productOptionWriteValidationSnapshot(): array
{
    $snapshot = [];
    foreach (['products', 'product_options', 'product_option_values', 'product_variants', 'product_variant_option_values'] as $table) {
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

it('rejects an invalid initial option value without persisting any part of the option', function () {
    $product = Product::factory()->create();
    $editor = User::factory()->create();
    $editor->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);
    $before = productOptionWriteValidationSnapshot();

    actingAs($editor)->from(route('products.edit', $product))
        ->post(route('option.store', $product), [
            'name' => 'Color',
            'values' => ['Rojo', str_repeat('x', 51)],
        ])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors('values.1');

    expect(productOptionWriteValidationSnapshot())->toBe($before);
});

it('rejects an invalid saved option value without changing the configured variant', function () {
    $product = Product::factory()->create();
    $option = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Color']);
    $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'Rojo']);
    $variant = ProductVariant::factory()->for($product)->create();
    $variant->values()->attach($value);
    $editor = User::factory()->create();
    $editor->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);
    $before = productOptionWriteValidationSnapshot();

    actingAs($editor)->from(route('products.edit', $product))
        ->post(route('value.store', ['product' => $product, 'option' => $option]), [
            'value' => str_repeat('x', 51),
        ])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors('value');

    expect(productOptionWriteValidationSnapshot())->toBe($before);
});
