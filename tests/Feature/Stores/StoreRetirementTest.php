<?php

declare(strict_types=1);

use App\Enums\AdjustmentReason;
use App\Enums\CashRegisterStatus;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\PurchaseOrderStatus;
use App\Enums\RolesEnum;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Catalog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderProduct;
use App\Models\ReceptionOrder;
use App\Models\ReceptionOrderProduct;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

beforeEach(function (): void {
    $this->withoutVite();
});

dataset('store retirement actions', ['status', 'edit', 'archive']);

/** @return TestResponse<Response> */
function requestStoreRetirement(Store $store, string $action): TestResponse
{
    from(route('stores'));

    return match ($action) {
        'status' => patch(route('stores.status', $store), ['status' => 'inactive']),
        'edit' => put(route('stores.update', $store), [
            'name' => 'Proposed name',
            'code' => $store->code,
            'city' => 'Proposed city',
            'status' => 'inactive',
            'users' => [],
        ]),
        'archive' => delete(route('stores.destroy', $store)),
        default => throw new LogicException('Unknown retirement action'),
    };
}

/** @return array<string, list<string>> */
function storeRetirementState(): array
{
    $tables = [
        'stores', 'batches', 'product_variants', 'stock_adjustments', 'stock_transfers', 'stock_transfer_items',
        'purchase_orders', (new PurchaseOrderProduct)->getTable(), 'reception_orders', (new ReceptionOrderProduct)->getTable(), 'reception_order_batch_allocations',
        'cash_registers', 'cash_register_shifts', 'cash_register_movements', 'sales_orders', 'sales_order_items',
        'sales_order_payments', 'sales_order_stock_allocations', 'sales_receipts', 'customer_receivable_entries',
    ];
    $state = [];
    foreach ($tables as $table) {
        $state[$table] = array_values(DB::table($table)->orderBy('id')->get()
            ->map(fn (stdClass $row): string => json_encode($row, JSON_THROW_ON_ERROR))->all());
    }
    $assignments = (new Store)->users()->getTable();
    $state[$assignments] = array_values(DB::table($assignments)->orderBy('store_id')->orderBy('user_id')->get()
        ->map(fn (stdClass $row): string => json_encode($row, JSON_THROW_ON_ERROR))->all());

    return $state;
}

function retirementBatch(Store $store, bool $expired): Batch
{
    $variant = ProductVariant::factory()->for(Product::factory())->create(['has_expiration' => true]);

    return Batch::factory()->for($store)->for($variant)->create([
        'reception_order_id' => null,
        'initial_quantity' => 5,
        'remaining_quantity' => 5,
        'missing_quantity' => 0,
        'sold_quantity' => 0,
        'transferred_quantity' => 0,
        'expiry_date' => ($expired ? today()->subWeek() : today()->addMonth())->toDateString(),
        'status' => 'active',
    ]);
}

