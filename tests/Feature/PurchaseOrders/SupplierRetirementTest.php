<?php

declare(strict_types=1);

use App\Enums\PurchaseOrderStatus;
use App\Enums\RolesEnum;
use App\Models\Catalog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderProduct;
use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;

/** @return array{admin: User, vendor: Vendor, variant: ProductVariant, unit: ProductVariantUnit, offer: Catalog} */
function supplierRetirementPurchaseFixture(string $status = 'active'): array
{
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);
    $vendor = Vendor::factory()->create(['status' => $status]);
    $variant = ProductVariant::factory()->for(Product::factory())->create(['has_expiration' => false]);
    $unit = ProductVariantUnit::query()->create([
        'product_variant_id' => $variant->id,
        'type' => 'purchase',
        'name' => 'Box',
        'conversion_factor' => 10,
        'status' => 'active',
        'sort_order' => 1,
    ]);
    $offer = Catalog::factory()->create([
        'vendor_id' => $vendor->id,
        'product_variant_id' => $variant->id,
        'unit_id' => $unit->id,
        'status' => 'active',
        'price' => '75.25',
        'minimum_order_quantity' => 2,
        'payment_terms' => 'credit',
        'lead_time_days' => 3,
    ]);

    return compact('admin', 'vendor', 'variant', 'unit', 'offer');
}

/** @return array{vendor_id: int, order_date: string, expected_arrival_date: string, discount_type: string, discount_value: string, items: list<array{catalog_id: int, product_variant_id: int, unit_id: int, quantity: int, price: string}>} */
function supplierRetirementPurchasePayload(Catalog $offer): array
{
    return [
        'vendor_id' => $offer->vendor_id,
        'order_date' => '2026-06-01',
        'expected_arrival_date' => '2026-06-04',
        'discount_type' => 'flat',
        'discount_value' => '5.25',
        'items' => [[
            'catalog_id' => $offer->id,
            'product_variant_id' => $offer->product_variant_id,
            'unit_id' => $offer->unit_id ?? throw new LogicException('The retirement fixture requires a purchase unit.'),
            'quantity' => 2,
            'price' => '75.25',
        ]],
    ];
}

