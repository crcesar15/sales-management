<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Store;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('lets an authorized Administration colleague manage and hand over or cancel without replacing the creator', function (bool $handover): void {
    $this->withoutVite();
    $store = Store::factory()->create(['status' => 'active']);
    $creator = User::factory()->create()->givePermissionTo(Grant::SALES_CREATE);
    $colleague = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_VIEW_ALL, Grant::SALES_MANAGE);
    $creator->stores()->attach($store);
    $colleague->stores()->attach($store);
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    $batch = Batch::factory()->for($variant)->for($store)->create([
        'expiry_date' => null, 'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0, 'status' => 'active',
    ]);
    $items = [['product_variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => '25.00']];
    $this->actingAs($creator)->post(route('sales-orders.store'), ['store_id' => $store->id, 'items' => $items])
        ->assertRedirect(route('sales-orders.create'))->assertSessionHasNoErrors();
    $order = SalesOrder::query()->sole();
    $edit = route('sales-orders.edit', $order);
    $customer = Customer::factory()->create();
    $activity = [
        'log_name' => 'sales_order', 'subject_type' => $order->getMorphClass(), 'subject_id' => $order->id,
        'causer_type' => $colleague->getMorphClass(), 'causer_id' => $colleague->id,
    ];

    $this->actingAs($colleague)->get($edit)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('SalesOrders/Edit/Index')->where('order.id', $order->id)->where('order.user_id', $creator->id));
    $this->put(route('sales-orders.update', $order), [
        'customer_id' => $customer->id, 'is_walk_in' => false, 'discount_type' => 'flat', 'discount_value' => '0',
        'notes' => 'Edited by colleague', 'items' => $items, 'origin' => 'pos',
    ])->assertRedirect($edit)->assertSessionHas('success', 'Sales order updated successfully.');
    expect($order->refresh()->notes)->toBe('Edited by colleague')->and($order->customer_id)->toBe($customer->id);
    $this->assertDatabaseHas('activity_log', $activity + ['description' => "Order {$order->id} updated"]);

    $this->patch(route('sales-orders.validate', $order))->assertRedirect($edit)
        ->assertSessionHas('success', 'Sales order validated successfully.');
    expect($order->refresh()->status)->toBe(SalesOrderStatus::VALIDATED)->and($order->validated_at)->not->toBeNull();
    $this->assertDatabaseHas('activity_log', $activity + ['description' => "Order {$order->id} validated"]);

    if ($handover) {
        $preview = $this->getJson(route('api.v1.sales-orders.handover-preview', $order))->assertOk()
            ->assertJsonPath('data.allocations.0.batch_id', $batch->id)->assertJsonPath('data.allocations.0.quantity', 2);
        $this->patch(route('sales-orders.fulfill', $order), ['handover_token' => $preview->json('data.token')])
            ->assertRedirect(route('sales-orders.show', $order))->assertSessionHas('success', 'Sales order fulfilled successfully.');
        expect($order->refresh()->status)->toBe(SalesOrderStatus::FULFILLED)
            ->and($order->fulfilled_by)->toBe($colleague->id)
            ->and($order->fulfilled_at)->not->toBeNull()
            ->and($order->items()->sole()->stockAllocations()->sole()->batch_id)->toBe($batch->id)
            ->and($order->receivableEntries()->sole()->user_id)->toBe($colleague->id)
            ->and($batch->refresh()->remaining_quantity)->toBe(8);
        $this->assertDatabaseHas('activity_log', $activity + ['description' => "Order {$order->id} fulfilled"]);
    } else {
        $this->patch(route('sales-orders.reopen', $order))->assertRedirect($edit)
            ->assertSessionHas('success', 'Sales order reopened for editing.');
        expect($order->refresh()->status)->toBe(SalesOrderStatus::DRAFT)->and($order->validated_at)->toBeNull();
        $this->assertDatabaseHas('activity_log', $activity + ['description' => "Order {$order->id} reopened for editing"]);

        $reason = 'Synthetic order no longer required';
        $this->patch(route('sales-orders.cancel', $order), ['reason' => $reason])->assertRedirect(route('sales-orders.show', $order))
            ->assertSessionHas('success', 'Sales order cancelled successfully.');
        expect($order->refresh()->status)->toBe(SalesOrderStatus::CANCELLED)
            ->and($order->cancellation_reason)->toBe($reason)
            ->and($order->cancelled_at)->not->toBeNull()
            ->and($order->items()->sole()->stockAllocations()->count())->toBe(0)
            ->and($order->receivableEntries()->count())->toBe(0)
            ->and($batch->refresh()->remaining_quantity)->toBe(10);
        $this->assertDatabaseHas('activity_log', $activity + ['description' => "Order {$order->id} cancelled: {$reason}"]);
    }

    expect($order->payments()->count())->toBe(0)
        ->and($order->user_id)->toBe($creator->id)
        ->and($order->store_id)->toBe($store->id)
        ->and($order->getRawOriginal('origin'))->toBe('administration');
})->with(['handover' => [true], 'reopen and cancel' => [false]]);