function prepareRetirementReception(Store $store, User $actor): ReceptionOrder
{
    $vendor = Vendor::factory()->create();
    $variant = ProductVariant::factory()->for(Product::factory())->create(['has_expiration' => false]);
    $catalog = Catalog::factory()->for($vendor)->for($variant)->create();
    $purchase = PurchaseOrder::factory()->for($actor)->for($vendor)->create(['status' => PurchaseOrderStatus::APPROVED]);
    $line = PurchaseOrderProduct::query()->create([
        'purchase_order_id' => $purchase->id,
        'product_variant_id' => $variant->id,
        'catalog_id' => $catalog->id,
        'quantity' => 10,
        'price' => 10,
        'total' => 100,
    ]);

    post(route('reception-orders.store'), [
        'purchase_order_id' => $purchase->id,
        'store_id' => $store->id,
        'items' => [['purchase_order_item_id' => $line->id, 'batches' => [['purchase_unit_quantity' => 2, 'loose_unit_quantity' => 0]]]],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $reception = ReceptionOrder::query()->sole();
    expect($reception->status)->toBe('pending')->and((int) $reception->store_id)->toBe($store->id);

    return $reception;
}

function prepareRetirementSale(Store $store, User $actor, SalesOrderStatus $status): SalesOrder
{
    $sale = SalesOrder::factory()->for($store)->for($actor)->create([
        'origin' => SalesOrderOrigin::ADMINISTRATION,
        'status' => $status,
        'payment_status' => SalesOrderPaymentStatus::PENDING,
        'validated_at' => $status === SalesOrderStatus::DRAFT ? null : now()->subDay(),
        'fulfilled_at' => $status === SalesOrderStatus::FULFILLED ? now()->subHour() : null,
        'sub_total' => '25.00', 'total' => '25.00',
    ]);
    SalesOrderItem::factory()->for($sale)->for(ProductVariant::factory()->for(Product::factory()))->create([
        'quantity' => 1, 'unit_price' => '25.00', 'line_total' => '25.00',
    ]);

    return $sale;
}

function retirementTransfer(Store $source, Store $destination, User $actor, bool $partial): StockTransfer
{
    $transfer = StockTransfer::query()->create([
        'from_store_id' => $source->id,
        'to_store_id' => $destination->id,
        'requested_by' => $actor->id,
        'status' => $partial ? 'in_transit' : 'requested',
    ]);
    $transfer->items()->create([
        'product_variant_id' => ProductVariant::factory()->for(Product::factory())->create()->id,
        'quantity_requested' => 10,
        'quantity_sent' => $partial ? 10 : 0,
    ]);

    return $transfer;
}

function recordPartialRetirementReceipt(StockTransfer $transfer): void
{
    $item = $transfer->items()->sole();

    from(route('stock-transfers.show', $transfer))
        ->patch(route('stock-transfers.update-status', $transfer), [
            'status' => 'received',
            'items' => [['id' => $item->id, 'quantity_received' => 8]],
        ])
        ->assertRedirect(route('stock-transfers.show', $transfer))
        ->assertSessionHasNoErrors();

    expect($transfer->refresh()->status)->toBe('received')
        ->and($transfer->completed_at)->toBeNull()
        ->and((int) $item->refresh()->quantity_sent)->toBe(10)
        ->and((int) $item->quantity_received)->toBe(8)
        ->and(Batch::query()->count())->toBe(0);
}

it('rejects :dataset without mutating the store or its operations', function (string $action, string $blocker): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Grant::STORE_EDIT, Grant::STORE_DELETE);
    $admin = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $store = Store::factory()->create(['status' => 'active']);
    $store->users()->attach($admin);
    actingAs($admin);

    switch ($blocker) {
        case 'available batch':
        case 'expired batch':
            retirementBatch($store, expired: $blocker === 'expired batch');
            break;
        case 'remaining stock after damage adjustment':
            $batch = retirementBatch($store, expired: false);
            post(route('stock-adjustments.store'), [
                'product_variant_id' => $batch->product_variant_id,
                'store_id' => $store->id,
                'batch_id' => $batch->id,
                'quantity_change' => -2,
                'reason' => AdjustmentReason::DAMAGE->value,
                'notes' => 'Two damaged pieces written off at inspection',
            ])->assertRedirect()->assertSessionHasNoErrors();
            expect($batch->refresh()->remaining_quantity)->toBe(3);
            break;
        case 'pending reception':
            prepareRetirementReception($store, $admin);
            break;
        case 'requested transfer source':
        case 'requested transfer destination':
        case 'partial receipt source':
        case 'partial receipt destination':
            $other = Store::factory()->create(['status' => 'active']);
            [$source, $destination] = str_ends_with($blocker, 'source') ? [$store, $other] : [$other, $store];
            $partial = str_starts_with($blocker, 'partial');
            $transfer = retirementTransfer($source, $destination, $admin, $partial);
            if ($partial) {
                recordPartialRetirementReceipt($transfer);
            }
            break;
        case 'open shift':
            CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')->create();
            break;
        case 'administrative quotation draft':
            $variant = ProductVariant::factory()->for(Product::factory())->create();
            post(route('sales-orders.store'), [
                'store_id' => $store->id,
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '25.00']],
            ])->assertRedirect()->assertSessionHasNoErrors();
            $quotation = SalesOrder::query()->sole();
            expect($quotation->status)->toBe(SalesOrderStatus::DRAFT)
                ->and($quotation->origin)->toBe(SalesOrderOrigin::ADMINISTRATION);
            break;
        case 'validated undelivered sale':
            prepareRetirementSale($store, $admin, SalesOrderStatus::VALIDATED);
            break;
    }

    actingAs($operator);
    session()->forget(['errors', 'error', 'success']);
    $before = storeRetirementState();
    $response = requestStoreRetirement($store, $action);
    $after = storeRetirementState();

    $changed = array_keys(array_filter($after, fn (array $rows, string $table): bool => $rows !== $before[$table], ARRAY_FILTER_USE_BOTH));
    expect($changed)->toBeEmpty('Rejected retirement modified: ' . implode(', ', $changed));
    $response->assertRedirect()->assertSessionMissing('success');
    expect(session()->has('errors') || session()->has('error'))->toBeTrue();
})->with('store retirement actions')->with([
    'available batch', 'expired batch', 'remaining stock after damage adjustment', 'pending reception',
    'requested transfer source', 'requested transfer destination', 'partial receipt source', 'partial receipt destination',
    'open shift', 'administrative quotation draft', 'validated undelivered sale',
]);

