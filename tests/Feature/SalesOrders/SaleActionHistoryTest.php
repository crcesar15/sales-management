<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderOrigin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->withoutVite();
});

/** @return array<string, string> */
function saleActionHistoryInertiaHeaders(): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
}

/** @return array{action: string, actor_name: ?string, recorded_at: ?string} */
function saleActionHistoryEntry(string $action, ?User $actor, CarbonImmutable $time): array
{
    return ['action' => $action, 'actor_name' => $actor?->full_name, 'recorded_at' => $time->toISOString()];
}

it('shows real edits, validations and reopening in sale detail without changing existing history or audit access', function (): void {
    $store = Store::factory()->create(['status' => 'active']);
    $creator = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::POS_ACCESS);
    $colleague = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE);
    $creator->stores()->attach($store);
    $colleague->stores()->attach($store);
    $sale = SalesOrder::factory()->for($store)->for($creator, 'user')->create([
        'origin' => SalesOrderOrigin::ADMINISTRATION, 'tax_rate_snapshot' => '0', 'monetary_precision' => 2,
    ]);
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    Batch::factory()->for($variant)->for($store)->create([
        'expiry_date' => null, 'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0, 'status' => 'active',
    ]);
    $payload = [
        'customer_id' => $sale->customer_id, 'is_walk_in' => false, 'discount_type' => 'flat', 'discount_value' => '0',
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => '25.00']],
    ];
    $edit = route('sales-orders.edit', $sale);
    $admin = route('sales-orders.show', $sale);
    $pos = route('pos.sales.show', $sale);
    $editedAt = CarbonImmutable::parse('2026-06-16T12:30:00Z');
    $validatedAt = $editedAt->addMinute();
    $reopenedAt = $validatedAt->addMinute();
    $validatedAgainAt = $reopenedAt->addMinute();
    $this->travelTo($editedAt);
    $this->actingAs($colleague);
    $this->put(route('sales-orders.update', $sale), $payload + ['notes' => 'First edit'])->assertRedirect($edit)->assertSessionHasNoErrors();
    $this->put(route('sales-orders.update', $sale), $payload + ['notes' => 'Second edit'])->assertRedirect($edit)->assertSessionHasNoErrors();
    $this->travelTo($validatedAt);
    $this->patch(route('sales-orders.validate', $sale))->assertRedirect($edit)->assertSessionHasNoErrors();
    $this->travelTo($reopenedAt);
    $this->patch(route('sales-orders.reopen', $sale))->assertRedirect($edit)->assertSessionHasNoErrors();
    $this->travelTo($validatedAgainAt);
    $this->patch(route('sales-orders.validate', $sale))->assertRedirect($edit)->assertSessionHasNoErrors();
    $headers = saleActionHistoryInertiaHeaders();

    $this->get($admin, $headers)->assertRedirect($edit);
    $originalActor = clone $colleague;
    $editDetail = $this->get($edit, $headers)->assertOk()->assertJsonPath('component', 'SalesOrders/Edit/Index');
    $reason = 'Synthetic cancellation after validation';
    $this->patch(route('sales-orders.cancel', $sale), ['reason' => $reason])->assertRedirect($admin)->assertSessionHasNoErrors();
    $colleague->update(['first_name' => 'Former colleague']);
    $colleague->delete();

    $auditor = User::factory()->create()->givePermissionTo(Grant::ACTIVITY_LOGS_VIEW);
    $audit = route('activity-logs', ['filter' => 'sales_order']);
    $auditBefore = $this->actingAs($auditor)->get($audit, $headers)->assertOk()
        ->assertJsonPath('props.activityLogs.data.0.log_name', 'sales_order')->json('props.activityLogs');
    $this->getJson($admin)->assertForbidden();

    $this->actingAs($creator)->getJson($audit)->assertForbidden();
    $adminDetail = $this->get($admin, $headers)->assertOk()->assertJsonPath('component', 'SalesOrders/Show/Index');
    $posDetail = $this->get($pos, $headers)->assertOk()->assertJsonPath('component', 'Pos/Sales/Show/Index');
    foreach ([$adminDetail, $posDetail] as $detail) {
        $detail->assertJsonPath('props.order.user.id', $creator->id)
            ->assertJsonPath('props.order.cancellation_reason', $reason)
            ->assertJsonPath('props.order.cancelled_at', $validatedAgainAt->toISOString())
            ->assertJsonPath('props.order.payments', []);
    }
    $this->get(route('sales-orders'), $headers)->assertOk()
        ->assertJsonPath('props.orders.data.0.id', $sale->id)->assertJsonMissingPath('props.orders.data.0.action_history');
    $this->get(route('pos.sales.index'), $headers)->assertOk()
        ->assertJsonPath('props.orders.data.0.id', $sale->id)->assertJsonMissingPath('props.orders.data.0.action_history');
    $this->actingAs($auditor)->get($audit, $headers)->assertOk()->assertJsonPath('props.activityLogs', $auditBefore);

    $history = static fn (User $actor): array => [
        saleActionHistoryEntry('validated', $actor, $validatedAgainAt),
        saleActionHistoryEntry('reopened', $actor, $reopenedAt),
        saleActionHistoryEntry('validated', $actor, $validatedAt),
        saleActionHistoryEntry('edited', $actor, $editedAt),
        saleActionHistoryEntry('edited', $actor, $editedAt),
    ];
    $editDetail->assertJsonPath('props.order.action_history', $history($originalActor));
    $adminDetail->assertJsonPath('props.order.action_history', $history($colleague));
    $posDetail->assertJsonPath('props.order.action_history', $history($colleague));
});

