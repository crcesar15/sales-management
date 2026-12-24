<?php

declare(strict_types=1);

/** @pest-property \App\Models\Store $store
 * @pest-property \App\Models\Store $otherAssignedStore
 * @pest-property \App\Models\Store $unassignedStore
 * @pest-property \App\Models\User $cashier
 * @pest-property \App\Models\User $otherCashier
 * @pest-property \App\Models\CashRegister $register
 * @pest-property \App\Models\CashRegisterShift $shift
 */

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->withoutVite();
    $this->store = Store::factory()->create(['status' => 'active']);
    $this->otherAssignedStore = Store::factory()->create(['status' => 'active']);
    $this->unassignedStore = Store::factory()->create(['status' => 'active']);
    $this->cashier = User::factory()->create();
    $this->cashier->stores()->attach([$this->store->id, $this->otherAssignedStore->id]);
    $this->cashier->givePermissionTo(PermissionsEnum::POS_ACCESS->value);
    $this->otherCashier = User::factory()->create();
    $this->otherCashier->stores()->attach($this->store);
    $this->register = CashRegister::factory()->create(['store_id' => $this->store]);
    $this->shift = CashRegisterShift::factory()->create([
        'cash_register_id' => $this->register,
        'user_id' => $this->cashier,
        'status' => CashRegisterShiftStatus::OPEN->value,
    ]);
});

it('SalesAccess shows own sales and shared drafts with view-all in the active shift store', function (): void {
    $this->cashier->givePermissionTo(PermissionsEnum::SALES_VIEW_ALL);
    $ownSale = SalesOrder::factory()->create([
        'user_id' => $this->cashier,
        'store_id' => $this->store,
        'cash_register_shift_id' => $this->shift,
        'status' => SalesOrderStatus::COMPLETED->value,
        'payment_status' => SalesOrderPaymentStatus::PAID->value,
    ]);
    $sharedDraft = SalesOrder::factory()->create([
        'user_id' => $this->otherCashier,
        'store_id' => $this->store,
        'status' => SalesOrderStatus::DRAFT->value,
    ]);
    SalesOrder::factory()->create([
        'user_id' => $this->otherCashier,
        'store_id' => $this->store,
        'status' => SalesOrderStatus::COMPLETED->value,
    ]);
    SalesOrder::factory()->create([
        'user_id' => $this->cashier,
        'store_id' => $this->otherAssignedStore,
        'status' => SalesOrderStatus::COMPLETED->value,
    ]);
    SalesOrder::factory()->create([
        'user_id' => $this->otherCashier,
        'store_id' => $this->otherAssignedStore,
        'status' => SalesOrderStatus::DRAFT->value,
    ]);

    $expectedIds = collect([$ownSale->id, $sharedDraft->id])->sort()->values()->all();

    $this->actingAs($this->cashier)
        ->get(route('pos.sales.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Pos/Sales/Index')
            ->where('currentShiftId', $this->shift->id)
            ->where('orders.data', fn ($orders): bool => $orders->pluck('id')->sort()->values()->all() === $expectedIds)
        );
});

