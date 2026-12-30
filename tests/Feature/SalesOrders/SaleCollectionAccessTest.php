<?php

declare(strict_types=1);

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\CustomerReceivableEntry;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\SalesOrderStockAllocation;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array<string, array<int, mixed>> */
function collectionState(): array
{
    $state = [];
    foreach ([new SalesOrder, new SalesOrderPayment, new CustomerReceivableEntry, new Batch,
        new SalesOrderStockAllocation, new CashRegisterShift, new CashRegisterMovement] as $model) {
        $table = $model->getTable();
        $state[$table] = DB::table($table)->orderBy('id')->get()->all();
    }

    return $state;
}

function collectionShift(Store $store, User $actor): CashRegisterShift
{
    return CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')->for($actor, 'cashier')->create([
        'opening_balance' => '100.00',
    ]);
}

/** @return array<string, string|bool> */
function collectionReceipt(string $method, string $amount, ?string $reference = null): array
{
    return [
        'operation_id' => (string) Str::uuid(),
        'payment_method' => $method,
        'amount' => $amount,
        'effective_business_date' => '2026-06-16',
        'effective_at' => '2026-06-16T12:30:00Z',
    ] + ($method === 'qr' ? ['qr_confirmed' => true] : [])
        + ($reference === null ? [] : ['reference' => $reference]);
}

/** @pest-property Store $originStore
 * @pest-property Store $receivingStore
 * @pest-property User $creator
 * @pest-property User $collector
 * @pest-property SalesOrder $debtSale
 * @pest-property CashRegisterShift $originalShift
 */
beforeEach(function (): void {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-06-16T12:30:00Z'));
    $this->originStore = Store::factory()->create(['status' => 'active']);
    $this->receivingStore = Store::factory()->create(['status' => 'active']);
    $this->creator = User::factory()->create();
    $this->creator->stores()->attach($this->originStore);
    $this->collector = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE);
    $this->collector->stores()->attach([$this->originStore->id, $this->receivingStore->id]);
    $this->originalShift = CashRegisterShift::factory()->for(CashRegister::factory()->for($this->originStore), 'register')
        ->for($this->creator, 'cashier')->create([
            'status' => CashRegisterShiftStatus::CLOSED,
            'opened_at' => now()->subDay(),
            'closed_at' => now()->subHours(2),
        ]);
    $this->debtSale = SalesOrder::factory()->for($this->originStore)->for($this->creator, 'user')->create([
        'origin' => SalesOrderOrigin::ADMINISTRATION,
        'cash_register_shift_id' => $this->originalShift->id,
        'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => now()->subHours(3),
        'total' => '20.125',
        'sub_total' => '20.125',
    ]);
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    Batch::factory()->for($this->originStore)->for($variant, 'productVariant')->create(['remaining_quantity' => 7, 'sold_quantity' => 3]);
    Batch::factory()->for($this->receivingStore)->for($variant, 'productVariant')->create(['remaining_quantity' => 9]);
    $this->actingAs($this->collector);
});

it('redirects an authorized delivered sale editor to Detail without changing its saved state', function (): void {
    collectionShift($this->receivingStore, $this->collector);
    $edit = route('sales-orders.edit', $this->debtSale);
    $show = route('sales-orders.show', $this->debtSale);
    $before = collectionState();

    $this->get($edit)->assertRedirect($show)->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('SalesOrders/Show/Index')
        ->where('order.id', $this->debtSale->id)
        ->where('order.status', 'fulfilled')
        ->where('order.exact.outstanding_balance', '20.125')
        ->where('collection.can_collect', true)
        ->has('order.payments', 0)
        ->has('order.receipts', 0)
        ->missing('saleActions'));
    expect(collectionState())->toEqual($before);

    $reader = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL);
    $reader->stores()->attach($this->originStore);
    $this->actingAs($reader)->get($edit)->assertForbidden();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page->where('collection.can_collect', false));
    $reader->givePermissionTo(Grant::SALES_MANAGE);
    $reader->stores()->detach($this->originStore);
    $this->get($edit)->assertForbidden();
    $this->get($show)->assertForbidden();
    expect(collectionState())->toEqual($before);
});

