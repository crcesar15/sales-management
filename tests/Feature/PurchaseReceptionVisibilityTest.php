<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\PurchaseOrderStatus;
use App\Models\Catalog;
use App\Models\Product;
use App\Models\ProductOption;
use App\Models\ProductOptionValue;
use App\Models\ProductVariant;
use App\Models\ProductVariantUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderProduct;
use App\Models\ReceptionOrder;
use App\Models\ReceptionOrderBatchAllocation;
use App\Models\ReceptionOrderProduct;
use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ReceptionOrderService;

/** @return array{owner: User, vendor: Vendor, variant: ProductVariant, unit: ProductVariantUnit, catalog: Catalog, purchase: PurchaseOrder, line: PurchaseOrderProduct, a: Store, b: Store, receipts: list<ReceptionOrder>} */
function visibilityFixture(): array
{
    $owner = User::factory()->create();
    $vendor = Vendor::factory()->create();
    $variant = ProductVariant::factory()->for(Product::factory())->create(['has_expiration' => false]);
    $unit = ProductVariantUnit::create(['product_variant_id' => $variant->id, 'type' => 'purchase', 'name' => 'Single', 'conversion_factor' => 1, 'status' => 'active']);
    $catalog = Catalog::factory()->create(['vendor_id' => $vendor->id, 'product_variant_id' => $variant->id, 'unit_id' => $unit->id]);
    $purchase = PurchaseOrder::factory()->create(['user_id' => $owner->id, 'vendor_id' => $vendor->id, 'status' => PurchaseOrderStatus::APPROVED]);
    $line = PurchaseOrderProduct::create(['purchase_order_id' => $purchase->id, 'product_variant_id' => $variant->id, 'catalog_id' => $catalog->id, 'unit_id' => $unit->id, 'quantity' => 10, 'price' => 10, 'total' => 100]);
    $a = Store::factory()->create(['name' => 'Visibility Alpha', 'status' => 'active']);
    $b = Store::factory()->create(['name' => 'Visibility Bravo', 'status' => 'active']);
    $owner->stores()->attach([$a->id, $b->id]);
    $owner->givePermissionTo(PermissionsEnum::RECEPTION_ORDERS_CREATE);
    $owner->givePermissionTo(PermissionsEnum::RECEPTION_ORDERS_MANAGE);
    $service = app(ReceptionOrderService::class);
    $receipts = [];
    foreach ([[$a, 2, 'VISIBLE-ALPHA'], [$b, 3, 'HIDDEN-BRAVO-COMPLETED'], [$b, 4, 'HIDDEN-BRAVO-PENDING']] as [$store, $quantity, $marker]) {
        $receipt = $service->create([
            'purchase_order_id' => $purchase->id,
            'store_id' => $store->id,
            'notes' => $marker,
            'items' => [['purchase_order_item_id' => $line->id, 'batches' => [['purchase_unit_quantity' => $quantity, 'loose_unit_quantity' => 0, 'batch_identifier' => $marker]]]],
        ], $owner);
        if ($quantity !== 4) {
            $service->complete($receipt, $owner);
        }
        $receipts[] = $receipt;
    }

    return compact('owner', 'vendor', 'variant', 'unit', 'catalog', 'purchase', 'line', 'a', 'b', 'receipts');
}

/**
 * @param  list<Store>  $stores
 * @param  list<PermissionsEnum>  $permissions
 */
function visibilityActor(array $stores, array $permissions): User
{
    $user = User::factory()->create();
    $user->stores()->attach(array_map(fn (Store $store) => $store->id, $stores));
    foreach ($permissions as $permission) {
        $user->givePermissionTo($permission);
    }

    return $user;
}

/**
 * Check known reception identity-bearing relationships wherever they occur in a selector.
 * The correction target is the only reception identity allowed in edit.
 *
 * @param  array<array-key, mixed>  $node
 * @param  list<int>  $receptionIds
 * @param  list<int>  $itemIds
 * @param  list<int>  $allocationIds
 */
