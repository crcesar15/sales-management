<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;

function variantQualificationEditor(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);

    return $user;
}

/** @return array<string, array<mixed>> */
function variantQualificationSnapshot(): array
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

/** @param TestResponse<Response> $response */
function variantQualificationAssertRejected(TestResponse $response): void
{
    if ($response->isRedirect()) {
        $response->assertSessionHasErrors();

        return;
    }

    expect($response->getStatusCode())->toBeGreaterThanOrEqual(400)->toBeLessThan(500);
}

it('saves an eligible new option and its initial values without creating variants', function () {
    $product = Product::factory()->create();

    actingAs(variantQualificationEditor())
        ->post(route('option.store', $product), ['name' => 'Color', 'values' => ['Rojo', 'Azul']])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasNoErrors();

    $option = $product->options()->sole();
    expect($option->name)->toBe('Color');
    expect($option->values()->orderBy('value')->pluck('value')->all())->toBe(['Azul', 'Rojo'])
        ->and($product->variants()->count())->toBe(0);
});

it('rejects adding a dimension when a configured variant exists without changing records', function () {
    $product = Product::factory()->create();
    $option = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Color']);
    $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'Rojo']);
    $variant = ProductVariant::factory()->for($product)->create();
    $variant->values()->attach($value);
    $actor = variantQualificationEditor();
    $before = variantQualificationSnapshot();

    $response = actingAs($actor)->from(route('products.edit', $product))
        ->post(route('option.store', $product), ['name' => 'Material', 'values' => ['Cotton']]);

    variantQualificationAssertRejected($response);
    expect(variantQualificationSnapshot())->toBe($before);
});

it('appends a value to its owned option without creating or changing variants', function () {
    $product = Product::factory()->create();
    $option = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Talla']);
    ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'S']);

    actingAs(variantQualificationEditor())
        ->post(route('value.store', ['product' => $product, 'option' => $option]), ['value' => 'M'])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasNoErrors();

    expect($option->values()->orderBy('value')->pluck('value')->all())->toBe(['M', 'S'])
        ->and($product->variants()->count())->toBe(0);
});

it('rejects appending a value through a different product without changing either product', function () {
    $product = Product::factory()->create();
    $other = Product::factory()->create();
    $option = ProductOption::factory()->create(['product_id' => $other->id, 'name' => 'Talla']);
    ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'S']);
    $actor = variantQualificationEditor();
    $before = variantQualificationSnapshot();

    $response = actingAs($actor)->from(route('products.edit', $product))
        ->post(route('value.store', ['product' => $product, 'option' => $option]), ['value' => 'M']);

    variantQualificationAssertRejected($response);
    expect(variantQualificationSnapshot())->toBe($before);
});

it('adds only Rojo M and preserves the existing Rojo S variant', function () {
    $product = Product::factory()->create();
    $color = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Color']);
    $size = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Talla']);
    $red = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'value' => 'Rojo']);
    $small = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'value' => 'S']);
    $medium = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'value' => 'M']);
    $existing = ProductVariant::factory()->for($product)->create();
    $existing->values()->attach([$red->id, $small->id]);
    $before = variantQualificationSnapshot();

    $response = actingAs(variantQualificationEditor())
        ->post(route('variant.store', $product), ['option_value_ids' => [$red->id, $medium->id]]);

    $response->assertRedirect(route('products.edit', $product))->assertSessionHasNoErrors();
    $new = $product->variants()->whereKeyNot($existing->id)->sole();
    expect($product->variants()->count())->toBe(2)
        ->and($new->values()->orderBy('product_option_values.id')->pluck('product_option_values.id')->all())->toBe([$red->id, $medium->id]);
    $after = variantQualificationSnapshot();
    foreach (['products', 'product_options', 'product_option_values'] as $table) {
        expect($after[$table])->toBe($before[$table]);
    }
    expect(array_values(array_filter($after['product_variants'], fn ($row) => $row['id'] === $existing->id)))->toBe($before['product_variants'])
        ->and(array_values(array_filter($after['product_variant_option_values'], fn ($row) => $row['product_variant_id'] === $existing->id)))->toBe($before['product_variant_option_values']);
});
