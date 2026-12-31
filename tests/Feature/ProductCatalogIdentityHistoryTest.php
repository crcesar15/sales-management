<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\PurchaseOrderStatus;
use App\Models\Brand;
use App\Models\Catalog;
use App\Models\Category;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\ProductVariantUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderProduct;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

function catalogHistoryActor(PermissionsEnum ...$permissions): User
{
    $user = User::factory()->create();
    foreach ($permissions as $permission) {
        $user->givePermissionTo($permission);
    }

    return $user;
}

function catalogHistoryProduct(): Product
{
    $product = Product::factory()->create([
        'name' => 'Historical catalog product',
        'brand_id' => Brand::factory()->create()->id,
        'measurement_unit_id' => MeasurementUnit::factory()->create()->id,
    ]);
    $product->categories()->attach(Category::factory()->create());

    return $product;
}

/** @return array{PurchaseOrder, PurchaseOrderProduct, ProductVariantUnit} */
function catalogHistoryPurchase(ProductVariant $variant, PurchaseOrderStatus $status): array
{
    $vendor = Vendor::factory()->create();
    $unit = ProductVariantUnit::query()->create([
        'product_variant_id' => $variant->id,
        'type' => 'purchase',
        'name' => 'Case',
        'conversion_factor' => 12,
        'status' => 'active',
        'sort_order' => 1,
    ]);
    $catalog = Catalog::factory()->create([
        'vendor_id' => $vendor->id,
        'product_variant_id' => $variant->id,
        'unit_id' => $unit->id,
        'minimum_order_quantity' => 1,
        'status' => 'active',
    ]);
    $order = PurchaseOrder::factory()->create(['vendor_id' => $vendor->id, 'status' => $status->value]);
    $line = PurchaseOrderProduct::query()->create([
        'purchase_order_id' => $order->id,
        'product_variant_id' => $variant->id,
        'catalog_id' => $catalog->id,
        'unit_id' => $unit->id,
        'quantity' => 2,
        'price' => 30,
        'total' => 60,
    ]);

    return [$order, $line, $unit];
}

it('protects a product brand and base unit when a sibling has a saved purchase', function (PurchaseOrderStatus $status, string $field) {
    $product = catalogHistoryProduct();
    $referenced = ProductVariant::factory()->for($product)->create();
    $sibling = ProductVariant::factory()->for($product)->create();
    [$order, $line, $unit] = catalogHistoryPurchase($referenced, $status);
    $originalBrand = $product->brand_id;
    $originalUnit = $product->measurement_unit_id;
    $newValue = $field === 'brand_id' ? Brand::factory()->create()->id : MeasurementUnit::factory()->create()->id;

    actingAs(catalogHistoryActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->from(route('products.edit', $product))
        ->put(route('products.update', $product), [$field => $newValue])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors();

    expect($product->refresh()->brand_id)->toBe($originalBrand)
        ->and($product->measurement_unit_id)->toBe($originalUnit)
        ->and($sibling->refresh()->product_id)->toBe($product->id)
        ->and($line->refresh()->product_variant_id)->toBe($referenced->id)
        ->and($line->unit_id)->toBe($unit->id)
        ->and($order->refresh()->status)->toBe($status);
})->with([
    'draft protects brand' => [PurchaseOrderStatus::DRAFT, 'brand_id'],
    'draft protects unit' => [PurchaseOrderStatus::DRAFT, 'measurement_unit_id'],
    'cancelled protects brand' => [PurchaseOrderStatus::CANCELLED, 'brand_id'],
    'cancelled protects unit' => [PurchaseOrderStatus::CANCELLED, 'measurement_unit_id'],
]);

it('shows a corrected product name on the original saved purchase reference', function () {
    $product = catalogHistoryProduct();
    $variant = ProductVariant::factory()->for($product)->create();
    [$order, $line] = catalogHistoryPurchase($variant, PurchaseOrderStatus::DRAFT);
    $actor = catalogHistoryActor(PermissionsEnum::PRODUCTS_MANAGE, PermissionsEnum::PURCHASE_ORDERS_VIEW);

    actingAs($actor)->put(route('products.update', $product), ['name' => 'Corrected catalog label'])
        ->assertSessionHasNoErrors();

    actingAs($actor)->get(route('purchase-orders.show', $order))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('PurchaseOrders/Show/Index')
            ->where('purchaseOrder.line_items.0.product_variant_id', $variant->id)
            ->where('purchaseOrder.line_items.0.product_variant.product.name', 'Corrected catalog label')
        );
    expect($line->refresh()->product_variant_id)->toBe($variant->id)
        ->and($variant->refresh()->product_id)->toBe($product->id);
});