it('posts cash and QR in the actual collector shift without moving the original sale or stock', function (bool $advance): void {
    if ($advance) {
        $this->debtSale->update(['status' => SalesOrderStatus::VALIDATED, 'fulfilled_at' => null]);
    }
    $this->collector->givePermissionTo(Grant::SHIFTS_VIEW, Grant::SHIFTS_CLOSE);
    $receivingShift = collectionShift($this->receivingStore, $this->collector);
    $before = collectionState();
    $url = route('sales-orders.pay', $this->debtSale);
    $this->post($url, collectionReceipt('cash', '5.00'))
        ->assertRedirect(route($advance ? 'sales-orders.edit' : 'sales-orders.show', $this->debtSale))->assertSessionHasNoErrors();
    expect($this->debtSale->refresh()->payment_status)->toBe(SalesOrderPaymentStatus::PARTIALLY_PAID)
        ->and($this->debtSale->payments()->sole()->amount)->toBe('5.00');
    $this->post($url, collectionReceipt('qr', '15.13', 'QR-44'))
        ->assertRedirect(route($advance ? 'sales-orders.edit' : 'sales-orders.show', $this->debtSale))->assertSessionHasNoErrors();

    $payments = $this->debtSale->payments()->orderBy('id')->get();
    expect($payments->pluck('user_id')->all())->toBe([$this->collector->id, $this->collector->id])
        ->and($payments->pluck('cash_register_shift_id')->all())->toBe([$receivingShift->id, $receivingShift->id])
        ->and($payments->pluck('receiving_store_id')->all())->toBe([$this->receivingStore->id, $this->receivingStore->id])
        ->and($payments->pluck('amount')->all())->toBe(['5.00', '15.125'])
        ->and($payments->pluck('received_amount')->all())->toBe(['5.00', '15.13'])
        ->and($this->debtSale->refresh()->payment_status)->toBe(SalesOrderPaymentStatus::PAID)
        ->and($this->debtSale->status)->toBe($advance ? SalesOrderStatus::VALIDATED : SalesOrderStatus::COMPLETED)
        ->and($this->debtSale->user_id)->toBe($this->creator->id)
        ->and($this->debtSale->store_id)->toBe($this->originStore->id)
        ->and($this->debtSale->cash_register_shift_id)->toBe($this->originalShift->id)
        ->and($this->debtSale->receivableEntries()->orderBy('id')->pluck('amount')->all())->toBe($advance ? [] : ['5.00', '15.125']);
    $after = collectionState();
    foreach (['batches', 'sales_order_stock_allocations', 'cash_register_shifts', 'cash_register_movements'] as $table) {
        expect($after[$table])->toEqual($before[$table]);
    }

    reviewShiftCount($receivingShift, '105.00')->assertJsonPath('data.exact.cash_sales', '5.00')
        ->assertJsonPath('data.exact.expected_closing', '105.00');

    if (! $advance) {
        $this->creator->delete();
        $this->collector->delete();
        $reader = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL);
        $reader->stores()->attach([$this->originStore->id, $this->receivingStore->id]);
        $this->actingAs($reader)->get(route('sales-orders.show', $this->debtSale))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.user_id', $this->creator->id)->where('order.user.full_name', $this->creator->full_name)
                ->where('order.store_id', $this->originStore->id)->where('order.cash_register_shift_id', $this->originalShift->id)
                ->has('order.payments', 2)
                ->where('order.payments.0.payment_method', 'cash')->where('order.payments.0.exact.amount', '5.00')
                ->where('order.payments.1.payment_method', 'qr')->where('order.payments.1.exact.amount', '15.125')
                ->where('order.payments.1.reference', 'QR-44')
                ->where('order.payments.1.effective_at', '2026-06-16T12:30:00.000000Z')
                ->where('order.payments.1.created_at', '2026-06-16T12:30:00.000000Z')
                ->where('order.payments.0.user_name', $this->collector->full_name)
                ->where('order.payments.1.user_name', $this->collector->full_name)
                ->where('order.payments.1.user_id', $this->collector->id)
                ->where('order.payments.1.cash_register_shift_id', $receivingShift->id)
                ->where('order.payments.1.receiving_store_id', $this->receivingStore->id)
                ->where('order.payments.1.receiving_store_name', $this->receivingStore->name));
        $this->getJson(route('activity-logs'))->assertForbidden();
    }
})->with(['delivered debt' => [false], 'validated advance' => [true]]);