it('includes only reliably linked manual rows and leaves an unavailable actor unidentified', function (): void {
    $store = Store::factory()->create(['status' => 'active']);
    $viewer = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::POS_ACCESS);
    $viewer->stores()->attach($store);
    $sale = SalesOrder::factory()->for($store)->for($viewer, 'user')->create(['origin' => SalesOrderOrigin::ADMINISTRATION]);
    $other = SalesOrder::factory()->for($store)->for($viewer, 'user')->create();
    $time = CarbonImmutable::parse('2026-06-16T12:30:00Z');
    $headers = saleActionHistoryInertiaHeaders();
    $this->actingAs($viewer);
    $emptyDetail = $this->get(route('sales-orders.show', $other), $headers)->assertOk();

    $this->travelTo($time);
    $missing = User::factory()->create();
    $editDescription = "Order {$sale->id} updated";
    activity('sales_order')->performedOn($sale)->causedBy($missing)->log($editDescription);
    activity('sales_order')->performedOn($sale)->causedBy($viewer)->log("Order {$sale->id} validated");
    activity('sales_order')->performedOn($sale)->causedBy($store)->log("Order {$sale->id} reopened for editing");
    $missing->forceDelete();

    activity('sales_order')->performedOn($other)->causedBy($viewer)->log($editDescription);
    activity('sales_order')->performedOn($viewer)->causedBy($viewer)->log($editDescription);
    activity('sales_order')->causedBy($viewer)->log($editDescription);
    activity('other')->performedOn($sale)->causedBy($viewer)->log($editDescription);
    activity('sales_order')->performedOn($sale)->causedBy($viewer)->event('updated')->log($editDescription);
    activity('sales_order')->performedOn($sale)->causedBy($viewer)->log("$editDescription with metadata");
    activity('sales_order')->performedOn($sale)->causedBy($viewer)->log("Order {$other->id} updated");
    $sale->update(['notes' => 'Automatic model update']);

    $history = [
        saleActionHistoryEntry('reopened', null, $time),
        saleActionHistoryEntry('validated', $viewer, $time),
        saleActionHistoryEntry('edited', null, $time),
    ];
    $this->get(route('sales-orders.show', $sale), $headers)->assertOk()->assertJsonPath('props.order.action_history', $history);
    $this->get(route('pos.sales.show', $sale), $headers)->assertOk()->assertJsonPath('props.order.action_history', $history);
    $emptyDetail->assertJsonPath('props.order.action_history', []);
});

it('keeps sale history behind each channel’s current peer and store access', function (): void {
    $store = Store::factory()->create(['status' => 'active']);
    $viewer = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::POS_ACCESS);
    $viewer->stores()->attach($store);
    CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')->for($viewer, 'cashier')->create();
    $sale = SalesOrder::factory()->for($store)->create(['origin' => SalesOrderOrigin::ADMINISTRATION]);
    $time = CarbonImmutable::parse('2026-06-16T12:30:00Z');
    $this->travelTo($time);
    activity('sales_order')->performedOn($sale)->causedBy($viewer)->log("Order {$sale->id} updated");
    $this->actingAs($viewer);
    $admin = route('sales-orders.show', $sale);
    $pos = route('pos.sales.show', $sale);
    $headers = saleActionHistoryInertiaHeaders();
    $this->getJson($admin)->assertForbidden()->assertJsonMissingPath('props.order');
    $this->getJson($pos)->assertNotFound()->assertJsonMissingPath('props.order');
    $viewer->givePermissionTo(Grant::SALES_VIEW_ALL);
    $history = [saleActionHistoryEntry('edited', $viewer, $time)];
    $adminDetail = $this->get($admin, $headers)->assertOk();
    $posDetail = $this->get($pos, $headers)->assertOk();
    $viewer->stores()->detach($store);
    $this->getJson($admin)->assertForbidden()->assertJsonMissingPath('props.order');
    $this->getJson($pos)->assertNotFound()->assertJsonMissingPath('props.order');
    $adminDetail->assertJsonPath('props.order.action_history', $history);
    $posDetail->assertJsonPath('props.order.action_history', $history);
});
