<?php

declare(strict_types=1);

use App\Enums\AdjustmentReason;
use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\RolesEnum;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\StockAdjustment;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
});

dataset('operational store states', ['active', 'inactive', 'archived']);

function storedOperationalTarget(string $state): Store
{
    $store = Store::factory()->create(['status' => $state === 'inactive' ? 'inactive' : 'active']);
    if ($state === 'archived') {
        $store->delete();
    }

    return $store;
}

function retiredOperationBatch(Store $store, ProductVariant $variant, int $remaining): Batch
{
    return Batch::factory()->for($store)->for($variant)->create([
        'reception_order_id' => null,
        'initial_quantity' => 10,
        'remaining_quantity' => $remaining,
        'sold_quantity' => 0,
        'missing_quantity' => 0,
        'transferred_quantity' => 0,
        'unit_cost' => '1.00',
        'status' => $remaining > 0 ? 'active' : 'closed',
        'expiry_date' => null,
    ]);
}

/** @return array<string, list<string>> */
function retiredInventoryState(): array
{
    $result = [];
    foreach (['batches', 'product_variants', 'stock_adjustments', 'stock_transfers', 'stock_transfer_items'] as $table) {
        $result[$table] = array_values(DB::table($table)->orderBy('id')->get()
            ->map(fn (stdClass $row): string => json_encode($row, JSON_THROW_ON_ERROR))->all());
    }

    return $result;
}

it('applies the sales create contract to a direct request at an :dataset store', function (string $state): void {
    $store = storedOperationalTarget($state);
    $seller = User::factory()->create()->givePermissionTo(Grant::SALES_CREATE);
    $seller->stores()->attach($store);
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    $response = $this->actingAs($seller)->postJson(route('sales-orders.store'), [
        'store_id' => $store->id,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '25.00']],
    ]);

    if ($state === 'active') {
        $response->assertRedirect(route('sales-orders.create'))->assertSessionHasNoErrors();
        $sale = SalesOrder::query()->sole();
        expect($sale->store_id)->toBe($store->id)->and($sale->items()->sole()->product_variant_id)->toBe($variant->id);
    } else {
        expect($response->status())->toBeIn([403, 422]);
        $response->assertJsonMissingPath('data');
        $this->assertDatabaseCount('sales_orders', 0);
        $this->assertDatabaseCount('sales_order_items', 0);
    }
})->with('operational store states');

it('applies the shift opening contract to a direct request at an :dataset store', function (string $state): void {
    $store = storedOperationalTarget($state);
    $register = CashRegister::factory()->for($store)->create();
    $cashier = User::factory()->create()->givePermissionTo(Grant::SHIFTS_OPEN);
    $cashier->stores()->attach($store);
    $response = $this->actingAs($cashier)->from(route('shifts'))->postJson(route('shifts.open'), [
        'cash_register_id' => $register->id, 'opening_balance' => '0.00',
    ]);

    if ($state === 'active') {
        $response->assertRedirect(route('shifts'))->assertSessionHasNoErrors();
        expect($register->currentShift()->sole()->user_id)->toBe($cashier->id);
    } else {
        $response->assertRedirect(route('shifts'))->assertSessionHasErrors(['shift' => 'Cannot open a shift in an inactive store.']);
        $this->assertDatabaseCount('cash_register_shifts', 0);
    }
})->with('operational store states');

