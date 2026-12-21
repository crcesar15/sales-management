<?php

declare(strict_types=1);

/** @pest-property \App\Models\User $admin
 * @pest-property \App\Models\Store $store
 */

use App\Enums\RolesEnum;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderPayment;
use App\Models\Store;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Inertia\Inertia;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-08 14:00:00', 'UTC'));
    $this->seed(SettingsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RolesEnum::ADMIN);
    $this->store = Store::factory()->create(['status' => 'active']);
    $this->actingAs($this->admin)->get(route('home'))->assertSuccessful();
    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion()]);
});

function precisionDashboardSale(Store $store, User $user, ?string $cost, ?string $fulfilledAt = null): SalesOrder
{
    $order = SalesOrder::factory()->create([
        'store_id' => $store->id, 'user_id' => $user->id, 'status' => 'fulfilled', 'payment_status' => 'pending',
        'fulfilled_at' => $fulfilledAt ?? now()->subHour(), 'sub_total' => '10.125', 'total' => '10.125', 'tax_amount' => 0,
    ]);
    $variant = ProductVariant::factory()->create(['product_id' => Product::factory(), 'status' => 'active']);
    $item = SalesOrderItem::factory()->create(['sales_order_id' => $order->id, 'product_variant_id' => $variant->id,
        'quantity' => 1, 'conversion_factor' => 3, 'unit_price' => '10.125', 'line_total' => '10.125', 'net_sales_amount' => '10.125']);
    $batch = Batch::factory()->create(['product_variant_id' => $variant->id, 'store_id' => $store->id, 'unit_cost' => $cost]);
    $item->stockAllocations()->create(['batch_id' => $batch->id, 'quantity' => 3, 'unit_cost' => $cost]);

    return $order;
}

it('counts line revenue once across batches and withholds profit for incomplete coverage', function () {
    $order = precisionDashboardSale($this->store, $this->admin, '0.000000000001');
    $item = $order->items()->sole();
    $item->stockAllocations()->sole()->update(['quantity' => 1]);
    $batch = Batch::factory()->create([
        'product_variant_id' => $item->product_variant_id,
        'store_id' => $this->store->id,
        'unit_cost' => '0.000000000002',
    ]);
    $allocation = $item->stockAllocations()->create([
        'batch_id' => $batch->id, 'quantity' => 2, 'unit_cost' => '0.000000000002',
    ]);

    $this->get(route('home'))->assertSuccessful()
        ->assertJsonPath('props.dashboard.products.0.exact.net_sales', '10.125')
        ->assertJsonPath('props.dashboard.sales.profitability.exact.cost_of_goods', '0.000000000005')
        ->assertJsonPath('props.dashboard.sales.profitability.exact.gross_profit', '10.124999999995');

    $allocation->update(['quantity' => 1]);
    $this->get(route('home'))->assertSuccessful()
        ->assertJsonPath('props.dashboard.sales.profitability.complete', false)
        ->assertJsonPath('props.dashboard.sales.profitability.exact.gross_profit', null)
        ->assertJsonPath('props.dashboard.sales.profitability.exact.known_cost', null);
});

it('reconciles exact historical rows, totals, trend and comparisons without rounding constituent sales', function () {
    precisionDashboardSale($this->store, $this->admin, '0.003333333333');
    precisionDashboardSale($this->store, $this->admin, '0.003333333334');
    precisionDashboardSale($this->store, $this->admin, '0', '2026-11-01 13:00:00');

    $response = $this->get(route('home'))->assertSuccessful();
    $response->assertJsonPath('props.dashboard.sales.net_sales', 20.25)
        ->assertJsonPath('props.dashboard.sales.exact.net_sales', '20.25')
        ->assertJsonPath('props.dashboard.sales.exact.average_sale', '10.125')
        ->assertJsonPath('props.dashboard.comparison.exact.net_sales', '10.125')
        ->assertJsonPath('props.dashboard.products.0.exact.net_sales', '10.125')
        ->assertJsonPath('props.dashboard.products.1.exact.net_sales', '10.125')
        ->assertJsonPath('props.dashboard.sales.profitability.exact.cost_of_goods', '0.020000000001')
        ->assertJsonPath('props.dashboard.sales.profitability.exact.gross_profit', '20.229999999999')
        ->assertJsonPath('props.dashboard.products.0.profitability.exact.cost_of_goods', '0.009999999999');
    $stores = $response->json('props.dashboard.stores.data');
    expect($stores)->toBeArray();
    $store = array_column($stores, null, 'id')[$this->store->id] ?? null;
    expect(data_get($store, 'exact.net_sales'))->toBe('20.25')
        ->and(data_get($store, 'profitability.exact.cost_of_goods'))->toBe('0.020000000001');
    expect(array_column($response->json('props.dashboard.trend.points'), 'exact'))
        ->toContain(['sales' => '20.25', 'comparison' => '10.125']);
});

