<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderPayment;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

it('transports six-decimal sale, item and payment evidence in Sales and POS detail without changing the numeric fields', function (): void {
    $actor = User::factory()->create();
    $store = Store::factory()->create();
    $actor->stores()->attach($store);
    $actor->givePermissionTo([PermissionsEnum::SALES_VIEW->value, PermissionsEnum::POS_ACCESS->value]);

    $saleAmounts = [
        'discount_value' => '0.000001',
        'sub_total' => '10.000001',
        'discount' => '0.000001',
        'tax_amount' => '0.125001',
        'total' => '10.125001',
    ];
    $rate = '1.25001000000000000001';
    $order = SalesOrder::factory()->for($actor)->for($store)->create($saleAmounts + [
        'status' => SalesOrderStatus::FULFILLED->value,
        'payment_status' => SalesOrderPaymentStatus::PARTIALLY_PAID->value,
        'monetary_precision' => 6,
        'tax_rate_snapshot' => $rate,
    ]);
    $itemAmounts = [
        'unit_price' => '10.000002',
        'line_discount' => '0.000001',
        'line_total' => '10.000001',
    ];
    SalesOrderItem::factory()->for($order)->for(ProductVariant::factory()->for(Product::factory()))
        ->create($itemAmounts + ['quantity' => 1]);
    SalesOrderPayment::factory()->for($order)->for($actor)->create([
        'amount' => '0.10',
        'tendered_amount' => '0.100002',
        'change_amount' => '0.000001',
        'received_amount' => '0.100001',
        'settlement_rounding' => '0.00',
        'excess_amount' => '0.000001',
        'monetary_precision' => 6,
    ]);
    SalesOrderPayment::factory()->for($order)->for($actor)->create(['amount' => '0.20']);

    actingAs($actor);
    foreach (['sales-orders.show' => 'SalesOrders/Show/Index', 'pos.sales.show' => 'Pos/Sales/Show/Index'] as $route => $component) {
        get(route($route, $order))->assertOk()->assertInertia(function (AssertableInertia $page) use ($component, $saleAmounts, $itemAmounts, $rate): void {
            $page->component($component)
                ->where('order.exact', $saleAmounts + [
                    'applied_amount' => '0.30',
                    'outstanding_balance' => '9.825001',
                    'monetary_precision' => 6,
                    'tax_rate_snapshot' => $rate,
                ])
                ->where('order.outstanding_balance', 9.83)
                ->where('order.items.0.exact', $itemAmounts)
                ->where('order.payments.0.exact', [
                    'amount' => '0.10',
                    'tendered_amount' => '0.100002',
                    'change_amount' => '0.000001',
                    'received_amount' => '0.100001',
                    'settlement_rounding' => '0.00',
                    'excess_amount' => '0.000001',
                    'monetary_precision' => 6,
                ])
                ->where('order.payments.0.amount', 0.10)
                ->where('order.payments.0.tendered_amount', 0.100002)
                ->where('order.payments.0.change_amount', 0.000001);

            foreach ($saleAmounts as $field => $amount) {
                $page->where("order.{$field}", (float) $amount);
            }
            foreach ($itemAmounts as $field => $amount) {
                $page->where("order.items.0.{$field}", (float) $amount);
            }
        });
    }
});

it('keeps missing historical evidence null and avoids payment queries per row on the sales list', function (): void {
    $actor = User::factory()->create();
    $store = Store::factory()->create();
    $actor->stores()->attach($store);
    $actor->givePermissionTo(PermissionsEnum::SALES_VIEW->value);
    $order = SalesOrder::factory()->for($actor)->for($store)->create([
        'total' => '10.12',
        'created_at' => now(),
    ]);
    SalesOrderPayment::factory()->for($order)->for($actor)->create(['amount' => '10.12']);
    SalesOrder::factory()->for($actor)->for($store)->create([
        'status' => SalesOrderStatus::CANCELLED->value,
        'total' => '10.125001',
        'created_at' => now()->subMinute(),
    ]);
    SalesOrder::factory()->for($actor)->for($store)->create([
        'total' => '10.125001',
        'created_at' => now()->subMinutes(2),
    ]);

    actingAs($actor);
    DB::enableQueryLog();
    try {
        $response = get(route('sales-orders'));
        $paymentQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'sales_order_payments'));
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('SalesOrders/Index')
        ->has('orders.data', 3)
        ->where('orders.data.0.total', 10.12)
        ->where('orders.data.0.exact.total', '10.12')
        ->where('orders.data.0.outstanding_balance', 0)
        ->where('orders.data.0.exact.outstanding_balance', '0.00')
        ->where('orders.data.0.exact.monetary_precision', null)
        ->where('orders.data.0.exact.tax_rate_snapshot', null)
        ->where('orders.data.0.payments.0.tendered_amount', null)
        ->where('orders.data.0.payments.0.change_amount', 0)
        ->where('orders.data.0.payments.0.exact', [
            'amount' => '10.12',
            'tendered_amount' => null,
            'change_amount' => '0.00',
            'received_amount' => null,
            'settlement_rounding' => null,
            'excess_amount' => null,
            'monetary_precision' => null,
        ])
        ->where('orders.data.1.outstanding_balance', 0)
        ->where('orders.data.1.exact.outstanding_balance', '0.00')
        ->where('orders.data.2.outstanding_balance', 10.13)
        ->where('orders.data.2.exact.outstanding_balance', '10.125001'));
    expect($paymentQueries)->toHaveCount(1);
});

it('adds the exact total and saved precision to the compact POS list without including detail evidence', function (): void {
    $actor = User::factory()->create();
    $store = Store::factory()->create();
    $actor->stores()->attach($store);
    $actor->givePermissionTo(PermissionsEnum::POS_ACCESS->value);
    $order = SalesOrder::factory()->for($actor)->for($store)->create([
        'total' => '10.125001',
        'monetary_precision' => 6,
        'tax_rate_snapshot' => '3.1234567',
    ]);

    actingAs($actor);
    get(route('pos.sales.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Pos/Sales/Index')
        ->where('orders.data.0.id', $order->id)
        ->where('orders.data.0.total', 10.125001)
        ->where('orders.data.0.exact', ['total' => '10.125001', 'monetary_precision' => 6])
        ->missing('orders.data.0.payments')
        ->missing('orders.data.0.items'));
});

it('does not expose monetary evidence to a user outside the sale visibility scope', function (): void {
    $actor = User::factory()->create();
    $actor->givePermissionTo([PermissionsEnum::SALES_VIEW->value, PermissionsEnum::POS_ACCESS->value]);
    $order = SalesOrder::factory()->create([
        'status' => SalesOrderStatus::FULFILLED->value,
        'total' => '10.125001',
        'monetary_precision' => 6,
        'tax_rate_snapshot' => '3.1234567',
    ]);

    actingAs($actor);
    getJson(route('sales-orders.show', $order))->assertForbidden()->assertJsonMissingPath('props.order.exact');
    getJson(route('pos.sales.show', $order))->assertNotFound()->assertJsonMissingPath('props.order.exact');
});
