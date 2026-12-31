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
function variantPickerBoundarySnapshot(): array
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

it('rejects an archived matching combination even when submitted in reverse order', function () {
    $product = Product::factory()->create();
    $color = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Color']);
    $size = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Talla']);
    $red = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'value' => 'Rojo']);
    $small = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'value' => 'S']);
    $variant = ProductVariant::factory()->for($product)->create(['status' => 'archived']);
    $variant->values()->attach([$red->id, $small->id]);
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);
    $before = variantPickerBoundarySnapshot();

    $response = actingAs($actor)->from(route('products.edit', $product))
        ->post(route('variant.store', $product), ['option_value_ids' => [$small->id, $red->id]]);

    $response->assertRedirect(route('products.edit', $product))->assertSessionHasErrors();
    expect(variantPickerBoundarySnapshot())->toBe($before);
});

it('rejects a sequentially stale selection after an unused value is removed', function () {
    $product = Product::factory()->create();
    $color = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Color']);
    $size = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Talla']);
    $red = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'value' => 'Rojo']);
    $small = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'value' => 'S']);
    $medium = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'value' => 'M']);
    $variant = ProductVariant::factory()->for($product)->create();
    $variant->values()->attach([$red->id, $small->id]);
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);
    $staleId = $medium->id;
    $medium->delete();
    $before = variantPickerBoundarySnapshot();

    $response = actingAs($actor)->from(route('products.edit', $product))
        ->post(route('variant.store', $product), ['option_value_ids' => [$red->id, $staleId]]);

    $response->assertRedirect(route('products.edit', $product))->assertSessionHasErrors('option_value_ids.1');
    expect(variantPickerBoundarySnapshot())->toBe($before);
});