it('keeps retired origin and customer records untouched while collecting proven delivered debt', function (?SalesOrderOrigin $origin, bool $archived): void {
    $this->debtSale->forceFill(['origin' => $origin])->save();
    $customer = Customer::query()->findOrFail($this->debtSale->customer_id);
    $customer->update(['status' => 'inactive']);
    $this->originStore->update(['status' => 'inactive']);
    if ($archived) {
        $this->originStore->delete();
    }
    $receivingShift = collectionShift($this->receivingStore, $this->collector);
    $before = collectionState();
    $this->putJson(route('sales-orders.update', $this->debtSale))->assertForbidden();
    expect(collectionState())->toEqual($before);
    $this->post(route('sales-orders.pay', $this->debtSale), collectionReceipt('qr', '20.13'))
        ->assertRedirect(route('sales-orders.show', $this->debtSale))->assertSessionHasNoErrors();
    expect($this->debtSale->refresh()->origin)->toBe($origin)
        ->and($this->debtSale->customer_id)->toBe($customer->id)
        ->and($this->debtSale->store_id)->toBe($this->originStore->id)
        ->and($this->debtSale->cash_register_shift_id)->toBe($this->originalShift->id)
        ->and($this->debtSale->payments()->sole()->cash_register_shift_id)->toBe($receivingShift->id)
        ->and($this->debtSale->payments()->sole()->amount)->toBe('20.125')
        ->and($customer->refresh()->status)->toBe('inactive')
        ->and($this->originStore->refresh()->status)->toBe('inactive')
        ->and($this->originStore->trashed())->toBe($archived);
    $after = collectionState();
    foreach (['batches', 'sales_order_stock_allocations', 'cash_register_shifts', 'cash_register_movements'] as $table) {
        expect($after[$table])->toEqual($before[$table]);
    }
    $this->get(route('sales-orders.show', $this->debtSale))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.store.name', $this->originStore->name)->where('order.customer.id', $customer->id)
        ->where('order.exact.outstanding_balance', '0.00'));
    $this->getJson(route('api.v1.sales-orders.handover-preview', $this->debtSale))->assertForbidden();
})->with([
    'inactive origin' => [SalesOrderOrigin::ADMINISTRATION, false],
    'archived origin' => [SalesOrderOrigin::ADMINISTRATION, true],
    'archived unknown origin' => [null, true],
]);

it('keeps historical identity, amounts and debt through archive, restore and an authorized identity correction', function (): void {
    $buyer = Customer::query()->findOrFail($this->debtSale->customer_id);
    CustomerReceivableEntry::factory()->create([
        'customer_id' => $buyer->id, 'sales_order_id' => $this->debtSale->id, 'user_id' => $this->creator->id,
        'type' => 'charge', 'amount' => '20.125',
    ]);
    $show = route('sales-orders.show', $this->debtSale);
    $before = collectionState();
    $archiver = User::factory()->create()->givePermissionTo(Grant::CUSTOMERS_DELETE);
    $editor = User::factory()->create()->givePermissionTo(Grant::CUSTOMERS_EDIT);

    $this->actingAs($archiver)->from(route('customers'))->delete(route('customers.destroy', $buyer))
        ->assertRedirect(route('customers'))->assertSessionHasNoErrors();
    expect(collectionState())->toEqual($before);
    $this->actingAs($this->collector)->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.customer.id', $buyer->id)->where('order.customer.tax_id', $buyer->tax_id)
        ->where('order.exact.total', '20.125')->where('order.exact.outstanding_balance', '20.125')
        ->has('order.payments', 0));

    expect(Route::has('customers.restore'))->toBeTrue();
    $this->actingAs($editor)->put(route('customers.restore', $buyer))->assertRedirect()->assertSessionHasNoErrors();
    expect(collectionState())->toEqual($before);
    $this->put(route('customers.update', $buyer), [
        'first_name' => 'Corrected', 'last_name' => 'Customer', 'tax_id' => '001234', 'tax_id_name' => 'Corrected identity',
        'email' => $buyer->email, 'phone' => $buyer->phone, 'status' => $buyer->status,
    ])->assertRedirect(route('customers'))->assertSessionHasNoErrors();
    expect(collectionState())->toEqual($before);
    $this->actingAs($this->collector)->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.id', $this->debtSale->id)->where('order.customer.id', $buyer->id)
        ->where('order.customer.tax_id', '001234')->where('order.customer.tax_id_name', 'Corrected identity')
        ->where('order.customer.display_name', 'Corrected Customer')
        ->where('order.exact.total', '20.125')->where('order.exact.outstanding_balance', '20.125')
        ->has('order.payments', 0));
});

