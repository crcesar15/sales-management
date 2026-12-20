<?php

declare(strict_types=1);

use App\Http\Resources\SalesOrderPayment\SalesOrderPaymentResource;
use App\Models\SalesOrderPayment;
use Brick\Math\BigDecimal;

it('serializes a decimal payment assignment before reloading the model', function () {
    $payment = (new SalesOrderPayment)->newFromBuilder([
        'payment_method' => 'cash',
        'amount' => '10.120000',
        'change_amount' => '0.000000',
    ]);

    $payment->amount = BigDecimal::of('10.120000');
    expect($payment->amount)->toBe('10.12')
        ->and($payment->isDirty('amount'))->toBeFalse();

    $payment->amount = BigDecimal::of('5.125001');
    $resource = (new SalesOrderPaymentResource($payment))->resolve();

    expect($payment->isDirty('amount'))->toBeTrue()
        ->and($resource['amount'])->toBe(5.125001)
        ->and($resource['exact']['amount'])->toBe('5.125001');
});
