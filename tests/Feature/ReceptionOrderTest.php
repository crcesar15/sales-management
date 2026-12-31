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
use App\Models\ReceptionOrder;
use App\Models\ReceptionOrderProduct;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ReceptionOrderService;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

it('lists the purchase unit stored on the reception order purchase order item', function () {
    $this->withoutVite();
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);

    $vendor = Vendor::factory()->create();
    $store = Store::factory()->create(['status' => 'active']);
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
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
    ]);
    $purchaseOrder = PurchaseOrder::factory()->create([
        'user_id' => $admin->id,
        'vendor_id' => $vendor->id,
        'status' => PurchaseOrderStatus::APPROVED,
    ]);
    $purchaseOrderItem = PurchaseOrderProduct::query()->create([
        'purchase_order_id' => $purchaseOrder->id,
        'product_variant_id' => $variant->id,
        'catalog_id' => $catalog->id,
        'unit_id' => $unit->id,
        'quantity' => 4,
        'price' => 10,
        'total' => 20,
    ]);
    $receptionOrder = ReceptionOrder::factory()->create([
        'purchase_order_id' => $purchaseOrder->id,
        'user_id' => $admin->id,
        'vendor_id' => $vendor->id,
        'store_id' => $store->id,
    ]);
    ReceptionOrderProduct::query()->create([
        'reception_order_id' => $receptionOrder->id,
        'purchase_order_item_id' => $purchaseOrderItem->id,
        'product_variant_id' => $variant->id,
        'quantity' => 2,
        'price' => 10,
        'total' => 20,
    ]);

    actingAs($admin)
        ->get(route('reception-orders'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('ReceptionOrders/Index')
            ->where('receptionOrders.data.0.lineItems.0.purchase_unit.id', $unit->id)
            ->where('receptionOrders.data.0.lineItems.0.purchase_unit.name', 'Case')
            ->where('receptionOrders.data.0.lineItems.0.purchase_unit.conversion_factor', 12)
        );

    actingAs($admin)
        ->get(route('reception-orders.show', $receptionOrder))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('ReceptionOrders/Show/Index')
            ->where('receptionOrder.line_items.0.purchase_order_item.unit.name', 'Case')
            ->where('receptionOrder.line_items.0.purchase_order_item.unit.conversion_factor', 12)
        );

    actingAs($admin)
        ->post(route('reception-orders.store'), [
            'purchase_order_id' => $purchaseOrder->id,
            'store_id' => $store->id,
            'items' => [[
                'purchase_order_item_id' => $purchaseOrderItem->id,
                'batches' => [[
                    'purchase_unit_quantity' => 1,
                    'loose_unit_quantity' => 0,
                ]],
            ]],
        ])
        ->assertRedirect();

    expect(ReceptionOrder::query()->count())->toBe(2);
});