it('collects existing debt for an archived buyer without restoring them or bypassing the receiving shift guard', function (): void {
    $buyer = Customer::query()->findOrFail($this->debtSale->customer_id);
    $charge = CustomerReceivableEntry::factory()->create([
        'customer_id' => $buyer->id, 'sales_order_id' => $this->debtSale->id, 'user_id' => $this->creator->id,
        'type' => 'charge', 'amount' => '20.125',
    ]);
    $archiver = User::factory()->create()->givePermissionTo(Grant::CUSTOMERS_DELETE);
    $original = collectionState();
    $this->actingAs($archiver)->from(route('customers'))->delete(route('customers.destroy', $buyer))
        ->assertRedirect(route('customers'))->assertSessionHasNoErrors();
    expect(collectionState())->toEqual($original);
    $archived = DB::table('customers')->where('id', $buyer->id)->sole();

    $show = route('sales-orders.show', $this->debtSale);
    $pay = route('sales-orders.pay', $this->debtSale);
    $payload = collectionReceipt('qr', '20.13');
    $this->actingAs($this->collector)->from($show)->post($pay, $payload)->assertRedirect($show)->assertSessionHasErrors('payments');
    expect(collectionState())->toEqual($original);

    $shift = collectionShift($this->receivingStore, $this->collector);
    $this->post($pay, $payload)->assertRedirect($show)->assertSessionHasNoErrors();
    $receipt = $this->debtSale->payments()->sole();
    expect($receipt->cash_register_shift_id)->toBe($shift->id)
        ->and($receipt->amount)->toBe('20.125')
        ->and($receipt->received_amount)->toBe('20.13')
        ->and($this->debtSale->refresh()->customer_id)->toBe($buyer->id)
        ->and($this->debtSale->status)->toBe(SalesOrderStatus::COMPLETED)
        ->and($this->debtSale->payment_status)->toBe(SalesOrderPaymentStatus::PAID)
        ->and($this->debtSale->receivableEntries()->where('type', 'charge')->sole()->id)->toBe($charge->id)
        ->and($this->debtSale->receivableEntries()->where('type', 'payment')->sole()->customer_id)->toBe($buyer->id)
        ->and(DB::table('customers')->where('id', $buyer->id)->sole())->toEqual($archived);
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('order.customer.id', $buyer->id)->where('order.exact.total', '20.125')
        ->where('order.exact.outstanding_balance', '0.00')->has('order.payments', 1));
});

it('rejects collection when the originating sale or receiving operation is not currently authorized', function (string $missing, string $method): void {
    $receivingShift = collectionShift($this->receivingStore, $missing === 'foreign cashier' ? $this->creator : $this->collector);
    if ($missing === 'closed shift') {
        $receivingShift->update(['status' => CashRegisterShiftStatus::CLOSED, 'closed_at' => now()]);
    }
    $this->get(route('sales-orders.show', $this->debtSale))->assertOk();
    match ($missing) {
        'consultation grant' => $this->collector->revokePermissionTo(Grant::SALES_VIEW),
        'colleague grant' => $this->collector->revokePermissionTo(Grant::SALES_VIEW_ALL),
        'management grant' => $this->collector->revokePermissionTo(Grant::SALES_MANAGE),
        'origin assignment' => $this->collector->stores()->detach($this->originStore),
        'receiving assignment' => $this->collector->stores()->detach($this->receivingStore),
        'inactive receiving store' => $this->receivingStore->update(['status' => 'inactive']),
        'inactive account' => $this->collector->update(['status' => 'inactive']),
        default => null,
    };
    $before = collectionState();
    $url = route('sales-orders.pay', $this->debtSale);
    $payload = collectionReceipt($method, '4.00');
    if (in_array($missing, ['foreign cashier', 'closed shift'], true)) {
        $this->from(route('sales-orders.show', $this->debtSale))->post($url, $payload)
            ->assertRedirect(route('sales-orders.show', $this->debtSale))->assertSessionHasErrors('payments')
            ->assertSessionDoesntHaveErrors(['payments' => 'The payments field is required.']);
    } elseif ($missing === 'inactive account') {
        $this->postJson($url, $payload)->assertUnauthorized();
    } else {
        $this->postJson($url, $payload)->assertForbidden();
    }
    expect(collectionState())->toEqual($before);
})->with(['consultation grant', 'colleague grant', 'management grant', 'origin assignment', 'receiving assignment', 'inactive receiving store', 'inactive account', 'foreign cashier', 'closed shift'])->with(['cash', 'qr']);