it('checks inventory write eligibility and rejects stale requests without mutation: :dataset', function (string $state, string $operation): void {
    // Historical pre-guard rows can still be reached by an old form or a direct request.
    $store = storedOperationalTarget($state);
    $other = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(Grant::STOCK_ADJUST, Grant::STOCK_TRANSFERS_CREATE, Grant::STOCK_TRANSFERS_EDIT);
    $actor->stores()->attach([$store->id, $other->id]);
    $variant = ProductVariant::factory()->for(Product::factory())->create(['has_expiration' => false]);
    $batch = retiredOperationBatch($store, $variant, 10);
    retiredOperationBatch($other, $variant, 10);
    $retiredSource = str_ends_with($operation, 'source');
    [$source, $destination] = $retiredSource ? [$store, $other] : [$other, $store];
    if (str_starts_with($operation, 'complete')) {
        $transfer = StockTransfer::query()->create([
            'from_store_id' => $source->id, 'to_store_id' => $destination->id,
            'requested_by' => $actor->id, 'status' => 'received',
        ]);
        $transfer->items()->create([
            'product_variant_id' => $variant->id, 'quantity_requested' => 2, 'quantity_sent' => 2, 'quantity_received' => 2,
        ]);
    }
    $before = retiredInventoryState();
    $this->actingAs($actor)->from(route('stock-adjustments'));

    $response = match ($operation) {
        'initial adjustment' => $this->post(route('stock-adjustments.store'), [
            'store_id' => $store->id, 'product_variant_id' => $variant->id,
            'quantity_change' => 2, 'reason' => AdjustmentReason::INITIAL_STOCK->value,
        ]),
        'existing batch correction' => $this->post(route('stock-adjustments.store'), [
            'store_id' => $store->id, 'product_variant_id' => $variant->id, 'batch_id' => $batch->id,
            'quantity_change' => -2, 'reason' => AdjustmentReason::CORRECTION->value,
        ]),
        'create at source', 'create at destination' => $this->post(route('stock-transfers.store'), [
            'from_store_id' => $source->id, 'to_store_id' => $destination->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity_requested' => 2]],
        ]),
        'complete at source', 'complete at destination' => $this->patch(
            route('stock-transfers.update-status', $transfer ?? throw new LogicException('Missing transfer fixture')),
            ['status' => 'completed'],
        ),
        default => throw new LogicException('Unknown inventory operation'),
    };

    if ($state === 'active') {
        $response->assertRedirect()->assertSessionHasNoErrors();
        match ($operation) {
            'initial adjustment' => expect(StockAdjustment::query()->sole()->quantity_change)->toBe(2),
            'existing batch correction' => expect($batch->refresh()->remaining_quantity)->toBe(8),
            'create at source', 'create at destination' => expect(StockTransfer::query()->sole()->status)->toBe('requested'),
            'complete at source', 'complete at destination' => expect(StockTransfer::query()->sole()->status)->toBe('completed'),
        };
    } else {
        $after = retiredInventoryState();
        $changed = array_keys(array_filter($after, fn (array $rows, string $table): bool => $rows !== $before[$table], ARRAY_FILTER_USE_BOTH));
        expect($changed)->toBeEmpty("{$state} / {$operation} modified: " . implode(', ', $changed));

        // The opening-inventory path already uses a live-store lookup, so archived IDs may produce 404.
        if ($state === 'archived' && $operation === 'initial adjustment' && $response->status() === 404) {
            $response->assertNotFound()->assertSessionMissing('success');
        } else {
            $response->assertRedirect(route('stock-adjustments'))->assertSessionHasErrors()->assertSessionMissing('success');
        }
    }
})->with('operational store states')->with([
    'initial adjustment', 'existing batch correction', 'create at source', 'create at destination',
    'complete at source', 'complete at destination',
]);

it('keeps an archived lot identified on its existing detail route without granting a store editor inventory access', function (): void {
    $store = Store::factory()->create(['status' => 'active']);
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    $batch = retiredOperationBatch($store, $variant, 0);
    $reader = User::factory()->create()->givePermissionTo(Grant::BATCHES_VIEW);
    $editor = User::factory()->create()->givePermissionTo(Grant::STORE_EDIT, Grant::STORE_DELETE);
    $url = route('batches.show', $batch);
    $this->actingAs($editor)->delete(route('stores.destroy', $store))->assertRedirect(route('stores'))->assertSessionHasNoErrors();
    $this->getJson($url)->assertForbidden();
    $this->actingAs($reader)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('batch.id', $batch->id)->where('batch.remaining_quantity', 0)->where('batch.store.name', $store->name));
});

