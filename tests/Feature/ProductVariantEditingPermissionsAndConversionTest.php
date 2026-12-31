<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Batch;
use App\Models\Catalog;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\ProductVariantUnit;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

/** @return array<string, array<mixed>> */
function variantConversionState(): array
{
    $state = [];
    foreach (['products', 'product_options', 'product_option_values', 'product_variants', 'product_variant_option_values', 'product_variant_units', 'catalog', 'batches'] as $table) {
        $query = DB::table($table);
        if ($table === 'product_variant_option_values') {
            $query->orderBy('product_variant_id')->orderBy('product_option_value_id');
        } else {
            $query->orderBy('id');
        }
        $state[$table] = $query->get()->map(fn ($row) => (array) $row)->all();
    }

    return $state;
}

it('denies an authenticated product viewer each eligible store action without changing records', function (string $action) {
    $product = Product::factory()->create();
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::PRODUCTS_VIEW);
    $parameters = ['product' => $product];
    $payload = ['name' => 'Color', 'values' => ['Rojo']];

    if ($action !== 'option.store') {
        $option = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Talla']);
        $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'S']);
        if ($action === 'value.store') {
            $parameters['option'] = $option;
            $payload = ['value' => 'M'];
        } else {
            $payload = ['option_value_ids' => [$value->id]];
        }
    }

    $before = variantConversionState();
    $response = actingAs($actor)->postJson(route($action, $parameters), $payload);

    expect(['status' => $response->getStatusCode(), 'records' => variantConversionState()])
        ->toBe(['status' => 403, 'records' => $before]);
})->with([
    'option' => ['option.store'],
    'value' => ['value.store'],
    'variant' => ['variant.store'],
]);

it('allows an eligible simple product to save an option without configuring its default variant', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->for($product)->create();
    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);
    $before = variantConversionState();

    $response = actingAs($actor)->post(route('option.store', $product), [
        'name' => 'Talla', 'values' => ['S', 'M'],
    ]);

    $response->assertRedirect(route('products.edit', $product))->assertSessionHasNoErrors();
    $option = $product->options()->sole();
    $after = variantConversionState();
    expect($option->name)->toBe('Talla')
        ->and($option->values()->orderBy('value')->pluck('value')->all())->toBe(['M', 'S'])
        ->and($after['products'])->toBe($before['products'])
        ->and($after['product_variants'])->toBe($before['product_variants'])
        ->and($after['product_variant_option_values'])->toBe($before['product_variant_option_values'])
        ->and($variant->values()->count())->toBe(0)
        ->and($after['product_variant_units'])->toBe([])
        ->and($after['catalog'])->toBe([])
        ->and($after['batches'])->toBe([]);
});

it('rejects preparing a simple product option when the default variant has an isolated conversion blocker', function (string $blocker) {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->for($product)->create();

    if ($blocker === 'operation') {
        Batch::factory()->create([
            'product_variant_id' => $variant->id,
            'initial_quantity' => 10,
            'remaining_quantity' => 10,
            'missing_quantity' => 0,
            'sold_quantity' => 0,
            'transferred_quantity' => 0,
            'status' => 'active',
        ]);
    } elseif ($blocker === 'offer') {
        Catalog::factory()->create([
            'vendor_id' => Vendor::factory()->create()->id,
            'product_variant_id' => $variant->id,
            'unit_id' => null,
            'price' => 10,
            'status' => 'active',
        ]);
    } else {
        ProductVariantUnit::query()->create([
            'product_variant_id' => $variant->id,
            'type' => $blocker,
            'name' => 'Case',
            'conversion_factor' => 12,
            'status' => 'active',
            'sort_order' => 1,
        ]);
    }

    $actor = User::factory()->create();
    $actor->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);
    $before = variantConversionState();
    expect($product->options()->count())->toBe(0)
        ->and($product->variants()->count())->toBe(1)
        ->and($variant->values()->count())->toBe(0)
        ->and(count($before['batches']))->toBe($blocker === 'operation' ? 1 : 0)
        ->and(count($before['catalog']))->toBe($blocker === 'offer' ? 1 : 0)
        ->and(count($before['product_variant_units']))->toBe(in_array($blocker, ['purchase', 'sale'], true) ? 1 : 0);

    $response = actingAs($actor)->from(route('products.edit', $product))
        ->post(route('option.store', $product), ['name' => 'Talla', 'values' => ['S', 'M']]);
    $status = $response->getStatusCode();
    $rejected = ($status >= 400 && $status < 500)
        || ($response->isRedirect() && session()->has('errors'));

    expect(['rejected' => $rejected, 'records' => variantConversionState()])
        ->toBe(['rejected' => true, 'records' => $before]);
})->with([
    'saved operation' => ['operation'],
    'additional purchase unit' => ['purchase'],
    'additional sale unit' => ['sale'],
    'supplier offer without unit' => ['offer'],
]);