it('creates separate inventory batches for mixed lots within received purchase units', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:59:00Z'));
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);
    $vendor = Vendor::factory()->create();
    $store = Store::factory()->create(['status' => 'active']);
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'has_expiration' => true]);
    $unit = ProductVariantUnit::query()->create([
        'product_variant_id' => $variant->id,
        'type' => 'purchase',
        'name' => 'Box',
        'conversion_factor' => 10,
        'status' => 'active',
        'sort_order' => 1,
    ]);
    $catalog = Catalog::factory()->create(['vendor_id' => $vendor->id, 'product_variant_id' => $variant->id, 'unit_id' => $unit->id]);
    $purchaseOrder = PurchaseOrder::factory()->create(['user_id' => $admin->id, 'vendor_id' => $vendor->id, 'status' => PurchaseOrderStatus::APPROVED]);
    $purchaseOrderItem = PurchaseOrderProduct::query()->create([
        'purchase_order_id' => $purchaseOrder->id,
        'product_variant_id' => $variant->id,
        'catalog_id' => $catalog->id,
        'unit_id' => $unit->id,
        'quantity' => 1,
        'price' => 10,
        'total' => 10,
    ]);

    expect(fn () => app(ReceptionOrderService::class)->create([
        'purchase_order_id' => $purchaseOrder->id,
        'store_id' => $store->id,
        'items' => [[
            'purchase_order_item_id' => $purchaseOrderItem->id,
            'batches' => [['purchase_unit_quantity' => 2, 'loose_unit_quantity' => 0]],
        ]],
    ], $admin))->toThrow(InvalidArgumentException::class);

    actingAs($admin)
        ->post(route('reception-orders.store'), [
            'purchase_order_id' => $purchaseOrder->id,
            'store_id' => $store->id,
            'items' => [[
                'purchase_order_item_id' => $purchaseOrderItem->id,
                'batches' => [
                    ['purchase_unit_quantity' => 0, 'loose_unit_quantity' => 8, 'expiry_date' => '2027-01-01', 'batch_identifier' => 'LOT-A'],
                    ['purchase_unit_quantity' => 0, 'loose_unit_quantity' => 2, 'expiry_date' => '2027-02-01', 'batch_identifier' => 'LOT-B'],
                ],
            ]],
        ])
        ->assertRedirect();

    $receptionOrder = ReceptionOrder::query()->latest('id')->firstOrFail();
    app(ReceptionOrderService::class)->complete($receptionOrder, $admin);

    $this->assertDatabaseHas('reception_order_product', [
        'reception_order_id' => $receptionOrder->id,
        'purchase_order_item_id' => $purchaseOrderItem->id,
        'quantity' => 1,
        'conversion_factor' => 10,
    ]);
    $this->assertDatabaseHas('batches', ['reception_order_id' => $receptionOrder->id, 'batch_identifier' => 'LOT-A', 'initial_quantity' => 8]);
    $this->assertDatabaseHas('batches', ['reception_order_id' => $receptionOrder->id, 'batch_identifier' => 'LOT-B', 'initial_quantity' => 2]);

    expect($variant->refresh()->stock)->toBe(10);
    expect($purchaseOrder->fresh()?->status)->toBe(PurchaseOrderStatus::CLOSED);
});

/** @return array{User, PurchaseOrder, ProductVariant, array{purchase_order_id: int, store_id: int, items: list<array{purchase_order_item_id: int, batches: list<array{purchase_unit_quantity: int, loose_unit_quantity: int, expiry_date?: string|null}>}>}} */
function receptionDateFixture(bool $requiresExpiry = false): array
{
    (new SettingsSeeder)->run();
    Setting::set('timezone', 'America/La_Paz');
    $admin = User::factory()->create();
    $admin->assignRole(RolesEnum::ADMIN);
    $vendor = Vendor::factory()->create();
    $store = Store::factory()->create(['status' => 'active']);
    $variant = ProductVariant::factory()->create(['product_id' => Product::factory()->create()->id, 'has_expiration' => $requiresExpiry]);
    $unit = ProductVariantUnit::query()->create([
        'product_variant_id' => $variant->id,
        'type' => 'purchase',
        'name' => 'Piece',
        'conversion_factor' => 1,
        'status' => 'active',
        'sort_order' => 1,
    ]);
    $catalog = Catalog::factory()->create(['vendor_id' => $vendor->id, 'product_variant_id' => $variant->id, 'unit_id' => $unit->id]);
    $purchase = PurchaseOrder::factory()->create(['user_id' => $admin->id, 'vendor_id' => $vendor->id, 'status' => PurchaseOrderStatus::APPROVED]);
    $line = PurchaseOrderProduct::query()->create([
        'purchase_order_id' => $purchase->id,
        'product_variant_id' => $variant->id,
        'catalog_id' => $catalog->id,
        'unit_id' => $unit->id,
        'quantity' => 2,
        'price' => 10,
        'total' => 20,
    ]);

    return [$admin, $purchase, $variant, [
        'purchase_order_id' => $purchase->id,
        'store_id' => $store->id,
        'items' => [[
            'purchase_order_item_id' => $line->id,
            'batches' => [
                ['purchase_unit_quantity' => 1, 'loose_unit_quantity' => 0, 'expiry_date' => '2026-06-17'],
                ['purchase_unit_quantity' => 1, 'loose_unit_quantity' => 0, 'expiry_date' => '2026-06-16'],
            ],
        ]],
    ]];
}

