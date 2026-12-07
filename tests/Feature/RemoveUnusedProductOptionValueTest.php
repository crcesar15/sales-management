<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @return array<string, array<mixed>> */
function optionValueRemovalSnapshot(): array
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

/** @return array{Product, ProductOption, ProductOptionValue, ProductOptionValue} */
function optionValueRemovalFixture(): array
{
    $product = Product::factory()->create();
    $option = ProductOption::factory()->create(['product_id' => $product->id, 'name' => 'Presentación']);
    $day = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'Día']);
    $night = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'Noche']);

    return [$product, $option, $day, $night];
}

function optionValueRemovalActor(PermissionsEnum ...$permissions): User
{
    $user = User::factory()->create();
    foreach ($permissions as $permission) {
        $user->givePermissionTo($permission);
    }

    return $user;
}

function optionValueRemovalRoute(Product $product, ProductOption $option, ProductOptionValue $value): string
{
    return route('value.destroy', ['product' => $product, 'option' => $option, 'value' => $value]);
}

it('renders authoritative saved IDs and archived variant references in Edit without a write', function () {
    [$product, $option, $day, $night] = optionValueRemovalFixture();
    $variant = ProductVariant::factory()->for($product)->create(['status' => 'archived', 'stock' => 0]);
    $variant->values()->attach($day);
    $before = optionValueRemovalSnapshot();

    actingAs(optionValueRemovalActor(PermissionsEnum::PRODUCTS_EDIT))
        ->get(route('products.edit', $product))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Edit/Index')
            ->where('product.options.0.id', $option->id)
            ->where('product.options.0.values.0.id', $day->id)
            ->where('product.options.0.values.1.id', $night->id)
            ->where('product.variants.0.id', $variant->id)
            ->where('product.variants.0.status', 'archived')
            ->where('product.variants.0.values.0.id', $day->id)
        );

    expect(optionValueRemovalSnapshot())->toBe($before);
});

it('removes only the selected unused saved value and preserves the option, sibling, variants and associations', function () {
    [$product, $option, $day, $night] = optionValueRemovalFixture();
    $variant = ProductVariant::factory()->for($product)->create();
    $variant->values()->attach($night);
    $before = optionValueRemovalSnapshot();

    actingAs(optionValueRemovalActor(PermissionsEnum::PRODUCTS_EDIT, PermissionsEnum::PRODUCTS_DELETE))
        ->from(route('products.edit', $product))
        ->delete(optionValueRemovalRoute($product, $option, $day), ['require_remaining_value' => true])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasNoErrors();

    $after = optionValueRemovalSnapshot();
    expect($after['product_option_values'])->toBe(array_values(array_filter(
        $before['product_option_values'],
        fn ($row) => $row['id'] !== $day->id,
    )));
    foreach (['products', 'product_options', 'product_variants', 'product_variant_option_values'] as $table) {
        expect($after[$table])->toBe($before[$table]);
    }
    expect($option->values()->pluck('id')->all())->toBe([$night->id]);
});

it('keeps legacy omitted-precondition removal of an unused last value', function () {
    [$product, $option, $day, $night] = optionValueRemovalFixture();
    $night->delete();
    $before = optionValueRemovalSnapshot();

    actingAs(optionValueRemovalActor(PermissionsEnum::PRODUCTS_DELETE))
        ->delete(optionValueRemovalRoute($product, $option, $day))
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasNoErrors();

    $after = optionValueRemovalSnapshot();
    expect($after['product_option_values'])->toBe(array_values(array_filter(
        $before['product_option_values'],
        fn ($row) => $row['id'] !== $day->id,
    )));
    foreach (['products', 'product_options', 'product_variants', 'product_variant_option_values'] as $table) {
        expect($after[$table])->toBe($before[$table]);
    }
});

it('rejects a used value regardless of variant status or whether the precondition is omitted', function (string $status, array $input) {
    [$product, $option, $day] = optionValueRemovalFixture();
    $variant = ProductVariant::factory()->for($product)->create(['status' => $status, 'stock' => 0]);
    $variant->values()->attach($day);
    $before = optionValueRemovalSnapshot();

    actingAs(optionValueRemovalActor(PermissionsEnum::PRODUCTS_DELETE))
        ->from(route('products.edit', $product))
        ->delete(optionValueRemovalRoute($product, $option, $day), $input)
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors('optionValueRemoval')
        ->assertSessionMissing('success');

    expect(optionValueRemovalSnapshot())->toBe($before);
})->with([
    'active Edit request' => ['active', ['require_remaining_value' => true]],
    'archived Edit request with no stock or operations' => ['archived', ['require_remaining_value' => true]],
    'archived legacy request' => ['archived', []],
]);