function selectorContainsOnlyReception(array $node, array $receptionIds, array $itemIds, array $allocationIds): bool
{
    foreach ($node as $key => $value) {
        if ($key === 'reception_order_id' && $value !== null && ! in_array($value, $receptionIds, true)) {
            return false;
        }
        if ($key === 'reception_order_product_id' && $value !== null && ! in_array($value, $itemIds, true)) {
            return false;
        }
        if (in_array($key, ['reception_orders', 'receptionOrders', 'reception_order_items', 'receptionOrderItems', 'batch_allocations', 'batchAllocations'], true) && is_array($value)) {
            $allowed = match ($key) {
                'reception_orders', 'receptionOrders' => $receptionIds,
                'reception_order_items', 'receptionOrderItems' => $itemIds,
                default => $allocationIds,
            };
            foreach ($value as $record) {
                if (! is_array($record) || ! isset($record['id']) || ! in_array($record['id'], $allowed, true)) {
                    return false;
                }
            }
        }
        if (in_array($key, ['reception_order', 'receptionOrder'], true) && is_array($value) && (! isset($value['id']) || ! in_array($value['id'], $receptionIds, true))) {
            return false;
        }
        if (is_array($value) && ! selectorContainsOnlyReception($value, $receptionIds, $itemIds, $allocationIds)) {
            return false;
        }
    }

    return true;
}

it('keeps global purchase progress while limiting purchase history and line relationships', function () {
    $f = visibilityFixture();
    $actor = visibilityActor([$f['a']], [PermissionsEnum::PURCHASE_ORDERS_VIEW, PermissionsEnum::RECEPTION_ORDERS_VIEW]);
    $response = $this->actingAs($actor)->get(route('purchase-orders.show', $f['purchase']));
    $response->assertOk()->assertInertia(fn ($page) => $page
        ->component('PurchaseOrders/Show/Index')
        ->where('purchaseOrder.id', $f['purchase']->id)
        ->where('purchaseOrder.line_items.0.received_quantity', fn ($value) => (float) $value === 5.0)
        ->where('purchaseOrder.line_items.0.remaining_quantity', fn ($value) => (float) $value === 5.0)
        ->has('purchaseOrder.reception_orders', 1)
        ->where('purchaseOrder.reception_orders.0.id', $f['receipts'][0]->id)
        ->has('purchaseOrder.line_items.0.reception_order_items', 1)
        ->where('purchaseOrder.line_items.0.reception_order_items.0.reception_order_id', $f['receipts'][0]->id));
    $response->assertDontSee('HIDDEN-BRAVO-COMPLETED')->assertDontSee('HIDDEN-BRAVO-PENDING')->assertDontSee('Visibility Bravo');
});

it('does not expose any reception history to a purchase viewer without reception view', function () {
    $f = visibilityFixture();
    $actor = visibilityActor([$f['a']], [PermissionsEnum::PURCHASE_ORDERS_VIEW]);
    $response = $this->actingAs($actor)->get(route('purchase-orders.show', $f['purchase']));
    $response->assertOk()->assertInertia(fn ($page) => $page
        ->where('purchaseOrder.id', $f['purchase']->id)
        ->where('purchaseOrder.line_items.0.received_quantity', fn ($value) => (float) $value === 5.0)
        ->where('purchaseOrder.line_items.0.remaining_quantity', fn ($value) => (float) $value === 5.0)
        ->where('purchaseOrder', fn ($purchase) => empty(data_get($purchase, 'reception_orders')) && empty(data_get($purchase, 'line_items.0.reception_order_items'))));
    $response->assertDontSee('VISIBLE-ALPHA')->assertDontSee('HIDDEN-BRAVO-COMPLETED')->assertDontSee('HIDDEN-BRAVO-PENDING');
});

