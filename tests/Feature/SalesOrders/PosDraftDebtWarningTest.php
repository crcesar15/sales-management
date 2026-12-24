<?php

declare(strict_types=1);

use App\Enums\CashRegisterShiftStatus;
use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/** @pest-property Store $sellingStore
 * @pest-property Customer $buyer
 * @pest-property User $cashier
 * @pest-property CashRegisterShift $shift
 * @pest-property SalesOrder $draft
 * @pest-property string $debtUrl
 */
beforeEach(function (): void {
    $this->sellingStore = Store::factory()->create(['status' => 'active']);
    $this->buyer = Customer::factory()->create(['status' => 'active']);
    $this->cashier = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS, Grant::SALES_VIEW, Grant::SALES_MANAGE);
    $this->cashier->stores()->attach($this->sellingStore);
    $this->shift = CashRegisterShift::factory()
        ->for(CashRegister::factory()->for($this->sellingStore), 'register')
        ->for($this->cashier, 'cashier')->create();
    $this->draft = SalesOrder::factory()->for($this->sellingStore)->for($this->cashier, 'user')->for($this->shift)
        ->create(['origin' => SalesOrderOrigin::POS, 'customer_id' => null, 'total' => '999.00']);
    $this->debtUrl = route('api.v1.sales-orders.customer-debt', [
        'channel' => 'administration',
        'customer_id' => $this->buyer->id,
        'store_id' => $this->sellingStore->id,
        'sales_order_id' => $this->draft->id,
    ]);
});

it('returns only exact company-wide delivered debt when the cashier edits their own POS draft in Administration', function (): void {
    $foreignStore = Store::factory()->create(['status' => 'active']);
    $delivered = SalesOrder::factory()->for($this->buyer)->state([
        'origin' => SalesOrderOrigin::ADMINISTRATION,
        'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => now()->subHour(),
    ]);
    $delivered->for($this->sellingStore)->for($this->cashier, 'user')->create(['total' => '1.000001']);
    $delivered->for($foreignStore)->create(['total' => '6.123456']);

    $this->actingAs($this->cashier)->get(route('sales-orders.edit', $this->draft))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('SalesOrders/Edit/Index')
            ->where('order.id', $this->draft->id)
            ->where('saleActions.edit', true)
            ->where('saleActions.manage', false));
    $this->getJson($this->debtUrl)->assertOk()->assertExactJson(['data' => ['outstanding_balance' => '7.123457']]);
});

it('does not disclose Administration debt for a POS draft outside its original cashier and open shift', function (string $context): void {
    $actor = $this->cashier;
    if ($context === 'peer') {
        $actor = User::factory()->create()
            ->givePermissionTo(Grant::POS_ACCESS, Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE);
        $actor->stores()->attach($this->sellingStore);
        CashRegisterShift::factory()
            ->for(CashRegister::factory()->for($this->sellingStore), 'register')
            ->for($actor, 'cashier')->create();
    } else {
        $this->shift->update(['status' => CashRegisterShiftStatus::CLOSED, 'closed_at' => now()]);
    }

    $this->actingAs($actor)->getJson($this->debtUrl)->assertForbidden()->assertJsonMissingPath('data');
})->with(['closed shift', 'peer']);
