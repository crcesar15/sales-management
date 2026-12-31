<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

function productIndexViewer(): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(PermissionsEnum::PRODUCTS_MANAGE);

    return $user;
}

it('redirects guests and denies users with only an unrelated permission without a product payload', function () {
    $this->get(route('products'))->assertRedirect(route('login'));

    $user = User::factory()->create();
    $user->givePermissionTo(PermissionsEnum::BRANDS_VIEW);
    $this->actingAs($user)->getJson(route('products'))
        ->assertForbidden()
        ->assertJsonMissingPath('props.products')
        ->assertJsonMissingPath('products');
});

it('allows a view-only user and returns the default collection and effective filters', function () {
    Product::factory()->count(16)->create();

    $this->actingAs(productIndexViewer())->get(route('products'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Index')
            ->has('products.data', 15)
            ->where('products.meta.current_page', 1)
            ->where('products.meta.last_page', 2)
            ->where('products.meta.per_page', 15)
            ->where('products.meta.total', 16)
            ->where('filters.per_page', 15)
            ->where('filters.order_by', 'name')
            ->where('filters.order_direction', 'asc')
        );
});

it('uses only supported page sizes and echoes the actual size', function (mixed $input, int $expected) {
    Product::factory()->count(16)->create();

    $this->actingAs(productIndexViewer())->get(route('products', ['per_page' => $input]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Index')
            ->has('products.data', min(16, $expected))
            ->where('products.meta.per_page', $expected)
            ->where('products.meta.total', 16)
            ->where('filters.per_page', $expected)
        );
})->with([
    '15' => [15, 15],
    '25' => [25, 25],
    '50' => [50, 50],
    '100' => [100, 100],
    'unsupported' => [20, 15],
    'zero' => [0, 15],
    'negative' => [-1, 15],
    'malformed scalar' => ['not-a-number', 15],
    'array' => [['25'], 15],
]);

it('narrows combined filters across pages and returns the requested row identities in order', function () {
    $brand = Brand::factory()->create();
    $otherBrand = Brand::factory()->create();
    $category = Category::factory()->create();
    $otherCategory = Category::factory()->create();
    $matches = collect();
    for ($i = 1; $i <= 17; $i++) {
        $product = Product::factory()->create(['name' => sprintf('Mint %02d', $i), 'status' => 'active', 'brand_id' => $brand->id]);
        $product->categories()->attach($category);
        $matches->push($product);
    }
    $wrongName = Product::factory()->create(['name' => 'Other', 'brand_id' => $brand->id, 'status' => 'active']);
    $wrongName->categories()->attach($category);
    $wrongStatus = Product::factory()->inactive()->create(['name' => 'Mint inactive', 'brand_id' => $brand->id]);
    $wrongStatus->categories()->attach($category);
    $wrongBrand = Product::factory()->create(['name' => 'Mint wrong brand', 'brand_id' => $otherBrand->id, 'status' => 'active']);
    $wrongBrand->categories()->attach($category);
    $wrongCategory = Product::factory()->create(['name' => 'Mint wrong category', 'brand_id' => $brand->id, 'status' => 'active']);
    $wrongCategory->categories()->attach($otherCategory);

    $this->actingAs(productIndexViewer())->get(route('products', [
        'filter' => 'Mint', 'status' => 'active', 'brand_id' => $brand->id,
        'category_id' => $category->id, 'order_by' => 'name', 'order_direction' => 'desc',
        'per_page' => 15, 'page' => 2,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Products/Index')
        ->has('products.data', 2)
        ->where('products.data.0.id', $matches[1]->id)
        ->where('products.data.1.id', $matches[0]->id)
        ->where('products.meta.current_page', 2)
        ->where('products.meta.last_page', 2)
        ->where('products.meta.per_page', 15)
        ->where('products.meta.total', 17)
        ->where('filters.filter', 'Mint')
        ->where('filters.status', 'active')
        ->where('filters.brand_id', $brand->id)
        ->where('filters.category_id', $category->id)
        ->where('filters.order_by', 'name')
        ->where('filters.order_direction', 'desc')
        ->where('filters.per_page', 15)
    );
});

it('sorts by each supported key and normalizes unknown sort and direction', function (string $key, string $direction, string $effectiveKey, string $effectiveDirection, bool $firstIsA) {
    $a = Product::factory()->create(['name' => 'Alpha', 'status' => 'active', 'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00']);
    $b = Product::factory()->create(['name' => 'Zulu', 'status' => 'inactive', 'created_at' => '2025-01-01 00:00:00', 'updated_at' => '2025-01-01 00:00:00']);

    $this->actingAs(productIndexViewer())->get(route('products', [
        'order_by' => $key, 'order_direction' => $direction, 'per_page' => 15,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('products.data', 2)
        ->where('products.data.0.id', $firstIsA ? $a->id : $b->id)
        ->where('products.data.1.id', $firstIsA ? $b->id : $a->id)
        ->where('filters.order_by', $effectiveKey)
        ->where('filters.order_direction', $effectiveDirection)
    );
})->with([
    'name' => ['name', 'desc', 'name', 'desc', false],
    'status' => ['status', 'desc', 'status', 'desc', false],
    'created' => ['created_at', 'desc', 'created_at', 'desc', false],
    'updated' => ['updated_at', 'desc', 'updated_at', 'desc', false],
    'unknown column and direction' => ['unknown', 'sideways', 'created_at', 'asc', true],
]);

it('preserves the all, active, inactive and only-deleted archived filters', function (string $status, array $expectedNames) {
    Product::factory()->create(['name' => 'Live active', 'status' => 'active']);
    Product::factory()->create(['name' => 'Live inactive', 'status' => 'inactive']);
    $deleted = Product::factory()->create(['name' => 'Deleted active', 'status' => 'active']);
    $deleted->delete();

    $this->actingAs(productIndexViewer())->get(route('products', ['status' => $status, 'per_page' => 15]))
        ->assertOk()->assertInertia(function (Assert $page) use ($expectedNames, $status) {
            $page->has('products.data', count($expectedNames))
                ->where('filters.status', $status);
            foreach ($expectedNames as $index => $name) {
                $page->where("products.data.{$index}.name", $name);
            }
        });
})->with([
    'all includes deleted' => ['all', ['Deleted active', 'Live active', 'Live inactive']],
    'active excludes deleted' => ['active', ['Live active']],
    'inactive excludes deleted' => ['inactive', ['Live inactive']],
    'archived means deleted' => ['archived', ['Deleted active']],
]);

it('returns simple and configured variant facts and nullable absent price bounds', function () {
    $simple = Product::factory()->create(['name' => 'A simple']);
    $default = ProductVariant::factory()->create(['product_id' => $simple->id, 'identifier' => 'SIMPLE-1', 'price' => 0, 'stock' => 3, 'status' => 'active']);
    $configured = Product::factory()->create(['name' => 'B configured']);
    $variant = ProductVariant::factory()->create(['product_id' => $configured->id, 'identifier' => 'MINT-1', 'price' => 12.5, 'stock' => 7, 'status' => 'inactive']);
    $option = ProductOption::factory()->create(['product_id' => $configured->id, 'name' => 'Flavor']);
    $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'Mint']);
    $variant->values()->attach($value);
    $empty = Product::factory()->create(['name' => 'C no variants']);

    $this->actingAs(productIndexViewer())->get(route('products', ['per_page' => 15]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('products.data', 3)
        ->where('products.data.0.id', $simple->id)
        ->where('products.data.0.variants_count', 1)
        ->where('products.data.0.variants.0.id', $default->id)
        ->where('products.data.0.variants.0.identifier', 'SIMPLE-1')
        ->where('products.data.0.variants.0.option_values', [])
        ->where('products.data.0.variants.0.status', 'active')
        ->where('products.data.0.variants.0.price', 0)
        ->where('products.data.0.variants.0.stock', 3)
        ->where('products.data.0.price_min', 0)
        ->where('products.data.0.price_max', 0)
        ->where('products.data.0.stock', 3)
        ->where('products.data.1.id', $configured->id)
        ->where('products.data.1.variants_count', 1)
        ->where('products.data.1.variants.0.id', $variant->id)
        ->where('products.data.1.variants.0.identifier', 'MINT-1')
        ->where('products.data.1.variants.0.option_values', [['option_name' => 'Flavor', 'value' => 'Mint']])
        ->where('products.data.1.variants.0.status', 'inactive')
        ->where('products.data.1.variants.0.price', 12.5)
        ->where('products.data.1.variants.0.stock', 7)
        ->where('products.data.1.price_min', 12.5)
        ->where('products.data.1.price_max', 12.5)
        ->where('products.data.1.stock', 7)
        ->where('products.data.2.id', $empty->id)
        ->where('products.data.2.variants_count', 0)
        ->where('products.data.2.variants', [])
        ->where('products.data.2.price_min', null)
        ->where('products.data.2.price_max', null)
        ->where('products.data.2.stock', 0)
        );
});
