<?php

declare(strict_types=1);

use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\CustomerReceivableEntry;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderPayment;
use Brick\Math\BigDecimal;

it('reloads exact sales amounts and calculation evidence through the model', function () {
    $amounts = [
        'sub_total' => '100.876543',
        'discount_value' => '1.000001',
        'discount' => '1.000001',
        'tax_amount' => '0.000001',
        'total' => '99.876543',
    ];
    $rate = '10.123456789012345678901234567890';
    $order = SalesOrder::factory()->create($amounts);
    $order->update(['monetary_precision' => '6', 'tax_rate_snapshot' => $rate]);
    $order->refresh();

    expect($order->only(array_keys($amounts)))->toBe($amounts)
        ->and($order->monetary_precision)->toBe(6)
        ->and($order->tax_rate_snapshot)->toBe($rate);

    $order->update(['monetary_precision' => '0']);
    expect($order->refresh()->monetary_precision)->toBe(0);
});

it('keeps applied money, receipt, settlement rounding and excess distinct', function () {
    $attributes = [
        'amount' => '10.125001',
        'tendered_amount' => '10.130001',
        'change_amount' => '0.000001',
        'received_amount' => '10.13',
        'settlement_rounding' => '0.004999',
        'excess_amount' => '0.00',
    ];
    $payment = SalesOrderPayment::factory()->create();
    $payment->update($attributes + ['monetary_precision' => '2']);
    $payment->refresh();

    expect($payment->only(array_keys($attributes)))->toBe($attributes)
        ->and($payment->monetary_precision)->toBe(2);
});

it('reloads six decimals on sales items, shifts, cash movements and receivables', function () {
    $itemAmounts = [
        'unit_price' => '9.000001',
        'line_discount' => '0.000002',
        'line_total' => '8.999999',
        'net_sales_amount' => '8.999999',
    ];
    $shiftAmounts = [
        'opening_balance' => '20.000001',
        'closing_balance' => '30.125001',
        'expected_closing' => '30.125002',
        'difference' => '-0.000001',
    ];
    $item = SalesOrderItem::factory()->for(ProductVariant::factory()->for(Product::factory()))->create($itemAmounts);
    $shift = CashRegisterShift::factory()->create($shiftAmounts);
    $movement = CashRegisterMovement::factory()->create(['amount' => '10.125001']);
    $entry = CustomerReceivableEntry::factory()->create(['amount' => '10.125001']);

    expect($item->refresh()->only(array_keys($itemAmounts)))->toBe($itemAmounts)
        ->and($shift->refresh()->only(array_keys($shiftAmounts)))->toBe($shiftAmounts)
        ->and($movement->refresh()->amount)->toBe('10.125001')
        ->and($entry->refresh()->amount)->toBe('10.125001');
});

it('leaves missing historical evidence null and preserves legacy cent strings', function () {
    $order = SalesOrder::factory()->create(['total' => 90])->refresh();
    $item = SalesOrderItem::factory()->for(ProductVariant::factory()->for(Product::factory()))
        ->create(['net_sales_amount' => '90.00'])->refresh();
    $movement = CashRegisterMovement::factory()->create(['amount' => 50.0])->refresh();
    $payment = SalesOrderPayment::factory()->create(['amount' => 10.12])->refresh();

    expect($order->monetary_precision)->toBeNull()
        ->and($order->tax_rate_snapshot)->toBeNull()
        ->and($order->total)->toBe('90.00')
        ->and($item->net_sales_amount)->toBe('90.00')
        ->and($movement->amount)->toBe('50.00')
        ->and($payment->amount)->toBe('10.12')
        ->and($payment->tendered_amount)->toBeNull()
        ->and($payment->monetary_precision)->toBeNull()
        ->and($payment->received_amount)->toBeNull()
        ->and($payment->settlement_rounding)->toBeNull()
        ->and($payment->excess_amount)->toBeNull();
});

it('keeps exact decimal strings at storage capacity without marking equivalent values dirty', function () {
    $order = (new SalesOrder)->newFromBuilder(['total' => '9999999999.123456', 'discount_value' => '10.125000']);
    expect($order->total)->toBe('9999999999.123456')
        ->and($order->discount_value)->toBe('10.125');

    $order->fill(['total' => BigDecimal::of('9999999999.1234560'), 'discount_value' => '10.125']);

    expect($order->isDirty())->toBeFalse();
});

it('rejects a nonzero seventh decimal without changing the recorded receipt', function () {
    $payment = SalesOrderPayment::factory()->create(['amount' => '10.12'])->refresh();

    expect(fn () => $payment->update(['amount' => '10.1250011']))->toThrow(InvalidArgumentException::class);

    expect($payment->isDirty())->toBeFalse()
        ->and($payment->refresh()->amount)->toBe('10.12')
        ->and(SalesOrderPayment::query()->count())->toBe(1);
});