it('keeps global availability in preparation and excludes the edited reservation without exposing other identities', function () {
    $f = visibilityFixture();
    $creator = visibilityActor([$f['a']], [PermissionsEnum::RECEPTION_ORDERS_CREATE]);
    $response = $this->actingAs($creator)->get(route('reception-orders.create'));
    $response->assertOk()->assertInertia(fn ($page) => $page
        ->component('ReceptionOrders/Create/Index')
        ->where('purchaseOrders.0.id', $f['purchase']->id)
        ->where('purchaseOrders.0.line_items.0.available_quantity', fn ($value) => (float) $value === 1.0)
        ->where('purchaseOrders', fn ($orders) => selectorContainsOnlyReception($orders->all(), [], [], [])));
    $response->assertDontSee('VISIBLE-ALPHA')->assertDontSee('HIDDEN-BRAVO-COMPLETED')->assertDontSee('HIDDEN-BRAVO-PENDING');
    $editor = visibilityActor([$f['b']], [PermissionsEnum::RECEPTION_ORDERS_EDIT]);
    $targetItem = $f['receipts'][2]->lineItems()->sole();
    $targetAllocations = array_values($targetItem->batchAllocations()->get()->map(fn (ReceptionOrderBatchAllocation $allocation): int => (int) $allocation->id)->values()->all());
    $response = $this->actingAs($editor)->get(route('reception-orders.edit', $f['receipts'][2]));
    $response->assertOk()->assertInertia(fn ($page) => $page
        ->component('ReceptionOrders/Edit/Index')
        ->where('receptionOrder.id', $f['receipts'][2]->id)
        ->where('receptionOrder.purchase_order.line_items.0.available_quantity', fn ($value) => (float) $value === 5.0)
        ->where('receptionOrder', fn ($order) => selectorContainsOnlyReception($order->all(), [$f['receipts'][2]->id], [$targetItem->id], $targetAllocations)));
    $response->assertDontSee('VISIBLE-ALPHA')->assertDontSee('HIDDEN-BRAVO-COMPLETED');
});

it('preserves purchase API pagination and supported includes with scoped reception branches', function () {
    $f = visibilityFixture();
    $actor = visibilityActor([$f['a']], [PermissionsEnum::PURCHASE_ORDERS_VIEW, PermissionsEnum::RECEPTION_ORDERS_VIEW]);
    $includes = 'user,vendor,lineItems,lineItems.productVariant,lineItems.productVariant.product,lineItems.catalog,lineItems.unit,receptionOrders,lineItems.receptionOrderItems,lineItems.receptionOrderItems.receptionOrder';
    $response = $this->actingAs($actor)->getJson(route('api.v1.purchase-orders', ['include' => $includes]));
    $response->assertOk()->assertJsonPath('data.0.id', $f['purchase']->id)
        ->assertJsonPath('data.0.user.id', $f['owner']->id)
        ->assertJsonPath('data.0.vendor.id', $f['vendor']->id)
        ->assertJsonPath('data.0.line_items.0.id', $f['line']->id)
        ->assertJsonPath('data.0.line_items.0.product_variant.id', $f['variant']->id)
        ->assertJsonPath('data.0.line_items.0.product_variant.product.id', $f['variant']->product_id)
        ->assertJsonPath('data.0.line_items.0.catalog.id', $f['catalog']->id)
        ->assertJsonPath('data.0.line_items.0.unit.id', $f['unit']->id)
        ->assertJsonPath('data.0.reception_orders.0.id', $f['receipts'][0]->id)
        ->assertJsonCount(1, 'data.0.reception_orders')
        ->assertJsonCount(1, 'data.0.line_items.0.reception_order_items')
        ->assertJsonPath('data.0.line_items.0.reception_order_items.0.reception_order_id', $f['receipts'][0]->id)
        ->assertJsonPath('data.0.line_items.0.reception_order_items.0.reception_order.id', $f['receipts'][0]->id)
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);
    $response->assertDontSee('HIDDEN-BRAVO-COMPLETED')->assertDontSee('HIDDEN-BRAVO-PENDING')->assertDontSee('Visibility Bravo');
    $default = $this->getJson(route('api.v1.purchase-orders'));
    $default->assertOk()
        ->assertJsonPath('data.0.id', $f['purchase']->id)
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);
    $visibleItem = $f['receipts'][0]->lineItems()->sole();
    $visibleAllocations = array_values($visibleItem->batchAllocations()->get()->map(fn (ReceptionOrderBatchAllocation $allocation): int => (int) $allocation->id)->values()->all());
    expect(selectorContainsOnlyReception($default->json(), [$f['receipts'][0]->id], [$visibleItem->id], $visibleAllocations))->toBeTrue();
    $detail = $this->getJson(route('api.v1.purchase-orders.show', $f['purchase']));
    $detail->assertOk()
        ->assertJsonPath('data.id', $f['purchase']->id)
        ->assertJsonPath('data.line_items.0.received_quantity', 5)
        ->assertJsonPath('data.line_items.0.remaining_quantity', 5)
        ->assertDontSee('HIDDEN-BRAVO-COMPLETED')->assertDontSee('HIDDEN-BRAVO-PENDING');
    expect(selectorContainsOnlyReception($detail->json(), [], [], []))->toBeTrue();
});