it('requires the same employee set when a full edit inactivates a store: :dataset', function (bool $sameMembership): void {
    $editor = User::factory()->create()->givePermissionTo(Grant::STORE_EDIT);
    $first = User::factory()->create();
    $second = User::factory()->create();
    $replacement = User::factory()->create();
    $store = Store::factory()->create(['status' => 'active', 'city' => 'Original city']);
    $store->users()->attach([$first->id, $second->id]);
    $before = storeRetirementState();
    $form = route('stores.edit', $store);

    $response = actingAs($editor)->from($form)->put(route('stores.update', $store), [
        'name' => $store->name,
        'code' => $store->code,
        'city' => 'Proposed city',
        'status' => 'inactive',
        'users' => [$sameMembership ? $second->id : $replacement->id, $first->id],
    ]);

    if (! $sameMembership) {
        $response->assertSessionHasErrors('users')->assertRedirect($form);
        expect(storeRetirementState())->toBe($before);

        return;
    }

    $response->assertRedirect(route('stores'))->assertSessionHasNoErrors();
    expect($store->refresh()->status)->toBe('inactive')->and($store->city)->toBe('Proposed city');
    $after = storeRetirementState();
    unset($before['stores'], $after['stores']);
    expect($after)->toBe($before);
})->with(['different set' => [false], 'same set in reverse order' => [true]]);

it('allows retirement with a cancelled transfer: :dataset', function (string $action, string $endpoint, bool $received): void {
    $admin = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $operator = User::factory()->create()->givePermissionTo(Grant::STORE_EDIT, Grant::STORE_DELETE);
    $source = Store::factory()->create(['status' => 'active']);
    $destination = Store::factory()->create(['status' => 'active']);
    $store = $endpoint === 'source' ? $source : $destination;
    $other = $endpoint === 'source' ? $destination : $source;
    $transfer = retirementTransfer($source, $destination, $admin, partial: $received);
    actingAs($admin);
    if ($received) {
        recordPartialRetirementReceipt($transfer);
    }
    $detail = route('stock-transfers.show', $transfer);
    from($detail)->patch(route('stock-transfers.cancel', $transfer))
        ->assertRedirect($detail)->assertSessionHasNoErrors();

    $item = $transfer->items()->sole();
    expect($transfer->refresh()->status)->toBe('cancelled')
        ->and((int) $item->quantity_sent)->toBe($received ? 10 : 0)
        ->and((int) $item->quantity_received)->toBe($received ? 8 : 0);

    $before = storeRetirementState();
    $otherBefore = $other->refresh()->getRawOriginal();
    actingAs($operator);
    requestStoreRetirement($store, $action)->assertRedirect(route('stores'))->assertSessionHasNoErrors();

    $store->refresh();
    expect($store->trashed())->toBe($action === 'archive')
        ->and($store->status)->toBe($action === 'archive' ? 'active' : 'inactive')
        ->and($other->refresh()->getRawOriginal())->toBe($otherBefore);
    $after = storeRetirementState();
    unset($before['stores'], $after['stores']);
    expect($after)->toBe($before);
})->with('store retirement actions')->with(['source', 'destination'])->with([
    'without a recorded receipt' => [false],
    'with a stale partial receipt' => [true],
]);

