<?php

declare(strict_types=1);

use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\CustomerReceivableEntry;
use App\Models\SalesOrder;
use App\Models\SalesOrderPayment;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\SalesOrderService;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @pest-property Factory<SalesOrder> $deliveredSale
 * @pest-property User $actor
 */
beforeEach(function (): void {
    $this->actor = User::factory()->create()->givePermissionTo(PermissionsEnum::SALES_VIEW, PermissionsEnum::SALES_MANAGE);
    $store = Store::factory()->create(['status' => 'active']);
    $this->actor->stores()->attach($store);
    CashRegisterShift::factory()->for(CashRegister::factory()->for($store), 'register')->for($this->actor, 'cashier')->create();
    $this->deliveredSale = SalesOrder::factory()->for($this->actor)->for($store)->state(['status' => SalesOrderStatus::FULFILLED, 'fulfilled_at' => now()]);
    $this->actingAs($this->actor);
    Setting::factory()->create(['key' => 'decimal_precision', 'value' => '2', 'group' => 'finance']);
});

it('settles only the exact debt and records the receipt separately', function (string $debt, int $precision, string $received, string $rounding): void {
    Setting::set('decimal_precision', (string) $precision);
    $order = $this->deliveredSale->createOne(['total' => $debt]);
    app(SalesOrderService::class)->pay($order, [['payment_method' => 'cash', 'amount' => $received]], $this->actor);

    $payment = $order->payments()->sole();
    expect($payment->amount)->toBe($debt)
        ->and($payment->received_amount)->toBe($received)
        ->and($payment->settlement_rounding)->toBe($rounding)
        ->and($payment->excess_amount)->toBe('0.00')
        ->and($payment->monetary_precision)->toBe($precision)
        ->and(CustomerReceivableEntry::query()->sole()->amount)->toBe($debt)
        ->and($order->refresh()->total)->toBe($debt)
        ->and($order->payment_status)->toBe(SalesOrderPaymentStatus::PAID)
        ->and($order->status)->toBe(SalesOrderStatus::COMPLETED);
})->with([
    ['10.12', 3, '10.12', '0.00'],
    ['10.12', 2, '10.12', '0.00'],
    ['10.121', 2, '10.13', '0.009'],
    ['10.125', 2, '10.13', '0.005'],
    ['10.125', 0, '11.00', '0.875'],
    ['0.000001', 6, '0.000001', '0.00'],
]);

it('preserves the exact partial debt until the last receipt', function (): void {
    $order = $this->deliveredSale->createOne(['total' => '10.125']);
    $service = app(SalesOrderService::class);
    $service->pay($order, [['payment_method' => 'cash', 'amount' => '5.00']], $this->actor);
    $first = $order->payments()->sole();
    expect($order->refresh()->payment_status)->toBe(SalesOrderPaymentStatus::PARTIALLY_PAID)
        ->and($order->paid_at)->toBeNull()
        ->and($first->amount)->toBe('5.00')
        ->and($first->received_amount)->toBe('5.00')
        ->and($first->settlement_rounding)->toBe('0.00');
    $service->pay($order, [['payment_method' => 'qr', 'amount' => '5.13']], $this->actor);
    $last = $order->payments()->whereKeyNot($first->id)->sole();
    expect($last->amount)->toBe('5.125')
        ->and($last->received_amount)->toBe('5.13')
        ->and($last->settlement_rounding)->toBe('0.005')
        ->and($last->excess_amount)->toBe('0.00')
        ->and($order->refresh()->payment_status)->toBe(SalesOrderPaymentStatus::PAID)
        ->and(CustomerReceivableEntry::query()->orderBy('id')->pluck('amount')->all())->toBe(['5.00', '5.125']);
});

it('rejects excess or overprecise manual receipts without posting any part of the batch', function (string $amount, string $message): void {
    app()->setLocale('en');
    $order = $this->deliveredSale->createOne(['total' => '11.125']);
    $before = $order->refresh()->getAttributes();
    expect(fn () => app(SalesOrderService::class)->pay($order, [
        ['payment_method' => 'cash', 'amount' => '1.00'],
        ['payment_method' => 'qr', 'amount' => $amount],
    ], $this->actor))->toThrow(InvalidArgumentException::class, $message);
    expect($order->refresh()->getAttributes())->toBe($before)
        ->and(SalesOrderPayment::query()->count())->toBe(0)
        ->and(CustomerReceivableEntry::query()->count())->toBe(0);
})->with([
    'overprecise' => ['10.126', 'The payment must be positive and fit the current monetary precision.'],
    'excess' => ['10.14', 'Payments cannot exceed the remaining balance.'],
]);

it('rejects an overflowing receipt without preventing a representable split', function (): void {
    Setting::set('decimal_precision', '0');
    $order = $this->deliveredSale->createOne(['total' => '9999999999.99']);
    $before = $order->refresh()->getAttributes();
    $service = app(SalesOrderService::class);
    expect(fn () => $service->pay($order, [
        ['payment_method' => 'cash', 'amount' => '10000000000'],
    ], $this->actor))->toThrow(InvalidArgumentException::class);
    expect($order->refresh()->getAttributes())->toBe($before)
        ->and($order->payments()->count())->toBe(0)
        ->and(CustomerReceivableEntry::query()->count())->toBe(0);

    $service->pay($order, [
        ['payment_method' => 'cash', 'amount' => '1'],
        ['payment_method' => 'qr', 'amount' => '9999999999'],
    ], $this->actor);
    $payments = $order->payments()->orderBy('id')->get();
    expect($order->refresh()->payment_status)->toBe(SalesOrderPaymentStatus::PAID)
        ->and($order->total)->toBe('9999999999.99')
        ->and($payments->pluck('received_amount')->all())->toBe(['1.00', '9999999999.00'])
        ->and($payments->pluck('amount')->all())->toBe(['1.00', '9999999998.99'])
        ->and($payments->pluck('settlement_rounding')->all())->toBe(['0.00', '0.01'])
        ->and(CustomerReceivableEntry::query()->orderBy('id')->pluck('amount')->all())->toBe(['1.00', '9999999998.99']);
});