it('allows pre-operation brand and base unit corrections without recalculating unit factors', function () {
    $product = catalogHistoryProduct();
    $variant = ProductVariant::factory()->for($product)->create();
    $unit = ProductVariantUnit::query()->create([
        'product_variant_id' => $variant->id, 'type' => 'purchase', 'name' => 'Case',
        'conversion_factor' => 12, 'status' => 'active', 'sort_order' => 1,
    ]);
    $vendor = Vendor::factory()->create();
    Catalog::factory()->create([
        'vendor_id' => $vendor->id, 'product_variant_id' => $variant->id, 'unit_id' => $unit->id,
        'minimum_order_quantity' => 1, 'status' => 'active',
    ]);
    $brand = Brand::factory()->create();
    $base = MeasurementUnit::factory()->create();

    actingAs(catalogHistoryActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put(route('products.update', $product), ['brand_id' => $brand->id, 'measurement_unit_id' => $base->id])
        ->assertSessionHasNoErrors();

    expect($product->refresh()->brand_id)->toBe($brand->id)
        ->and($product->measurement_unit_id)->toBe($base->id)
        ->and($unit->refresh()->conversion_factor)->toBe(12);
});

it('rejects generating variant combinations when the default has an additional purchase unit', function () {
    $product = catalogHistoryProduct();
    $variant = ProductVariant::factory()->for($product)->create();
    $unit = ProductVariantUnit::query()->create([
        'product_variant_id' => $variant->id, 'type' => 'purchase', 'name' => 'Case',
        'conversion_factor' => 12, 'status' => 'active', 'sort_order' => 1,
    ]);

    actingAs(catalogHistoryActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->from(route('products.edit', $product))
        ->post(route('variant.generate', $product), ['options' => [['name' => 'Size', 'values' => ['S', 'M']]]])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors();

    expect($product->variants()->count())->toBe(1)
        ->and($product->options()->count())->toBe(0)
        ->and($variant->values()->count())->toBe(0)
        ->and($unit->refresh()->conversion_factor)->toBe(12);
});

it('rejects a manual combination containing an option value from another product', function () {
    $product = catalogHistoryProduct();
    $option = ProductOption::factory()->create(['product_id' => $product->id]);
    ProductOptionValue::factory()->create(['product_option_id' => $option->id]);
    $otherOption = ProductOption::factory()->create(['product_id' => Product::factory()->create()->id]);
    $foreign = ProductOptionValue::factory()->create(['product_option_id' => $otherOption->id]);

    actingAs(catalogHistoryActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->post(route('variant.store', $product), ['option_value_ids' => [$foreign->id]])
        ->assertSessionHasErrors('option_value_ids');

    expect($product->variants()->count())->toBe(0);
    $this->assertDatabaseMissing('product_variant_option_values', ['product_option_value_id' => $foreign->id]);
});

it('finds an eligible uncoded variant by product name through the retained lookup', function () {
    $product = catalogHistoryProduct();
    $variant = ProductVariant::factory()->for($product)->create(['identifier' => null, 'barcode' => null, 'status' => 'active']);

    actingAs(User::factory()->create(), 'sanctum')
        ->getJson(route('api.v1.variants.search', ['filter' => $product->name]))
        ->assertSuccessful()
        ->assertJsonPath('data.0.id', $variant->id)
        ->assertJsonPath('data.0.identifier', null)
        ->assertJsonPath('data.0.barcode', null);
});

it('allows an otherwise eligible uncoded variant on a purchase order', function () {
    $product = catalogHistoryProduct();
    $variant = ProductVariant::factory()->for($product)->create(['identifier' => null, 'barcode' => null, 'status' => 'active']);
    [$existingOrder, $existingLine, $unit] = catalogHistoryPurchase($variant, PurchaseOrderStatus::DRAFT);
    $actor = catalogHistoryActor(PermissionsEnum::PURCHASE_ORDERS_CREATE);

    actingAs($actor)->post(route('purchase-orders.store'), [
        'vendor_id' => $existingOrder->vendor_id,
        'order_date' => now()->toDateString(),
        'items' => [[
            'catalog_id' => $existingLine->catalog_id,
            'product_variant_id' => $variant->id,
            'unit_id' => $unit->id,
            'quantity' => 2,
            'price' => 30,
        ]],
    ])->assertSessionHasNoErrors();

    expect(PurchaseOrderProduct::query()->where('product_variant_id', $variant->id)->count())->toBe(2)
        ->and($variant->refresh()->identifier)->toBeNull()
        ->and($variant->barcode)->toBeNull();
});

it('preserves a saved purchase reference when an archived product is recoverably deleted', function () {
    $product = catalogHistoryProduct();
    $variant = ProductVariant::factory()->for($product)->create(['status' => 'archived', 'barcode' => 'RETIRED-CODE']);
    [$order, $line] = catalogHistoryPurchase($variant, PurchaseOrderStatus::CANCELLED);
    $actor = catalogHistoryActor(PermissionsEnum::PRODUCTS_MANAGE, PermissionsEnum::PURCHASE_ORDERS_VIEW);

    actingAs($actor)->delete(route('products.destroy', $product))->assertRedirect();
    $this->assertSoftDeleted('products', ['id' => $product->id]);
    expect($variant->refresh()->product_id)->toBe($product->id)
        ->and($variant->status)->toBe('archived')
        ->and($variant->barcode)->toBe('RETIRED-CODE')
        ->and($line->refresh()->product_variant_id)->toBe($variant->id);

    actingAs($actor)->get(route('purchase-orders.show', $order))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('PurchaseOrders/Show/Index')
            ->where('purchaseOrder.line_items.0.product_variant_id', $variant->id)
            ->where('purchaseOrder.line_items.0.product_variant.id', $variant->id)
        );
});

it('preserves an existing image when a colliding product edit requests its removal', function () {
    Storage::fake('public');
    config(['media-library.disk_name' => 'public']);
    $reserved = catalogHistoryProduct();
    $candidate = Product::factory()->create([
        'name' => 'Different product',
        'brand_id' => $reserved->brand_id,
        'measurement_unit_id' => $reserved->measurement_unit_id,
    ]);
    $candidate->categories()->attach(Category::factory()->create());
    $media = $candidate->addMedia(UploadedFile::fake()->image('existing.jpg'))->toMediaCollection('images');
    $path = $media->getPathRelativeToRoot();
    Storage::disk('public')->assertExists($path);

    actingAs(catalogHistoryActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put(route('products.update', $candidate), ['name' => $reserved->name, 'remove_media_ids' => [$media->id]])
        ->assertSessionHasErrors('name');

    expect($candidate->refresh()->name)->toBe('Different product')
        ->and($candidate->getMedia('images')->pluck('id')->all())->toContain($media->id);
    Storage::disk('public')->assertExists($path);
});

it('rejects a description-only edit when an existing required field remains missing', function (string $field) {
    $brand = Brand::factory()->create();
    $base = MeasurementUnit::factory()->create();
    $category = Category::factory()->create();
    $product = Product::factory()->create([
        'name' => 'Incomplete historical product',
        'description' => 'Original description',
        'brand_id' => $field === 'brand_id' ? null : $brand->id,
        'measurement_unit_id' => $field === 'measurement_unit_id' ? null : $base->id,
    ]);
    if ($field !== 'categories_ids') {
        $product->categories()->attach($category);
    }
    $variant = ProductVariant::factory()->for($product)->create();
    [$order, $line, $unit] = catalogHistoryPurchase($variant, PurchaseOrderStatus::DRAFT);
    $originalBrand = $product->brand_id;
    $originalBase = $product->measurement_unit_id;
    $originalCategories = $product->categories()->pluck('categories.id')->all();
    $originalCatalog = $line->catalog_id;

    actingAs(catalogHistoryActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->from(route('products.edit', $product))
        ->put(route('products.update', $product), ['description' => 'Corrected description'])
        ->assertRedirect(route('products.edit', $product))
        ->assertSessionHasErrors($field);

    expect($product->refresh()->description)->toBe('Original description')
        ->and($product->brand_id)->toBe($originalBrand)
        ->and($product->measurement_unit_id)->toBe($originalBase)
        ->and($product->categories()->pluck('categories.id')->all())->toBe($originalCategories)
        ->and($variant->refresh()->product_id)->toBe($product->id)
        ->and($line->refresh()->purchase_order_id)->toBe($order->id)
        ->and($line->product_variant_id)->toBe($variant->id)
        ->and($line->catalog_id)->toBe($originalCatalog)
        ->and($line->unit_id)->toBe($unit->id)
        ->and($unit->refresh()->conversion_factor)->toBe(12)
        ->and($order->refresh()->status)->toBe(PurchaseOrderStatus::DRAFT);
})->with([
    'missing brand' => 'brand_id',
    'missing base unit' => 'measurement_unit_id',
    'missing category' => 'categories_ids',
]);

it('saves a category and description together on an otherwise complete product with a saved purchase', function () {
    $brand = Brand::factory()->create();
    $base = MeasurementUnit::factory()->create();
    $category = Category::factory()->create();
    $product = Product::factory()->create([
        'name' => 'Incomplete historical product',
        'description' => 'Original description',
        'brand_id' => $brand->id,
        'measurement_unit_id' => $base->id,
    ]);
    $variant = ProductVariant::factory()->for($product)->create();
    [$order, $line, $unit] = catalogHistoryPurchase($variant, PurchaseOrderStatus::DRAFT);
    $originalCatalog = $line->catalog_id;
    expect($product->categories()->count())->toBe(0);

    actingAs(catalogHistoryActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put(route('products.update', $product), [
            'description' => 'Corrected description',
            'categories_ids' => [$category->id],
        ])->assertSessionHasNoErrors();

    expect($product->refresh()->description)->toBe('Corrected description')
        ->and($product->brand_id)->toBe($brand->id)
        ->and($product->measurement_unit_id)->toBe($base->id)
        ->and($product->categories()->pluck('categories.id')->all())->toBe([$category->id])
        ->and($variant->refresh()->product_id)->toBe($product->id)
        ->and($line->refresh()->purchase_order_id)->toBe($order->id)
        ->and($line->product_variant_id)->toBe($variant->id)
        ->and($line->catalog_id)->toBe($originalCatalog)
        ->and($line->unit_id)->toBe($unit->id)
        ->and($unit->refresh()->conversion_factor)->toBe(12)
        ->and($order->refresh()->status)->toBe(PurchaseOrderStatus::DRAFT);
});

it('accepts a description-only edit on a complete product with a saved purchase', function () {
    $product = catalogHistoryProduct();
    $product->update(['description' => 'Original description']);
    $originalBrand = $product->brand_id;
    $originalBase = $product->measurement_unit_id;
    $originalCategories = $product->categories()->pluck('categories.id')->all();
    $variant = ProductVariant::factory()->for($product)->create();
    [$order, $line, $unit] = catalogHistoryPurchase($variant, PurchaseOrderStatus::DRAFT);

    actingAs(catalogHistoryActor(PermissionsEnum::PRODUCTS_MANAGE))
        ->put(route('products.update', $product), ['description' => 'Corrected description'])
        ->assertSessionHasNoErrors();

    expect($product->refresh()->description)->toBe('Corrected description')
        ->and($product->brand_id)->toBe($originalBrand)
        ->and($product->measurement_unit_id)->toBe($originalBase)
        ->and($product->categories()->pluck('categories.id')->all())->toBe($originalCategories)
        ->and($line->refresh()->purchase_order_id)->toBe($order->id)
        ->and($line->product_variant_id)->toBe($variant->id)
        ->and($line->unit_id)->toBe($unit->id)
        ->and($unit->refresh()->conversion_factor)->toBe(12);
});