/** @return array<string, array<int, array<string, mixed>>> */
function receptionDateState(): array
{
    $state = [];
    foreach (['reception_orders', 'reception_order_product', 'reception_order_batch_allocations', 'batches', 'stock_adjustments', 'stock_transfers', 'product_variants', 'purchase_orders', 'purchase_order_product', 'activity_log'] as $table) {
        $state[$table] = DB::table($table)->orderBy('id')->get()->map(static fn (stdClass $row): array => (array) $row)->values()->all();
    }

    return $state;
}

it('defaults or accepts the effective reception date at the local business boundary', function (?string $effectiveDate, string $expected) {
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:59:00Z'));
    [$admin, , , $payload] = receptionDateFixture();
    unset($payload['items'][0]['batches'][1]['expiry_date']);
    if ($effectiveDate !== null) {
        $payload['reception_date'] = $effectiveDate;
    }

    $response = actingAs($admin)->post(route('reception-orders.store'), $payload);

    $response->assertSessionHasNoErrors();
    $receipt = ReceptionOrder::query()->sole();
    $response->assertRedirectToRoute('reception-orders.show', $receipt);
    expect($receipt->reception_date?->toDateString())->toBe($expected)
        ->and($receipt->created_at?->toDateTimeString())->toBe('2026-06-16 03:59:00');
    $this->assertDatabaseHas('reception_order_batch_allocations', ['expiry_date' => null, 'batch_identifier' => null]);
})->with([
    'omitted' => [null, '2026-06-15'],
    'yesterday' => ['2026-06-14', '2026-06-14'],
    'today' => ['2026-06-15', '2026-06-15'],
]);

it('preserves an omitted or accepts an explicit effective date on reception edit', function (?string $effectiveDate, string $expected) {
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:59:00Z'));
    [$admin, , , $payload] = receptionDateFixture(true);
    actingAs($admin)->post(route('reception-orders.store'), [...$payload, 'reception_date' => '2026-06-13'])->assertSessionHasNoErrors();
    $receipt = ReceptionOrder::query()->sole();
    unset($payload['purchase_order_id']);
    if ($effectiveDate !== null) {
        $payload['reception_date'] = $effectiveDate;
    }

    $this->put(route('reception-orders.update', $receipt), $payload)
        ->assertSessionHasNoErrors()->assertRedirectToRoute('reception-orders.show', $receipt);

    expect($receipt->refresh()->reception_date?->toDateString())->toBe($expected);
})->with([
    'omitted' => [null, '2026-06-13'],
    'yesterday' => ['2026-06-14', '2026-06-14'],
    'today' => ['2026-06-15', '2026-06-15'],
]);

it('rejects ineligible dates on reception save without partial changes', function (string $operation, bool $required, array $changes, string $message) {
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:59:00Z'));
    [$admin, , , $payload] = receptionDateFixture($required);
    $payload['reception_date'] = '2026-06-13';
    $receipt = null;
    if ($operation === 'update') {
        actingAs($admin)->post(route('reception-orders.store'), $payload)->assertSessionHasNoErrors();
        $receipt = ReceptionOrder::query()->sole();
        unset($payload['purchase_order_id']);
    }
    $payload['notes'] = 'Must not persist';
    if (array_key_exists('expiry_date', $changes)) {
        $payload['items'][0]['batches'][1]['expiry_date'] = $changes['expiry_date'];
    }
    if (isset($changes['reception_date'])) {
        $payload['reception_date'] = $changes['reception_date'];
    }
    $before = receptionDateState();
    $form = $receipt === null ? route('reception-orders.create') : route('reception-orders.edit', $receipt);

    $client = actingAs($admin)->from($form);
    $response = $receipt === null
        ? $client->post(route('reception-orders.store'), $payload)
        : $client->put(route('reception-orders.update', $receipt), $payload);
    $response->assertRedirect($form)->assertSessionHasErrors(['items' => $message])->assertSessionMissing('success');

    expect(receptionDateState())->toBe($before);
})->with(['store', 'update'])->with([
    'future effective date' => [false, ['reception_date' => '2026-06-16'], 'The reception date cannot be after the current business date.'],
    'optional expiry yesterday' => [false, ['expiry_date' => '2026-06-14'], 'The expiry date must be after the current business date.'],
    'optional expiry today' => [false, ['expiry_date' => '2026-06-15'], 'The expiry date must be after the current business date.'],
    'required expiry today' => [true, ['expiry_date' => '2026-06-15'], 'The expiry date must be after the current business date.'],
    'required expiry missing' => [true, ['expiry_date' => null], 'The expiry date is required for this product variant.'],
]);

