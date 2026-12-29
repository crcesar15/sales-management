<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum as Grant;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

it('records Administration origin on a create-only save regardless of client origin', function (): void {
    $store = Store::factory()->create(['status' => 'active']);
    $creator = User::factory()->create()->givePermissionTo(Grant::SALES_CREATE);
    $creator->stores()->attach($store);
    $variant = ProductVariant::factory()->for(Product::factory())->create();

    $this->actingAs($creator)->post(route('sales-orders.store'), [
        'store_id' => $store->id,
        'origin' => 'pos',
        'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => '25.00']],
    ])->assertRedirect(route('sales-orders.create'))->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Sales order created successfully.');

    $order = SalesOrder::query()->sole();
    $this->getJson(route('sales-orders.show', $order))->assertForbidden()->assertJsonMissingPath('props.order');
    expect($order->getRawOriginal('origin'))->toBe('administration')
        ->and($order->user_id)->toBe($creator->id)
        ->and($order->store_id)->toBe($store->id)
        ->and($order->cash_register_shift_id)->toBeNull();
});

it('serves scoped historical Administration consultation without opening an editor or assigning an origin', function (): void {
    $this->withoutVite();
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE, Grant::SALES_VIEW_ALL);
    $actor->stores()->attach($store);
    $order = SalesOrder::factory()->for($store)->create();
    $before = $order->refresh()->getRawOriginal();

    $this->actingAs($actor)->get(route('sales-orders.show', $order))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('SalesOrders/Show/Index')->where('order.id', $order->id));
    expect($order->refresh()->getRawOriginal())->toBe($before)
        ->and($order->getRawOriginal('origin'))->toBeNull();
});

it('redirects historical fulfilled debt from Edit to its collection detail', function (): void {
    $this->withoutVite();
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE);
    $actor->stores()->attach($store);
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    Batch::factory()->for($variant)->for($store)->create([
        'expiry_date' => null, 'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0, 'status' => 'active',
    ]);
    $order = SalesOrder::factory()->for($store)->for($actor)->create([
        'status' => SalesOrderStatus::FULFILLED, 'fulfilled_at' => now(), 'total' => '25.00', 'sub_total' => '25.00',
    ]);
    $line = SalesOrderItem::factory()->for($order)->for($variant)->create([
        'quantity' => 1, 'unit_price' => '25.00', 'line_total' => '25.00',
    ]);

    $show = route('sales-orders.show', $order);
    $this->actingAs($actor)->get(route('sales-orders.edit', $order))->assertRedirect($show)->assertSessionHasNoErrors();
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('SalesOrders/Show/Index')
        ->where('order.id', $order->id)
        ->where('order.exact.outstanding_balance', '25.00')
        ->where('collection.can_collect', false)
        ->missing('saleActions')
        ->has('order.items', 1)
        ->where('order.items.0.id', $line->id)
        ->missing('order.items.0.stock'));
    expect($order->refresh()->getRawOriginal('origin'))->toBeNull();
});

it('refuses historical Administration operations without changing order, money or stock', function (string $operation, SalesOrderStatus $status): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(Grant::SALES_VIEW, Grant::SALES_MANAGE);
    $actor->stores()->attach($store);
    $variant = ProductVariant::factory()->for(Product::factory())->create();
    $batch = Batch::factory()->for($variant)->for($store)->create([
        'expiry_date' => null, 'initial_quantity' => 10, 'remaining_quantity' => 10, 'sold_quantity' => 0, 'status' => 'active',
    ]);
    $order = SalesOrder::factory()->for($store)->for($actor)->create([
        'status' => $status, 'total' => '25.00', 'sub_total' => '25.00', 'tax_rate_snapshot' => '0', 'monetary_precision' => 2,
    ]);
    $line = SalesOrderItem::factory()->for($order)->for($variant)->create([
        'quantity' => 1, 'unit_price' => '25.00', 'line_total' => '25.00',
    ]);
    $before = $order->refresh()->getRawOriginal();
    $lineBefore = $line->refresh()->getRawOriginal();
    $stockBefore = $batch->refresh()->getRawOriginal();
    $this->actingAs($actor);

    $response = match ($operation) {
        'edit' => $this->getJson(route('sales-orders.edit', $order)),
        'update' => $this->putJson(route('sales-orders.update', $order), [
            'customer_id' => $order->customer_id, 'is_walk_in' => false, 'discount_type' => 'flat', 'discount_value' => '0',
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => '25.00']],
        ]),
        'validate' => $this->patchJson(route('sales-orders.validate', $order)),
        'cancel' => $this->patchJson(route('sales-orders.cancel', $order), ['reason' => 'Synthetic historical cancellation']),
        'reopen' => $this->patchJson(route('sales-orders.reopen', $order)),
        'preview' => $this->getJson(route('api.v1.sales-orders.handover-preview', $order)),
        'fulfill' => $this->patchJson(route('sales-orders.fulfill', $order), ['handover_token' => (string) Str::uuid()]),
        'advance' => $this->postJson(route('sales-orders.pay', $order), ['payments' => [['payment_method' => 'qr', 'amount' => '5.00']]]),
        default => throw new LogicException('Unknown historical operation: ' . $operation),
    };

    $response->assertForbidden()->assertJsonMissingPath('data')->assertJsonMissingPath('props.order');
    expect($order->refresh()->getRawOriginal())->toBe($before)
        ->and($order->getRawOriginal('origin'))->toBeNull()
        ->and($order->items()->sole()->getRawOriginal())->toBe($lineBefore)
        ->and($order->payments()->count())->toBe(0)
        ->and($order->receivableEntries()->count())->toBe(0)
        ->and($line->stockAllocations()->count())->toBe(0)
        ->and($batch->refresh()->getRawOriginal())->toBe($stockBefore);
})->with([
    'editor' => ['edit', SalesOrderStatus::DRAFT],
    'update' => ['update', SalesOrderStatus::DRAFT],
    'validation' => ['validate', SalesOrderStatus::DRAFT],
    'cancellation' => ['cancel', SalesOrderStatus::DRAFT],
    'reopening' => ['reopen', SalesOrderStatus::VALIDATED],
    'direct handover preview' => ['preview', SalesOrderStatus::VALIDATED],
    'handover' => ['fulfill', SalesOrderStatus::VALIDATED],
    'advance' => ['advance', SalesOrderStatus::VALIDATED],
]);
