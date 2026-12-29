<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->withoutVite();
});

it('exposes only the active fulfiller identity in Administration sale history', function (bool $viaEdit): void {
    $store = Store::factory()->create(['status' => 'active']);
    $viewer = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE);
    $viewer->stores()->attach($store);
    $fulfiller = User::factory()->create(['status' => 'active']);
    $sale = SalesOrder::factory()->for($store)->for($fulfiller, 'fulfiller')->create([
        'origin' => SalesOrderOrigin::ADMINISTRATION,
        'status' => SalesOrderStatus::FULFILLED,
        'fulfilled_at' => now(),
        'total' => '25.00',
    ]);
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];

    $show = route('sales-orders.show', $sale);
    $this->actingAs($viewer);
    if ($viaEdit) {
        $this->get(route('sales-orders.edit', $sale), $headers)->assertRedirect($show)->assertSessionHasNoErrors();
    }

    $this->get($show, $headers)->assertOk()
        ->assertJsonPath('component', 'SalesOrders/Show/Index')
        ->assertJsonPath('props.order.id', $sale->id)
        ->assertJsonPath('props.order.fulfiller', ['id' => $fulfiller->id, 'full_name' => $fulfiller->full_name]);
})->with([
    'Show' => [false],
    'Edit redirects to Show' => [true],
]);

it('retains archived exceptional cancellation history in the original cashier POS sale detail', function (): void {
    $store = Store::factory()->create(['status' => 'active']);
    $cashier = User::factory()->create()->givePermissionTo(Grant::POS_ACCESS);
    $cashier->stores()->attach($store);
    $canceller = User::factory()->create()->givePermissionTo(
        Grant::SHIFTS_MANAGE, Grant::SHIFTS_VIEW, Grant::SHIFTS_VIEW_ALL, Grant::SALES_VIEW, Grant::SALES_VIEW_ALL,
    );
    $canceller->stores()->attach($store);
    $shift = CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')->for($cashier, 'cashier')->create();
    $sale = SalesOrder::factory()->for($store)->for($cashier, 'user')->for($shift)->create(['origin' => SalesOrderOrigin::POS]);
    $cancelledAt = CarbonImmutable::parse('2026-06-16T12:30:00Z');
    $reason = 'Cashier left before resolving this order.';
    $this->travelTo($cancelledAt);

    $this->actingAs($canceller)->patch(route('sales-orders.exceptional-cancel', $sale), [
        'cashier_status' => 'ausente',
        'reason' => $reason,
    ])->assertRedirect(route('sales-orders.show', $sale))->assertSessionHasNoErrors();
    $canceller->update(['first_name' => 'Updated canceller']);
    $canceller->delete();

    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
    $response = $this->actingAs($cashier)->get(route('pos.sales.show', $sale), $headers)->assertOk()
        ->assertJsonPath('component', 'Pos/Sales/Show/Index')
        ->assertJsonPath('props.order.id', $sale->id)
        ->assertJsonPath('props.order.status', SalesOrderStatus::CANCELLED->value)
        ->assertJsonPath('props.order.user.id', $cashier->id)
        ->assertJsonPath('props.order.cancellation_reason', $reason)
        ->assertJsonPath('props.order.cancelled_at', $cancelledAt->toISOString());

    expect([
        'cancelled_by' => $response->json('props.order.cancelled_by'),
        'cancellation_cashier_status' => $response->json('props.order.cancellation_cashier_status'),
    ])->toBe([
        'cancelled_by' => ['id' => $canceller->id, 'full_name' => $canceller->full_name],
        'cancellation_cashier_status' => 'ausente',
    ]);
});