it('rejects a new purchase for a retired supplier even when its offer is active', function (string $surface, string $status) {
    ['admin' => $admin, 'offer' => $offer] = supplierRetirementPurchaseFixture($status);
    $payload = supplierRetirementPurchasePayload($offer);

    $this->actingAs($admin);
    if ($surface === 'web') {
        $this->from(route('purchase-orders.create'))
            ->post(route('purchase-orders.store'), $payload)
            ->assertRedirect(route('purchase-orders.create'))
            ->assertSessionHasErrors('vendor_id');
    } else {
        $this->postJson(route('api.v1.purchase-orders.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('vendor_id');
    }

    expect(PurchaseOrder::query()->count())->toBe(0)
        ->and(PurchaseOrderProduct::query()->count())->toBe(0);
})->with(['web', 'api'])->with(['inactive', 'archived']);

it('still creates a draft purchase and its line for an active supplier', function (string $surface) {
    ['admin' => $admin, 'vendor' => $vendor, 'offer' => $offer] = supplierRetirementPurchaseFixture();
    $payload = supplierRetirementPurchasePayload($offer);

    $this->actingAs($admin);
    if ($surface === 'web') {
        $response = $this->post(route('purchase-orders.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Purchase order created successfully.');
    } else {
        $response = $this->postJson(route('api.v1.purchase-orders.store'), $payload)
            ->assertCreated();
    }

    $order = PurchaseOrder::query()->sole();
    $line = PurchaseOrderProduct::query()->sole();
    expect($order->vendor_id)->toBe($vendor->id)
        ->and($order->status)->toBe(PurchaseOrderStatus::DRAFT)
        ->and($order->total)->toBe('145.25')
        ->and($line->purchase_order_id)->toBe($order->id)
        ->and($line->catalog_id)->toBe($offer->id)
        ->and($line->product_variant_id)->toBe($offer->product_variant_id)
        ->and($line->unit_id)->toBe($offer->unit_id)
        ->and($line->quantity)->toBe('2.0000')
        ->and($line->price)->toBe('75.25');

    if ($surface === 'web') {
        $response->assertRedirect(route('purchase-orders.show', $order));
    } else {
        $response->assertJsonPath('data.id', $order->id)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.line_items.0.id', $line->id)
            ->assertJsonCount(1, 'data.line_items');
    }
})->with(['web', 'api']);

it('still rejects a purchase whose offer does not match the supplier, variant, or purchase unit', function (string $surface, string $mismatch) {
    ['admin' => $admin, 'variant' => $variant, 'offer' => $offer] = supplierRetirementPurchaseFixture();
    $payload = supplierRetirementPurchasePayload($offer);

    if ($mismatch === 'supplier') {
        $payload['vendor_id'] = Vendor::factory()->create()->id;
        $field = 'items.0.catalog_id';
    } elseif ($mismatch === 'variant') {
        $payload['items'][0]['product_variant_id'] = ProductVariant::factory()->for(Product::factory())->create()->id;
        $field = 'items.0.product_variant_id';
    } else {
        $otherUnit = ProductVariantUnit::query()->create([
            'product_variant_id' => $variant->id,
            'type' => 'purchase',
            'name' => 'Pack',
            'conversion_factor' => 5,
            'status' => 'active',
            'sort_order' => 2,
        ]);
        $payload['items'][0]['unit_id'] = $otherUnit->id;
        $field = 'items.0.unit_id';
    }

    $this->actingAs($admin);
    if ($surface === 'web') {
        $this->from(route('purchase-orders.create'))
            ->post(route('purchase-orders.store'), $payload)
            ->assertRedirect(route('purchase-orders.create'))
            ->assertSessionHasErrors($field);
    } else {
        $this->postJson(route('api.v1.purchase-orders.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    expect(PurchaseOrder::query()->count())->toBe(0)
        ->and(PurchaseOrderProduct::query()->count())->toBe(0);
})->with(['web', 'api'])->with(['supplier', 'variant', 'purchase unit']);

it('completes an existing purchase at its saved price and terms after offer changes and supplier retirement', function (string $status) {
    ['admin' => $admin, 'vendor' => $vendor, 'offer' => $offer] = supplierRetirementPurchaseFixture();
    $store = Store::factory()->create(['status' => 'active']);
    $admin->stores()->attach($store);
    $payload = supplierRetirementPurchasePayload($offer);

    $this->actingAs($admin)
        ->post(route('purchase-orders.store'), $payload)
        ->assertSessionHasNoErrors();
    $order = PurchaseOrder::query()->sole();
    $line = $order->lineItems()->sole();

    $this->put(route('vendors.catalog.update', [$vendor, $offer]), [
        'vendor_id' => $vendor->id,
        'product_variant_id' => $offer->product_variant_id,
        'unit_id' => $offer->unit_id,
        'status' => 'active',
        'price' => '91.50',
        'minimum_order_quantity' => 5,
        'payment_terms' => 'immediate',
        'lead_time_days' => 8,
    ])->assertRedirect(route('vendors.catalog', $vendor))->assertSessionHasNoErrors();

    $this->put(route('vendors.update', $vendor), [
        'fullname' => $vendor->fullname,
        'status' => $status,
    ])->assertRedirect(route('vendors'))->assertSessionHasNoErrors();

    expect($vendor->refresh()->status)->toBe($status)
        ->and($offer->refresh()->price)->toBe('91.50')
        ->and($offer->minimum_order_quantity)->toBe(5)
        ->and($offer->payment_terms)->toBe('immediate')
        ->and($offer->lead_time_days)->toBe(8);

    $this->from(route('purchase-orders.show', $order))
        ->patch(route('purchase-orders.approve', $order))
        ->assertRedirect(route('purchase-orders.show', $order))
        ->assertSessionHasNoErrors();

    $response = $this->post(route('reception-orders.store'), [
        'purchase_order_id' => $order->id,
        'store_id' => $store->id,
        'items' => [[
            'purchase_order_item_id' => $line->id,
            'batches' => [['purchase_unit_quantity' => 2, 'loose_unit_quantity' => 0]],
        ]],
    ])->assertSessionHasNoErrors();
    $receipt = $order->receptionOrders()->sole();
    $response->assertRedirect(route('reception-orders.show', $receipt));

    $this->patch(route('reception-orders.complete', $receipt))
        ->assertRedirect(route('reception-orders.show', $receipt))
        ->assertSessionHasNoErrors();

    $this->getJson(route('api.v1.purchase-orders.show', $order))
        ->assertOk()
        ->assertJsonPath('data.vendor_id', $vendor->id)
        ->assertJsonPath('data.status', 'closed')
        ->assertJsonPath('data.receipt_status', 'fully_received')
        ->assertJsonPath('data.expected_arrival_date', '2026-06-04')
        ->assertJsonPath('data.discount_type', 'flat')
        ->assertJsonPath('data.discount_value', 5.25)
        ->assertJsonPath('data.total', 145.25)
        ->assertJsonCount(1, 'data.line_items')
        ->assertJsonPath('data.line_items.0.id', $line->id)
        ->assertJsonPath('data.line_items.0.catalog_id', $offer->id)
        ->assertJsonPath('data.line_items.0.product_variant_id', $offer->product_variant_id)
        ->assertJsonPath('data.line_items.0.unit_id', $offer->unit_id)
        ->assertJsonPath('data.line_items.0.quantity', 2)
        ->assertJsonPath('data.line_items.0.received_quantity', 2)
        ->assertJsonPath('data.line_items.0.price', 75.25)
        ->assertJsonPath('data.line_items.0.total', 150.5);
})->with(['inactive', 'archived']);
