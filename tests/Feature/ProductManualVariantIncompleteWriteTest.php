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
function manualVariantIncompleteSnapshot(): array
{
    return [
        'variants' => DB::table('product_variants')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        'associations' => DB::table('product_variant_option_values')
            ->orderBy('product_variant_id')->orderBy('product_option_value_id')
            ->get()->map(fn ($row) => (array) $row)->all(),
    ];
}

it('rejects an incomplete manual variant without changing variants or their associations', function () {
    $product = Product::factory()->create();
    $color = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Color']);
    $size = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Talla']);
    $blue = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'value' => 'Azul']);
    $red = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'value' => 'Rojo']);
    $small = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'value' => 'S']);
    $existing = ProductVariant::factory()->for($product)->create();
    $existing->values()->attach([$blue->id, $small->id]);
    $editor = User::factory()->create();
    $editor->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);
    $before = manualVariantIncompleteSnapshot();

    actingAs($editor)->from(route('products.edit', $product))
        ->post(route('variant.store', $product), ['option_value_ids' => [$red->id]])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors('option_value_ids');

    expect(manualVariantIncompleteSnapshot())->toBe($before);
});