it('keeps an archived stock adjustment identified for its original author and administrator only', function (): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(Grant::STOCK_ADJUST);
    $actor->stores()->attach($store);
    $peer = User::factory()->create()->givePermissionTo(Grant::STOCK_ADJUST, Grant::STORE_EDIT);
    $peer->stores()->attach($store);
    $admin = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $variant = ProductVariant::factory()->for(Product::factory())->create(['has_expiration' => false]);
    $batch = retiredOperationBatch($store, $variant, 10);
    $this->actingAs($actor)->post(route('stock-adjustments.store'), [
        'store_id' => $store->id, 'product_variant_id' => $variant->id, 'batch_id' => $batch->id,
        'quantity_change' => -10, 'reason' => AdjustmentReason::CORRECTION->value,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $adjustment = StockAdjustment::query()->sole();
    $url = route('stock-adjustments.show', $adjustment);
    $this->actingAs($admin)->delete(route('stores.destroy', $store))->assertRedirect(route('stores'))->assertSessionHasNoErrors();
    $this->actingAs($peer)->getJson($url)->assertForbidden();
    foreach ([$actor, $admin] as $reader) {
        $this->actingAs($reader)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('adjustment.id', $adjustment->id)->where('adjustment.quantity_change', -10)
            ->where('adjustment.store.name', $store->name)->where('adjustment.store.code', $store->code));
    }
});

function cancelledTransferHistory(Store $source, Store $destination, User $requester): StockTransfer
{
    $transfer = StockTransfer::query()->create([
        'from_store_id' => $source->id, 'to_store_id' => $destination->id,
        'requested_by' => $requester->id, 'status' => 'cancelled', 'cancelled_at' => now(),
    ]);
    $transfer->items()->create([
        'product_variant_id' => ProductVariant::factory()->for(Product::factory())->create()->id,
        'quantity_requested' => 10,
    ]);

    return $transfer;
}

it('keeps transfer history identified when the :dataset store is archived', function (string $endpoint): void {
    $source = Store::factory()->create(['status' => 'active']);
    $destination = Store::factory()->create(['status' => 'active']);
    $reader = User::factory()->create()->givePermissionTo(Grant::STOCK_TRANSFERS_VIEW);
    $editor = User::factory()->create()->givePermissionTo(Grant::STORE_EDIT, Grant::STORE_DELETE);
    $transfer = cancelledTransferHistory($source, $destination, $reader);
    $store = $endpoint === 'source' ? $source : $destination;
    $this->actingAs($editor)->delete(route('stores.destroy', $store))->assertRedirect(route('stores'))->assertSessionHasNoErrors();
    $url = route('stock-transfers.show', $transfer);
    $this->getJson($url)->assertForbidden();
    $this->actingAs($reader)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('transfer.id', $transfer->id)->where('transfer.items.0.quantity_requested', 10)
        ->where('transfer.from_store.name', $source->name)->where('transfer.to_store.name', $destination->name));
})->with(['source', 'destination']);

it('preserves scoped transfer list results when the :dataset store is archived', function (string $endpoint): void {
    $source = Store::factory()->create(['status' => 'active']);
    $destination = Store::factory()->create(['status' => 'active']);
    $sourceReader = User::factory()->create()->givePermissionTo(Grant::STOCK_TRANSFERS_VIEW);
    $destinationReader = User::factory()->create()->givePermissionTo(Grant::STOCK_TRANSFERS_VIEW);
    $outsider = User::factory()->create()->givePermissionTo(Grant::STOCK_TRANSFERS_VIEW);
    $editor = User::factory()->create()->givePermissionTo(Grant::STORE_DELETE);
    $sourceReader->stores()->attach($source);
    $destinationReader->stores()->attach($destination);
    $transfer = cancelledTransferHistory($source, $destination, $editor);
    $url = route('stock-transfers', ['status' => 'cancelled']);
    $assertVisible = fn (Assert $page) => $page
        ->component('StockTransfers/Index')->where('transfers.meta.total', 1)->has('transfers.data', 1)
        ->where('transfers.data.0.id', $transfer->id)
        ->where('transfers.data.0.from_store.name', $source->name)
        ->where('transfers.data.0.to_store.name', $destination->name);
    $assertHidden = fn (Assert $page) => $page
        ->component('StockTransfers/Index')->where('transfers.meta.total', 0)->has('transfers.data', 0);

    $this->actingAs($sourceReader)->get($url)->assertOk()->assertInertia($assertVisible);
    $this->actingAs($destinationReader)->get($url)->assertOk()->assertInertia($assertVisible);
    $this->actingAs($outsider)->get($url)->assertOk()->assertInertia($assertHidden);

    $store = $endpoint === 'source' ? $source : $destination;
    $this->actingAs($editor)->delete(route('stores.destroy', $store))->assertRedirect(route('stores'))->assertSessionHasNoErrors();
    expect($store->refresh()->trashed())->toBeTrue();

    $this->actingAs($outsider)->get($url)->assertOk()->assertInertia($assertHidden);
    [$liveReader, $archivedReader] = $endpoint === 'source' ? [$destinationReader, $sourceReader] : [$sourceReader, $destinationReader];
    $this->actingAs($liveReader)->get($url)->assertOk()->assertInertia($assertVisible);
    $this->actingAs($archivedReader)->get($url)->assertOk()->assertInertia($assertVisible);
})->with(['source', 'destination']);