it('keeps global API list totals and pagination after a store assignment is revoked', function () {
    $f = visibilityFixture();
    $actor = visibilityActor([$f['b']], [PermissionsEnum::PURCHASE_ORDERS_VIEW, PermissionsEnum::RECEPTION_ORDERS_VIEW]);
    $includes = 'receptionOrders,lineItems.receptionOrderItems,lineItems.receptionOrderItems.receptionOrder';
    $withIncludes = route('api.v1.purchase-orders', ['include' => $includes, 'per_page' => 1]);
    $this->actingAs($actor)->getJson($withIncludes)->assertOk()
        ->assertJsonCount(2, 'data.0.reception_orders')
        ->assertJsonCount(2, 'data.0.line_items.0.reception_order_items');
    $actor->stores()->detach($f['b']->id);

    foreach ([route('api.v1.purchase-orders', ['per_page' => 1]), $withIncludes] as $path) {
        $response = $this->getJson($path)->assertOk()
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $f['purchase']->id)
            ->assertJsonPath('data.0.receipt_status', 'partially_received')
            ->assertJsonPath('data.0.line_items.0.received_quantity', '5.0000')
            ->assertJsonPath('data.0.line_items.0.remaining_quantity', '5.0000')
            ->assertDontSee('VISIBLE-ALPHA')->assertDontSee('HIDDEN-BRAVO-COMPLETED')->assertDontSee('HIDDEN-BRAVO-PENDING');
        expect(selectorContainsOnlyReception($response->json(), [], [], []))->toBeTrue();
    }
});

it('omits a nested receipt and its item when the parent moves after the item is fetched', function () {
    $f = visibilityFixture();
    $service = app(ReceptionOrderService::class);
    $receipt = $service->create([
        'purchase_order_id' => $f['purchase']->id,
        'store_id' => $f['a']->id,
        'notes' => 'MOVED-PARENT-PRIVATE-NOTES',
        'items' => [['purchase_order_item_id' => $f['line']->id, 'batches' => [['purchase_unit_quantity' => 1, 'loose_unit_quantity' => 0]]]],
    ], $f['owner']);
    $targetItem = $receipt->lineItems()->sole();
    $visible = $f['receipts'][0];
    $visibleItem = $visible->lineItems()->sole();
    $actor = visibilityActor([$f['a']], [PermissionsEnum::PURCHASE_ORDERS_VIEW, PermissionsEnum::RECEPTION_ORDERS_VIEW]);
    $editor = visibilityActor([$f['a'], $f['b']], [PermissionsEnum::RECEPTION_ORDERS_EDIT]);
    $moved = false;

    // Keep the triggering item row intact; only its parent moves before the relationship loads.
    ReceptionOrderProduct::retrieved(function (ReceptionOrderProduct $item) use ($targetItem, $receipt, $service, $f, $editor, &$moved): void {
        if ($moved || ! $item->is($targetItem)) {
            return;
        }
        $moved = true;
        $service->update($receipt, ['store_id' => $f['b']->id], $editor);
    });

    $response = $this->actingAs($actor)->getJson(route('api.v1.purchase-orders', [
        'include' => 'lineItems.receptionOrderItems.receptionOrder',
    ]));
    expect($moved)->toBeTrue()
        ->and((int) $receipt->refresh()->store_id)->toBe($f['b']->id);
    $response->assertOk()
        ->assertJsonPath('data.0.line_items.0.received_quantity', '5.0000')
        ->assertJsonCount(1, 'data.0.line_items.0.reception_order_items')
        ->assertJsonPath('data.0.line_items.0.reception_order_items.0.id', $visibleItem->id)
        ->assertJsonPath('data.0.line_items.0.reception_order_items.0.reception_order.id', $visible->id)
        ->assertDontSee('MOVED-PARENT-PRIVATE-NOTES')->assertDontSee('Visibility Bravo');
    expect(selectorContainsOnlyReception($response->json(), [$visible->id], [$visibleItem->id], []))->toBeTrue();
});

