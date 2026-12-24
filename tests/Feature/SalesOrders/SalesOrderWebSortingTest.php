<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\UserLocale;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Store;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
});

it('sorts authorized Administration sales before pagination and returns the applied sort', function (string $field, string $direction, int $first, int $second): void {
    $stores = Store::factory()->count(3)->sequence(
        ['name' => 'Bravo'],
        ['name' => 'Charlie'],
        ['name' => 'Alpha'],
    )->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(PermissionsEnum::SALES_VIEW);
    $actor->stores()->attach($stores);

    $orders = [];
    foreach ([
        ['Charlie', '2025-01-02', SalesOrderStatus::FULFILLED, SalesOrderPaymentStatus::PENDING, '20.02', 1],
        ['Alpha', '2025-01-03', SalesOrderStatus::COMPLETED, SalesOrderPaymentStatus::PARTIALLY_PAID, '100.01', 0],
        ['Bravo', '2025-01-01', SalesOrderStatus::VALIDATED, SalesOrderPaymentStatus::PAID, '9.10', 2],
    ] as $index => [$customer, $created, $status, $paymentStatus, $total, $items]) {
        $store = $stores->get($index) ?? throw new LogicException('Missing fixture store.');
        $orders[$index] = SalesOrder::factory()->for($actor)->for($store)->create([
            'customer_id' => Customer::factory()->state(['first_name' => $customer, 'last_name' => 'Sorting']),
            'created_at' => $created,
            'status' => $status->value,
            'payment_status' => $paymentStatus->value,
            'sub_total' => $total,
            'total' => $total,
        ]);

        if ($items > 0) {
            SalesOrderItem::factory()->count($items)->for($orders[$index])->create([
                'product_variant_id' => ProductVariant::factory()->for(Product::factory()),
            ]);
        }
    }

    // Both excluded rows would sort ahead of the authorized rows by ascending total.
    SalesOrder::factory()->for($actor)->for(Store::factory()->state(['status' => 'active']))->create([
        'total' => '1.00',
        'created_at' => '2025-01-04',
    ]);
    SalesOrder::factory()->for($stores->firstOrFail())->create([
        'total' => '2.00',
        'created_at' => '2025-01-05',
    ]);

    $expectedFirst = $orders[$first] ?? throw new LogicException('Missing first expected order.');
    $expectedSecond = $orders[$second] ?? throw new LogicException('Missing second expected order.');

    $this->actingAs($actor)->get(route('sales-orders', [
        'order_by' => $field,
        'order_direction' => $direction,
        'per_page' => 2,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('SalesOrders/Index')
        ->where('orders.meta.total', 3)
        ->where('orders.meta.last_page', 2)
        ->where('orders.meta.per_page', 2)
        ->has('orders.data', 2)
        ->where('orders.data.0.id', $expectedFirst->id)
        ->where('orders.data.1.id', $expectedSecond->id)
        ->where('filters.order_by', $field)
        ->where('filters.order_direction', $direction)
    );
})->with([
    'order number asc' => ['id', 'asc', 0, 1],
    'customer desc' => ['customer', 'desc', 0, 2],
    'store asc' => ['store', 'asc', 2, 0],
    'created date asc' => ['created_at', 'asc', 2, 0],
    'status desc' => ['status', 'desc', 2, 0],
    'payment asc' => ['payment_status', 'asc', 2, 1],
    'item count desc' => ['items_count', 'desc', 2, 0],
    'total asc' => ['total', 'asc', 2, 0],
]);

it('keeps newest-created-first order when no sort is requested and reports that default', function (): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(PermissionsEnum::SALES_VIEW);
    $actor->stores()->attach($store);
    [$middle, $newest, $oldest] = SalesOrder::factory()->for($store)->for($actor)->count(3)->sequence(
        ['created_at' => '2025-01-02'],
        ['created_at' => '2025-01-03'],
        ['created_at' => '2025-01-01'],
    )->create()->all();

    $this->actingAs($actor)->get(route('sales-orders'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('SalesOrders/Index')
        ->has('orders.data', 3)
        ->where('orders.data.0.id', $newest->id)
        ->where('orders.data.1.id', $middle->id)
        ->where('orders.data.2.id', $oldest->id)
        ->where('filters.order_by', 'created_at')
        ->where('filters.order_direction', 'desc')
    );
});

it('rejects an unapproved Administration sort without returning sales or changing the list', function (string $field, string $direction, string $error): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(PermissionsEnum::SALES_VIEW);
    $actor->stores()->attach($store);
    $order = SalesOrder::factory()->for($store)->for($actor)->create();

    $this->actingAs($actor)->getJson(route('sales-orders', [
        'order_by' => $field,
        'order_direction' => $direction,
    ]))->assertUnprocessable()
        ->assertOnlyJsonValidationErrors($error)
        ->assertJsonMissingPath('props.orders');

    $this->get(route('sales-orders'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('orders.meta.total', 1)
        ->has('orders.data', 1)
        ->where('orders.data.0.id', $order->id)
    );
})->with([
    'unapproved field' => ['updated_at', 'asc', 'order_by'],
    'unapproved direction' => ['created_at', 'sideways', 'order_direction'],
]);

it('sorts visible labels in the current Administration language before pagination', function (UserLocale $locale, string $field): void {
    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create(['locale' => $locale->value])->givePermissionTo(PermissionsEnum::SALES_VIEW);
    $actor->stores()->attach($store);
    $walkInDraft = SalesOrder::factory()->for($store)->for($actor)->create([
        'customer_id' => null,
        'status' => SalesOrderStatus::DRAFT->value,
        'payment_status' => SalesOrderPaymentStatus::VOIDED->value,
    ]);
    $namedCancelled = SalesOrder::factory()->for($store)->for($actor)->create([
        'customer_id' => Customer::factory()->state(['first_name' => 'María', 'last_name' => 'Sorting']),
        'status' => SalesOrderStatus::CANCELLED->value,
        'payment_status' => SalesOrderPaymentStatus::PAID->value,
    ]);
    [$first, $second] = $locale === UserLocale::SPANISH ? [$walkInDraft, $namedCancelled] : [$namedCancelled, $walkInDraft];

    foreach ([1 => $first, 2 => $second] as $number => $order) {
        $this->actingAs($actor)->get(route('sales-orders', [
            'order_by' => $field,
            'order_direction' => 'asc',
            'per_page' => 1,
            'page' => $number,
        ]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('orders.meta.total', 2)
            ->where('orders.meta.current_page', $number)
            ->where('orders.data.0.id', $order->id)
            ->where('filters.order_by', $field)
            ->where('filters.order_direction', 'asc')
        );
    }
})->with([UserLocale::SPANISH, UserLocale::ENGLISH])->with(['status', 'payment_status', 'customer']);