it('keeps the archived store name on the existing cash register list for authorized readers', function (): void {
    $store = Store::factory()->create(['status' => 'active']);
    $register = CashRegister::factory()->for($store)->create();
    $reader = User::factory()->create()->givePermissionTo(Grant::CASH_REGISTERS_VIEW);
    $editor = User::factory()->create()->givePermissionTo(Grant::STORE_EDIT, Grant::STORE_DELETE);
    $url = route('cash-registers');
    $this->actingAs($editor)->delete(route('stores.destroy', $store))->assertRedirect(route('stores'))->assertSessionHasNoErrors();
    $this->getJson($url)->assertForbidden();
    $this->actingAs($reader)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('registers.data.0.id', $register->id)->where('registers.data.0.store.name', $store->name));
});

it('preserves archived sale history and allows original-flow collection of delivered debt in an eligible receiving shift', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-16T12:30:00Z'));
    $origin = Store::factory()->create(['status' => 'active']);
    $receiver = Store::factory()->create(['status' => 'active']);
    $seller = User::factory()->create();
    $collector = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE);
    $collector->stores()->attach([$origin->id, $receiver->id]);
    $outsider = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::STORE_EDIT);
    $outsider->stores()->attach($receiver);
    $manager = User::factory()->create()->givePermissionTo(Grant::STORE_DELETE);
    $originalShift = CashRegisterShift::factory()->for(CashRegister::factory()->for($origin), 'register')
        ->for($seller, 'cashier')->create([
            'status' => CashRegisterShiftStatus::CLOSED, 'opened_at' => now()->subDay(), 'closed_at' => now()->subHours(2),
        ]);
    $receivingShift = CashRegisterShift::factory()->for(CashRegister::factory()->for($receiver), 'register')->for($collector, 'cashier')->create();
    $sale = SalesOrder::factory()->for($origin)->for($seller)->create([
        'origin' => SalesOrderOrigin::ADMINISTRATION, 'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => now()->subHours(3), 'cash_register_shift_id' => $originalShift->id,
        'sub_total' => '25.00', 'total' => '25.00',
    ]);
    $this->actingAs($manager)->delete(route('stores.destroy', $origin))->assertRedirect(route('stores'))->assertSessionHasNoErrors();
    expect($origin->refresh()->trashed())->toBeTrue()
        ->and($sale->refresh()->payment_status)->toBe(SalesOrderPaymentStatus::PENDING)
        ->and($sale->payments()->count())->toBe(0);

    $detail = route('sales-orders.show', $sale);
    $this->actingAs($outsider)->getJson($detail)->assertForbidden();
    $this->actingAs($collector)->get(route('sales-orders', ['store_id' => $origin->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('orders.data.0.id', $sale->id)->where('orders.data.0.store.name', $origin->name));
    $this->get($detail)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.store.name', $origin->name)->where('order.status', 'fulfilled')->where('collection.can_collect', true));
    $this->post(route('sales-orders.pay', $sale), [
        'operation_id' => (string) Str::uuid(), 'payment_method' => 'qr', 'qr_confirmed' => true, 'amount' => '25.00',
        'effective_business_date' => '2026-06-16', 'effective_at' => '2026-06-16T12:30:00Z',
    ])->assertRedirect($detail)->assertSessionHasNoErrors();

    $payment = $sale->payments()->sole();
    expect($payment->cash_register_shift_id)->toBe($receivingShift->id)
        ->and($payment->receiving_store_id)->toBe($receiver->id)
        ->and($sale->refresh()->cash_register_shift_id)->toBe($originalShift->id)
        ->and($sale->store_id)->toBe($origin->id)
        ->and($sale->payment_status)->toBe(SalesOrderPaymentStatus::PAID);
    $this->get($detail)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.store.name', $origin->name)->where('order.exact.outstanding_balance', '0.00'));
});