it('allows :dataset for the last active store with only a configured register and delivered debt', function (string $action): void {
    $operator = User::factory()->create()->givePermissionTo(Grant::STORE_EDIT, Grant::STORE_DELETE);
    $store = Store::factory()->create(['status' => 'active']);
    $register = CashRegister::factory()->for($store)->create(['status' => 'active']);
    $sale = prepareRetirementSale($store, $operator, SalesOrderStatus::FULFILLED);
    Store::factory()->create(['status' => 'inactive']);
    actingAs($operator);
    $before = storeRetirementState();

    requestStoreRetirement($store, $action)->assertRedirect(route('stores'))->assertSessionHasNoErrors();

    $store->refresh();
    expect($store->trashed())->toBe($action === 'archive')
        ->and($store->status)->toBe($action === 'archive' ? 'active' : 'inactive')
        ->and($store->name === 'Proposed name')->toBe($action === 'edit')
        ->and($register->refresh()->status)->toBe(CashRegisterStatus::ACTIVE)
        ->and($sale->refresh()->payment_status)->toBe(SalesOrderPaymentStatus::PENDING)
        ->and(Store::query()->where('status', 'active')->count())->toBe(0);
    $after = storeRetirementState();
    unset($before['stores'], $after['stores']);
    expect($after)->toBe($before);
})->with('store retirement actions');

it('rejects completing a previously prepared reception directly at an :dataset store', function (string $state): void {
    $admin = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $receiver = User::factory()->create()->givePermissionTo(Grant::RECEPTION_ORDERS_MANAGE);
    $store = Store::factory()->create(['status' => 'active']);
    $receiver->stores()->attach($store);
    actingAs($admin);
    $reception = prepareRetirementReception($store, $admin);
    // A stale request can still refer to rows left by pre-guard retirement.
    if ($state === 'inactive') {
        $store->update(['status' => 'inactive']);
    } else {
        $store->delete();
    }
    $before = storeRetirementState();
    $detail = route('reception-orders.show', $reception);

    actingAs($receiver)->from($detail)->patch(route('reception-orders.complete', $reception))
        ->assertRedirect($detail)->assertSessionHasErrors(['status' => 'The destination store is not eligible.'])
        ->assertSessionMissing('success');
    expect(storeRetirementState())->toBe($before);
})->with(['inactive', 'archived']);

it('preserves reception detail and list history for assigned readers after archive', function (): void {
    $admin = User::factory()->create()->assignRole(RolesEnum::ADMIN);
    $reader = User::factory()->create()->givePermissionTo(Grant::RECEPTION_ORDERS_VIEW);
    $outsider = User::factory()->create()->givePermissionTo(Grant::RECEPTION_ORDERS_VIEW, Grant::STORE_EDIT);
    $store = Store::factory()->create(['status' => 'active']);
    $reader->stores()->attach($store);
    actingAs($admin);
    $reception = prepareRetirementReception($store, $admin);
    $detail = route('reception-orders.show', $reception);
    patch(route('reception-orders.cancel', $reception))->assertRedirect()->assertSessionHasNoErrors();
    expect($reception->refresh()->status)->toBe('cancelled');
    delete(route('stores.destroy', $store))->assertRedirect(route('stores'))->assertSessionHasNoErrors();
    expect($store->refresh()->trashed())->toBeTrue();
    $before = storeRetirementState();

    actingAs($reader);
    get($detail)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('receptionOrder.id', $reception->id)
        ->where('receptionOrder.status', 'cancelled')
        ->where('receptionOrder.store.name', $store->name));
    get(route('reception-orders', ['store_id' => $store->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('receptionOrders.meta.total', 1)->where('receptionOrders.data.0.id', $reception->id)
        ->where('receptionOrders.data.0.store.name', $store->name));
    actingAs($outsider)->getJson($detail)->assertForbidden();
    expect(storeRetirementState())->toBe($before);
});