it('distinguishes unknown, explicit zero and sub-cent cost while withholding incomplete gross profit', function () {
    precisionDashboardSale($this->store, $this->admin, null);
    precisionDashboardSale($this->store, $this->admin, '0');
    precisionDashboardSale($this->store, $this->admin, '0.000000000001');

    $this->get(route('home'))->assertSuccessful()
        ->assertJsonPath('props.dashboard.sales.profitability.complete', false)
        ->assertJsonPath('props.dashboard.sales.profitability.exact.gross_profit', null)
        ->assertJsonPath('props.dashboard.sales.profitability.exact.cost_of_goods', null)
        ->assertJsonPath('props.dashboard.sales.profitability.exact.known_cost', '0.000000000003')
        ->assertJsonPath('props.dashboard.sales.profitability.missing_lines', 1)
        ->assertJsonPath('props.dashboard.products.0.profitability.exact.known_cost', null)
        ->assertJsonPath('props.dashboard.products.1.profitability.exact.cost_of_goods', '0')
        ->assertJsonPath('props.dashboard.products.2.profitability.exact.cost_of_goods', '0.000000000003');
});

it('separates applied collections from cash receipts, discloses legacy cash and uses the saved close', function () {
    $order = precisionDashboardSale($this->store, $this->admin, '0');
    $register = CashRegister::factory()->create(['store_id' => $this->store->id]);
    $open = CashRegisterShift::factory()->create(['cash_register_id' => $register->id, 'opening_balance' => '20.125']);
    $closed = CashRegisterShift::factory()->create(['cash_register_id' => $register->id,
        'status' => 'closed', 'closed_at' => now()->subHour(), 'difference' => '-0.125']);
    $legacy = SalesOrderPayment::factory()->create(['sales_order_id' => $order->id, 'cash_register_shift_id' => $open->id,
        'payment_method' => 'cash', 'amount' => '1.125', 'received_amount' => null, 'created_at' => now()->subMinute()]);
    SalesOrderPayment::factory()->create(['sales_order_id' => $order->id, 'cash_register_shift_id' => $open->id,
        'payment_method' => 'cash', 'amount' => '5.125', 'received_amount' => '5.13', 'settlement_rounding' => '0.005', 'created_at' => now()->subMinute()]);
    SalesOrderPayment::factory()->create(['sales_order_id' => $order->id, 'cash_register_shift_id' => $closed->id,
        'payment_method' => 'cash', 'amount' => '3.875', 'received_amount' => '3.88', 'created_at' => now()->subMinute()]);
    CashRegisterMovement::factory()->create(['cash_register_shift_id' => $open->id, 'type' => 'cash_out', 'amount' => '0.000001']);

    $this->get(route('home'))->assertSuccessful()
        ->assertJsonPath('props.dashboard.collections.total', 10.13)
        ->assertJsonPath('props.dashboard.collections.exact.total', '10.125')
        ->assertJsonPath('props.dashboard.collections.methods.0.exact.amount', '10.125')
        ->assertJsonPath('props.dashboard.shifts.open.0.exact.expected_cash', '26.379999')
        ->assertJsonPath('props.dashboard.shifts.open.0.has_missing_receipt_evidence', true)
        ->assertJsonPath('props.dashboard.shifts.exact.shortages', '0.125')
        ->assertJsonPath('props.dashboard.shifts.exact.overages', '0');
    expect($legacy->refresh()->received_amount)->toBeNull()
        ->and($closed->refresh()->difference)->toBe('-0.125');
});
