<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrderItem;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\SalesOrderService;
use Brick\Math\BigDecimal;

it('persists net revenue allocations that reconcile to the saved sale at fulfillment', function (
    int $precision,
    string $discount,
    string $tax,
    string $total,
    array $amounts,
    array $prices = ['4.00', '4.00', '4.00'],
    string $taxRate = '10',
): void {
    Setting::factory()->create(['key' => 'decimal_precision', 'value' => (string) $precision, 'group' => 'finance']);
    Setting::factory()->create(['key' => 'tax_rate', 'value' => $taxRate, 'group' => 'tax']);

    $store = Store::factory()->create(['status' => 'active']);
    $actor = User::factory()->create()->givePermissionTo(PermissionsEnum::SALES_VIEW, PermissionsEnum::SALES_MANAGE);
    $actor->stores()->attach($store);
    $shift = CashRegisterShift::factory()->create([
        'cash_register_id' => CashRegister::factory()->create(['store_id' => $store])->id,
        'user_id' => $actor->id,
        'status' => 'open',
    ]);

    $items = [];
    foreach ($prices as $price) {
        $variant = ProductVariant::factory()->create(['product_id' => Product::factory()]);
        Batch::factory()->create([
            'product_variant_id' => $variant->id,
            'store_id' => $store->id,
            'status' => 'active',
            'expiry_date' => null,
            'initial_quantity' => 1,
            'remaining_quantity' => 1,
            'sold_quantity' => 0,
        ]);
        $items[] = ['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => $price];
    }

    $service = app(SalesOrderService::class);
    $order = $service->create([
        'customer_id' => Customer::factory()->create()->id,
        'store_id' => $store->id,
        'cash_register_shift_id' => $shift->id,
        'discount_type' => 'flat',
        'discount_value' => $discount,
        'items' => $items,
    ], $actor);
    Setting::set('decimal_precision', '0');

    $validated = $service->validate($order, $actor);
    $preview = $service->previewFulfillment($validated, $actor);
    $fulfilled = $service->fulfill($validated, $preview['token'], $actor)->refresh();
    $fulfilledItems = $fulfilled->items()->orderBy('id')->get();

    expect($fulfilled->status)->toBe(SalesOrderStatus::FULFILLED)
        ->and($fulfilled->monetary_precision)->toBe($precision)
        ->and($fulfilled->total)->toBe($total)
        ->and($fulfilled->tax_amount)->toBe($tax)
        ->and($fulfilledItems->pluck('net_sales_amount')->all())->toBe($amounts);

    $allocated = $fulfilledItems->reduce(fn (BigDecimal $sum, SalesOrderItem $item): BigDecimal => $sum->plus((string) $item->net_sales_amount), BigDecimal::zero());
    expect($allocated->isEqualTo(BigDecimal::of($total)->minus($tax)))->toBeTrue();
})->with([
    'existing cent allocation' => [2, '1.88', '1.01', '11.13', ['3.38', '3.37', '3.37']],
    'historical three-place net' => [3, '1.875', '1.013', '11.138', ['3.375', '3.375', '3.375']],
    'AC-19 line precision exceeds net precision' => [3, '0', '0.00', '20.25', ['10.125', '10.125'], ['10.125', '10.125'], '0'],
    'six-place net' => [6, '1.876544', '1.012346', '11.135802', ['3.374486', '3.374485', '3.374485']],
]);