it('rechecks all allocations at completion and preserves pending inventory and purchase state on rejection', function (bool $requiredAtSave, ?string $expiry, bool $requiredAtCompletion, string $completionTime, string $message) {
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:59:00Z'));
    [$admin, , $variant, $payload] = receptionDateFixture($requiredAtSave);
    $payload['reception_date'] = '2026-06-14';
    $payload['items'][0]['batches'][0]['expiry_date'] = '2026-06-18';
    $payload['items'][0]['batches'][1]['expiry_date'] = $expiry;
    actingAs($admin)->post(route('reception-orders.store'), $payload)->assertSessionHasNoErrors();
    $receipt = ReceptionOrder::query()->sole();
    $variant->update(['has_expiration' => $requiredAtCompletion]);
    $this->travelTo(CarbonImmutable::parse($completionTime));
    $before = receptionDateState();
    $show = route('reception-orders.show', $receipt);

    $this->from($show)->patch(route('reception-orders.complete', $receipt))
        ->assertRedirect($show)->assertSessionHasErrors(['status' => $message])->assertSessionMissing('success');

    expect(receptionDateState())->toBe($before);
})->with([
    'expires at local midnight, still required' => [true, '2026-06-16', true, '2026-06-16T04:00:00Z', 'The expiry date must be after the current business date.'],
    'expired even after policy becomes optional' => [true, '2026-06-16', false, '2026-06-17T04:00:00Z', 'The expiry date must be after the current business date.'],
    'missing when policy becomes required' => [false, null, true, '2026-06-16T03:59:59Z', 'The expiry date is required for this product variant.'],
]);

it('completes a backdated reception with a valid future lot and an optional undated lot', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-16T03:59:00Z'));
    [$admin, $purchase, $variant, $payload] = receptionDateFixture(false);
    $payload['reception_date'] = '2026-06-14';
    unset($payload['items'][0]['batches'][1]['expiry_date']);
    actingAs($admin)->post(route('reception-orders.store'), $payload)->assertSessionHasNoErrors();
    $receipt = ReceptionOrder::query()->sole();
    $this->travelTo(CarbonImmutable::parse('2026-06-16T04:00:00Z'));

    $this->patch(route('reception-orders.complete', $receipt))
        ->assertSessionHasNoErrors()->assertRedirectToRoute('reception-orders.show', $receipt)
        ->assertSessionHas('success', 'Reception order completed successfully.');

    expect($receipt->refresh()->status)->toBe('completed')
        ->and($receipt->reception_date?->toDateString())->toBe('2026-06-14')
        ->and($variant->refresh()->stock)->toBe(2)
        ->and($purchase->refresh()->status)->toBe(PurchaseOrderStatus::CLOSED);
    $this->assertDatabaseCount('batches', 2);
    $this->assertDatabaseHas('batches', ['reception_order_id' => $receipt->id, 'expiry_date' => null, 'batch_identifier' => null, 'initial_quantity' => 1]);
    $this->assertDatabaseHas('batches', ['reception_order_id' => $receipt->id, 'expiry_date' => '2026-06-17 00:00:00', 'batch_identifier' => null, 'initial_quantity' => 1]);
});