it('preserves the API list product variant values and option loaded by its baseline name accessor', function () {
    $f = visibilityFixture();
    $option = ProductOption::factory()->create(['product_id' => $f['variant']->product_id, 'name' => 'Color']);
    $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'value' => 'Azul']);
    $f['variant']->values()->attach($value->id);
    $actor = visibilityActor([], [PermissionsEnum::PURCHASE_ORDERS_VIEW]);

    $this->actingAs($actor)->getJson(route('api.v1.purchase-orders', ['include' => 'lineItems.productVariant']))
        ->assertOk()
        ->assertJsonPath('data.0.line_items.0.product_variant.id', $f['variant']->id)
        ->assertJsonPath('data.0.line_items.0.product_variant.name', 'Color: Azul')
        ->assertJsonPath('data.0.line_items.0.product_variant.values.0.id', $value->id)
        ->assertJsonPath('data.0.line_items.0.product_variant.values.0.value', 'Azul')
        ->assertJsonPath('data.0.line_items.0.product_variant.values.0.option.id', $option->id)
        ->assertJsonPath('data.0.line_items.0.product_variant.values.0.option.name', 'Color');
});

it('retains purchase API aggregates without reception grants and ignores unsupported includes', function () {
    $f = visibilityFixture();
    $actor = visibilityActor([$f['a']], [PermissionsEnum::PURCHASE_ORDERS_VIEW]);
    $response = $this->actingAs($actor)->getJson(route('api.v1.purchase-orders', [
        'include' => 'vendor,lineItems,receptionOrders,lineItems.receptionOrderItems,lineItems.receptionOrderItems.receptionOrder,notAnApprovedRelationship',
    ]));
    $response->assertOk()->assertJsonPath('data.0.id', $f['purchase']->id)
        ->assertJsonPath('data.0.vendor.id', $f['vendor']->id)
        ->assertJsonPath('data.0.line_items.0.id', $f['line']->id)
        ->assertJsonMissingPath('data.0.not_an_approved_relationship');
    expect(data_get($response->json(), 'data.0.reception_orders', []))->toBeEmpty()
        ->and(data_get($response->json(), 'data.0.line_items.0.reception_order_items', []))->toBeEmpty()
        ->and(selectorContainsOnlyReception($response->json(), [], [], []))->toBeTrue();
    $response->assertDontSee('VISIBLE-ALPHA')->assertDontSee('HIDDEN-BRAVO-COMPLETED')->assertDontSee('HIDDEN-BRAVO-PENDING');
    $this->getJson(route('api.v1.purchase-orders.show', $f['purchase']))->assertOk()
        ->assertJsonPath('data.line_items.0.received_quantity', 5)
        ->assertJsonPath('data.line_items.0.remaining_quantity', 5)
        ->assertDontSee('VISIBLE-ALPHA')->assertDontSee('HIDDEN-BRAVO-COMPLETED');
});