it('rejects a value referenced after Edit was loaded without changing the new association', function () {
    [$product, $option, $day] = optionValueRemovalFixture();
    $actor = optionValueRemovalActor(PermissionsEnum::PRODUCTS_EDIT, PermissionsEnum::PRODUCTS_DELETE);
    actingAs($actor)->get(route('products.edit', $product))->assertOk();

    $variant = ProductVariant::factory()->for($product)->create(['status' => 'archived', 'stock' => 0]);
    $variant->values()->attach($day);
    $before = optionValueRemovalSnapshot();

    actingAs($actor)->from(route('products.edit', $product))
        ->delete(optionValueRemovalRoute($product, $option, $day), ['require_remaining_value' => true])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors('optionValueRemoval')
        ->assertSessionMissing('success');

    expect(optionValueRemovalSnapshot())->toBe($before);
});

it('rejects a stale Edit request when the selected value became the last saved sibling', function () {
    [$product, $option, $day, $night] = optionValueRemovalFixture();
    $actor = optionValueRemovalActor(PermissionsEnum::PRODUCTS_EDIT, PermissionsEnum::PRODUCTS_DELETE);
    actingAs($actor)->get(route('products.edit', $product))->assertOk();
    actingAs($actor)->from(route('products.edit', $product))
        ->delete(optionValueRemovalRoute($product, $option, $night), ['require_remaining_value' => true])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasNoErrors();
    $before = optionValueRemovalSnapshot();

    actingAs($actor)->from(route('products.edit', $product))
        ->delete(optionValueRemovalRoute($product, $option, $day), ['require_remaining_value' => true])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors('optionValueRemoval')
        ->assertSessionMissing('success');

    expect(optionValueRemovalSnapshot())->toBe($before)
        ->and($option->values()->pluck('id')->all())->toBe([$day->id]);
});

it('validates a malformed remaining-value precondition without deleting anything', function () {
    [$product, $option, $day] = optionValueRemovalFixture();
    $before = optionValueRemovalSnapshot();

    actingAs(optionValueRemovalActor(PermissionsEnum::PRODUCTS_DELETE))
        ->from(route('products.edit', $product))
        ->delete(optionValueRemovalRoute($product, $option, $day), ['require_remaining_value' => 'invalid'])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors('require_remaining_value');

    expect(optionValueRemovalSnapshot())->toBe($before);
});

it('requires the respective Edit and deletion grants without changing records', function () {
    [$product, $option, $day] = optionValueRemovalFixture();
    $before = optionValueRemovalSnapshot();

    actingAs(optionValueRemovalActor(PermissionsEnum::PRODUCTS_DELETE))
        ->getJson(route('products.edit', $product))->assertForbidden();
    actingAs(optionValueRemovalActor(PermissionsEnum::PRODUCTS_EDIT))
        ->deleteJson(optionValueRemovalRoute($product, $option, $day), ['require_remaining_value' => true])
        ->assertForbidden();

    expect(optionValueRemovalSnapshot())->toBe($before);
});

it('redirects unauthenticated Edit and removal requests to login without changing records', function () {
    [$product, $option, $day] = optionValueRemovalFixture();
    $before = optionValueRemovalSnapshot();

    $this->get(route('products.edit', $product))->assertRedirect(route('login'));
    $this->delete(optionValueRemovalRoute($product, $option, $day), ['require_remaining_value' => true])
        ->assertRedirect(route('login'));

    expect(optionValueRemovalSnapshot())->toBe($before);
});

it('rejects each mismatched nested ownership edge without changing either product', function (string $mismatch, array $input) {
    [$product, $option, $day] = optionValueRemovalFixture();
    [$otherProduct, $otherOption, $otherDay] = optionValueRemovalFixture();
    $before = optionValueRemovalSnapshot();
    $url = $mismatch === 'product-option'
        ? optionValueRemovalRoute($product, $otherOption, $otherDay)
        : optionValueRemovalRoute($product, $option, $otherDay);

    actingAs(optionValueRemovalActor(PermissionsEnum::PRODUCTS_DELETE))
        ->delete($url, $input)
        ->assertNotFound();

    expect(optionValueRemovalSnapshot())->toBe($before);
})->with([
    'product-option with Edit precondition' => ['product-option', ['require_remaining_value' => true]],
    'option-value with Edit precondition' => ['option-value', ['require_remaining_value' => true]],
    'product-option legacy' => ['product-option', []],
    'option-value legacy' => ['option-value', []],
]);