it('rejects an unsupported new receipt and preserves historical methods', function (string $method): void {
    $original = SalesOrderPayment::factory()->for($this->debtSale)->for($this->creator, 'user')->create([
        'payment_method' => $method,
        'amount' => '3.25',
    ]);
    collectionShift($this->receivingStore, $this->collector);
    $before = collectionState();
    $this->postJson(route('sales-orders.pay', $this->debtSale), collectionReceipt($method, '1.00'))
        ->assertUnprocessable()->assertJsonValidationErrors('payment_method');
    expect(collectionState())->toEqual($before);
    $this->get(route('sales-orders.show', $this->debtSale))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('order.payments', 1)->where('order.payments.0.id', $original->id)
        ->where('order.payments.0.payment_method', $method)->where('order.payments.0.exact.amount', '3.25')
        ->where('order.exact.outstanding_balance', '16.875'));
})->with(['transfer', 'credit_card']);

it('does not accept an advance against a historical sale with unproven handover', function (SalesOrderStatus $status): void {
    $this->debtSale->forceFill(['origin' => null, 'status' => $status, 'fulfilled_at' => null])->save();
    collectionShift($this->receivingStore, $this->collector);
    $before = collectionState();
    $this->postJson(route('sales-orders.pay', $this->debtSale), collectionReceipt('qr', '1.00'))
        ->assertForbidden();
    expect(collectionState())->toEqual($before);
})->with([SalesOrderStatus::VALIDATED, SalesOrderStatus::FULFILLED]);

it('cannot use another cashier or receiving shift to collect a POS checkout', function (string $change): void {
    $this->creator->givePermissionTo(Grant::POS_ACCESS);
    $original = collectionShift($this->originStore, $this->creator);
    $variant = ProductVariant::factory()->for(Product::factory()->state(['status' => 'active']))->create(['status' => 'active']);
    Batch::factory()->for($this->originStore)->create([
        'product_variant_id' => $variant->id, 'expiry_date' => now()->addMonth(), 'status' => 'active',
        'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0,
    ]);
    $this->actingAs($this->creator)->post(route('pos.sales.store'), [
        'intent' => 'payment', 'is_walk_in' => true, 'discount_type' => 'flat', 'discount_value' => '0',
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '2.00']],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $sale = SalesOrder::query()->where('origin', SalesOrderOrigin::POS)->sole();
    $preview = route('api.v1.pos.sales.handover-preview', $sale);
    $token = $this->postJson($preview)->assertOk()->json('data.token');

    if ($change === 'colleague') {
        $this->collector->givePermissionTo(Grant::POS_ACCESS);
        collectionShift($this->originStore, $this->collector);
        $this->actingAs($this->collector)->get(route('pos.sales.show', $sale))->assertOk();
    } elseif ($change === 'assignment revoked') {
        $this->creator->stores()->detach($this->originStore);
    } elseif ($change === 'permission revoked') {
        $this->creator->revokePermissionTo(Grant::POS_ACCESS);
    } else {
        $original->update(['status' => CashRegisterShiftStatus::CLOSED, 'closed_at' => now()]);
        if ($change === 'replacement shift') {
            $this->creator->stores()->attach($this->receivingStore);
            collectionShift($this->receivingStore, $this->creator);
        }
    }

    $before = collectionState();
    $complete = $this->postJson(route('pos.sales.complete', $sale), [
        'handover_token' => $token, 'payment_mode' => 'qr', 'qr_amount' => '2.00', 'qr_confirmed' => true,
    ]);
    if ($change === 'permission revoked') {
        $complete->assertForbidden();
        $this->postJson($preview)->assertForbidden();
    } else {
        $message = in_array($change, ['no open shift', 'assignment revoked'], true)
            ? 'No open POS shift was found for this cashier.'
            : 'This POS draft is not available for the current shift.';
        $complete->assertUnprocessable()->assertJsonValidationErrors(['payment' => $message]);
        $this->postJson($preview)->assertUnprocessable()->assertExactJson(['message' => $message]);
    }
    if ($change === 'colleague') {
        $this->postJson(route('sales-orders.pay', $sale), ['payments' => [['payment_method' => 'qr', 'amount' => '2.00']]])->assertForbidden();
    }
    expect(collectionState())->toEqual($before);
})->with(['colleague', 'no open shift', 'replacement shift', 'assignment revoked', 'permission revoked']);