it('includes the current cashiers open draft count', function (): void {
    SalesOrder::factory()->count(2)->create([
        'origin' => 'pos',
        'user_id' => $this->cashier,
        'store_id' => $this->store,
        'cash_register_shift_id' => $this->shift,
        'status' => SalesOrderStatus::DRAFT->value,
        'payment_status' => SalesOrderPaymentStatus::PENDING->value,
    ]);

    $this->actingAs($this->cashier)
        ->get(route('pos.sales.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('currentShiftDraftCount', 2));
});

it('displays a saved customers tax ID name instead of Walk-in', function (): void {
    $customer = Customer::factory()->create([
        'first_name' => '',
        'last_name' => '',
        'tax_id_name' => 'Acme Retail',
    ]);
    $order = SalesOrder::factory()->create([
        'customer_id' => $customer->id,
        'user_id' => $this->cashier,
        'store_id' => $this->store,
        'cash_register_shift_id' => $this->shift,
        'status' => SalesOrderStatus::DRAFT->value,
        'payment_status' => SalesOrderPaymentStatus::PENDING->value,
    ]);

    $this->actingAs($this->cashier)
        ->get(route('pos.sales.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('orders.data.0.id', $order->id)
            ->where('orders.data.0.customer.id', $customer->id)
            ->where('orders.data.0.customer.display_name', 'Acme Retail')
            ->where('orders.data.0.customer.tax_id', $customer->tax_id));
});

it('shows only own sales from assigned stores without an open shift', function (): void {
    $this->shift->delete();

    $firstStoreSale = SalesOrder::factory()->create([
        'user_id' => $this->cashier,
        'store_id' => $this->store,
        'status' => SalesOrderStatus::COMPLETED->value,
    ]);
    $secondStoreDraft = SalesOrder::factory()->create([
        'user_id' => $this->cashier,
        'store_id' => $this->otherAssignedStore,
        'status' => SalesOrderStatus::DRAFT->value,
    ]);
    SalesOrder::factory()->create([
        'user_id' => $this->cashier,
        'store_id' => $this->unassignedStore,
        'status' => SalesOrderStatus::COMPLETED->value,
    ]);
    SalesOrder::factory()->create([
        'user_id' => $this->otherCashier,
        'store_id' => $this->store,
        'status' => SalesOrderStatus::DRAFT->value,
    ]);

    $expectedIds = collect([$firstStoreSale->id, $secondStoreDraft->id])->sort()->values()->all();

    $this->actingAs($this->cashier)
        ->get(route('pos.sales.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Pos/Sales/Index')
            ->where('currentShiftId', null)
            ->where('orders.data', fn ($orders): bool => $orders->pluck('id')->sort()->values()->all() === $expectedIds)
        );
});

it('applies search status and date filters to visible sales', function (): void {
    $matchingOrder = SalesOrder::factory()->create([
        'user_id' => $this->cashier,
        'store_id' => $this->store,
        'status' => SalesOrderStatus::COMPLETED->value,
        'created_at' => now(),
    ]);
    SalesOrder::factory()->create([
        'user_id' => $this->cashier,
        'store_id' => $this->store,
        'status' => SalesOrderStatus::DRAFT->value,
        'created_at' => now(),
    ]);
    SalesOrder::factory()->create([
        'user_id' => $this->cashier,
        'store_id' => $this->store,
        'status' => SalesOrderStatus::COMPLETED->value,
        'created_at' => now()->subDays(2),
    ]);

    $this->actingAs($this->cashier)
        ->get(route('pos.sales.index', [
            'search' => (string) $matchingOrder->id,
            'status' => SalesOrderStatus::COMPLETED->value,
            'from' => now()->toDateString(),
            'to' => now()->toDateString(),
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('orders.data', 1)
            ->where('orders.data.0.id', $matchingOrder->id)
        );
});

it('SalesAccess allows read-only access to own sales and view-all shared drafts', function (): void {
    $this->cashier->givePermissionTo(PermissionsEnum::SALES_VIEW_ALL);
    $ownSale = SalesOrder::factory()->create([
        'user_id' => $this->cashier,
        'store_id' => $this->store,
        'status' => SalesOrderStatus::COMPLETED->value,
    ]);
    $sharedDraft = SalesOrder::factory()->create([
        'user_id' => $this->otherCashier,
        'store_id' => $this->store,
        'status' => SalesOrderStatus::DRAFT->value,
    ]);

    foreach ([$ownSale, $sharedDraft] as $order) {
        $this->actingAs($this->cashier)
            ->get(route('pos.sales.show', $order))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Pos/Sales/Show/Index')
                ->where('order.id', $order->id)
            );
    }
});

it('SalesAccess hides peer drafts from POS-only lists, searches and direct IDs', function (string $surface): void {
    $ownDraft = SalesOrder::factory()->for($this->cashier)->for($this->store)->create(['cash_register_shift_id' => $this->shift->id, 'origin' => 'pos']);
    $peerDraft = SalesOrder::factory()->for($this->otherCashier)->for($this->store)
        ->for(Customer::factory()->state(['first_name' => 'PeerDraftSaleAccess']))->create();

    $this->actingAs($this->cashier);
    match ($surface) {
        'list' => $this->get(route('pos.sales.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('orders.data', 1)->where('orders.data.0.id', $ownDraft->id)->where('currentShiftDraftCount', 1)),
        'search' => $this->get(route('pos.sales.index', ['search' => 'PeerDraftSaleAccess']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('orders.data', 0)),
        'direct' => $this->getJson(route('pos.sales.show', $peerDraft))->assertNotFound()->assertJsonMissingPath('props.order'),
        default => throw new LogicException('Unknown POS sales surface: ' . $surface),
    };
})->with(['list', 'search', 'direct']);

it('SalesAccess keeps a peer draft read-only even when consultation is granted', function (): void {
    $this->cashier->givePermissionTo(PermissionsEnum::SALES_VIEW_ALL);
    $peerShift = CashRegisterShift::factory()->create([
        'cash_register_id' => CashRegister::factory()->for($this->store),
        'user_id' => $this->otherCashier->id,
        'status' => CashRegisterShiftStatus::OPEN,
    ]);
    $peerDraft = SalesOrder::factory()->for($this->otherCashier)->for($this->store)->create(['cash_register_shift_id' => $peerShift->id, 'origin' => 'pos']);

    $this->actingAs($this->cashier)->get(route('pos.sales.show', $peerDraft))->assertOk();
    $this->get(route('pos.sales.edit', $peerDraft))->assertRedirect(route('pos'));
    $this->get(route('pos.sales.payment', $peerDraft))->assertRedirect(route('pos'));
});

it('SalesAccess hides own sales after POS store assignment is removed', function (): void {
    $this->cashier->givePermissionTo(PermissionsEnum::SALES_VIEW_ALL);
    $order = SalesOrder::factory()->for($this->cashier)->for($this->store)->create(['cash_register_shift_id' => $this->shift->id]);

    $this->actingAs($this->cashier)->get(route('pos.sales.show', $order))->assertOk();
    $this->cashier->stores()->detach();
    $this->getJson(route('pos.sales.show', $order))->assertNotFound()->assertJsonMissingPath('props.order');
    $this->get(route('pos.sales.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('orders.data', 0)->where('currentShiftDraftCount', 0));
});

it('does not expose orders outside the POS visibility scope', function (): void {
    $otherCashierSale = SalesOrder::factory()->create([
        'user_id' => $this->otherCashier,
        'store_id' => $this->store,
        'status' => SalesOrderStatus::COMPLETED->value,
    ]);
    $otherStoreDraft = SalesOrder::factory()->create([
        'user_id' => $this->otherCashier,
        'store_id' => $this->otherAssignedStore,
        'status' => SalesOrderStatus::DRAFT->value,
    ]);

    $this->actingAs($this->cashier)->get(route('pos.sales.show', $otherCashierSale))->assertNotFound();
    $this->actingAs($this->cashier)->get(route('pos.sales.show', $otherStoreDraft))->assertNotFound();
});

it('requires POS access permission', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson(route('pos.sales.index'))->assertForbidden();
});

it('redirects guests to login', function (): void {
    $this->get(route('pos.sales.index'))->assertRedirect(route('login'));
});
