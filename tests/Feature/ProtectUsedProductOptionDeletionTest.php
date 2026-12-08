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
function protectedOptionSnapshot(): array
{
    $snapshot = [];
    foreach (['products', 'product_options', 'product_option_values', 'product_variants', 'product_variant_option_values'] as $table) {
        $query = DB::table($table);
        $table === 'product_variant_option_values'
            ? $query->orderBy('product_variant_id')->orderBy('product_option_value_id')
            : $query->orderBy('id');
        $snapshot[$table] = $query->get()->map(fn ($row) => (array) $row)->all();
    }

    return $snapshot;
}

function protectedOptionActor(bool $allowed): User
{
    $actor = User::factory()->create();
    $actor->givePermissionTo($allowed ? PermissionsEnum::PRODUCTS_DELETE : PermissionsEnum::PRODUCTS_EDIT);

    return $actor;
}

it('refuses deletion of an option referenced by an active or archived variant', function (string $status) {
    $product = Product::factory()->create();
    $option = ProductOption::factory()->create(['product_id' => $product->id]);
    $used = ProductOptionValue::factory()->create(['product_option_id' => $option->id]);
    ProductOptionValue::factory()->create(['product_option_id' => $option->id]);
    $variant = ProductVariant::factory()->for($product)->create(['status' => $status, 'stock' => 0]);
    $variant->values()->attach($used);
    $actor = protectedOptionActor(true);
    $before = protectedOptionSnapshot();

    actingAs($actor)->from(route('products.edit', $product))
        ->delete(route('option.destroy', ['product' => $product, 'option' => $option]))
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors('optionRemoval')
        ->assertSessionMissing('success');

    expect(protectedOptionSnapshot())->toBe($before);
})->with(['active', 'archived']);

it('deletes only an unused owned option and its values', function () {
    $product = Product::factory()->create();
    $option = ProductOption::factory()->create(['product_id' => $product->id]);
    ProductOptionValue::factory()->create(['product_option_id' => $option->id]);
    ProductOptionValue::factory()->create(['product_option_id' => $option->id]);
    $sibling = ProductOption::factory()->create(['product_id' => $product->id]);
    $value = ProductOptionValue::factory()->create(['product_option_id' => $sibling->id]);
    $variant = ProductVariant::factory()->for($product)->create();
    $variant->values()->attach($value);
    $actor = protectedOptionActor(true);
    $before = protectedOptionSnapshot();

    actingAs($actor)->delete(route('option.destroy', ['product' => $product, 'option' => $option]))
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasNoErrors();

    $after = protectedOptionSnapshot();
    expect($after['product_options'])->toBe(array_values(array_filter($before['product_options'], fn ($row) => $row['id'] !== $option->id)))
        ->and($after['product_option_values'])->toBe(array_values(array_filter($before['product_option_values'], fn ($row) => $row['product_option_id'] !== $option->id)));
    foreach (['products', 'product_variants', 'product_variant_option_values'] as $table) {
        expect($after[$table])->toBe($before[$table]);
    }
});

it('denies deletion without the existing grant and preserves all records', function () {
    $product = Product::factory()->create();
    $option = ProductOption::factory()->create(['product_id' => $product->id]);
    ProductOptionValue::factory()->create(['product_option_id' => $option->id]);
    $actor = protectedOptionActor(false);
    $before = protectedOptionSnapshot();

    actingAs($actor)->deleteJson(route('option.destroy', ['product' => $product, 'option' => $option]))->assertForbidden();

    expect(protectedOptionSnapshot())->toBe($before);
});

it('does not delete an option owned by another product even with the grant', function () {
    $product = Product::factory()->create();
    $other = Product::factory()->create();
    $option = ProductOption::factory()->create(['product_id' => $other->id]);
    ProductOptionValue::factory()->create(['product_option_id' => $option->id]);
    $actor = protectedOptionActor(true);
    $before = protectedOptionSnapshot();

    actingAs($actor)->delete(route('option.destroy', ['product' => $product, 'option' => $option]))->assertNotFound();

    expect(protectedOptionSnapshot())->toBe($before);
});
