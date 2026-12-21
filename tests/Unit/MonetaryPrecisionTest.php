<?php

declare(strict_types=1);

use App\Services\MonetaryPrecisionService;
use Brick\Math\BigDecimal;

it('rounds commercial lines to the nearest amount with ties up', function (string $amount, string $expected) {
    expect((string) (new MonetaryPrecisionService)->roundCommercial($amount, 2))->toBe($expected);
})->with([
    'tie' => ['10.125', '10.13'],
    'below tie' => ['10.124', '10.12'],
    'decimal beyond binary float precision' => ['123456789012.124999999999', '123456789012.12'],
]);

it('sums already rounded commercial lines', function () {
    $policy = new MonetaryPrecisionService;

    expect((string) $policy->sumCommercialLines(['10.125', '6.125', '8.125'], 2))->toBe('24.39');
});

it('rounds collections upward only when digits are discarded', function (string $balance, int $precision, string $expected) {
    expect((string) (new MonetaryPrecisionService)->roundForCollection($balance, $precision))->toBe($expected);
})->with([
    'older balance at a greater precision' => ['10.12', 3, '10.120'],
    'already exact' => ['10.120', 2, '10.12'],
    'discarded fraction below half a cent' => ['10.121', 2, '10.13'],
]);

it('separates actual receipts, debt application, settlement rounding and true excess', function (string $receipt, string $excess) {
    $split = (new MonetaryPrecisionService)->splitCollection('10.125', $receipt, 2);

    expect(array_map(static fn (BigDecimal $amount): string => (string) $amount->strippedOfTrailingZeros(), $split))->toBe([
        'received' => $receipt,
        'applied' => '10.125',
        'settlement_rounding' => '0.005',
        'excess' => $excess,
        'balance' => '0',
    ]);
})->with([
    'rounded settlement' => ['10.13', '0'],
    'receipt above rounded settlement' => ['11', '0.87'],
]);

it('preserves the exact balance on partial payment and recognizes rounding only on settlement', function () {
    $policy = new MonetaryPrecisionService;
    $partial = $policy->splitCollection('10.125', '5.00', 2);

    expect(array_map(static fn (BigDecimal $amount): string => (string) $amount->strippedOfTrailingZeros(), $partial))->toBe([
        'received' => '5',
        'applied' => '5',
        'settlement_rounding' => '0',
        'excess' => '0',
        'balance' => '5.125',
    ]);

    $settlement = $policy->splitCollection($partial['balance'], '5.13', 2);

    expect(array_map(static fn (BigDecimal $amount): string => (string) $amount->strippedOfTrailingZeros(), $settlement))->toBe([
        'received' => '5.13',
        'applied' => '5.125',
        'settlement_rounding' => '0.005',
        'excess' => '0',
        'balance' => '0',
    ]);
});

it('rejects precision outside the configured range at the calculation boundary', function (int $precision) {
    $policy = new MonetaryPrecisionService;

    expect(fn () => $policy->roundCommercial('10.125', $precision))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $policy->roundForCollection('10.125', $precision))->toThrow(InvalidArgumentException::class);
})->with([-1, 7]);

it('rejects a collection that cannot apply a positive amount to debt', function (string $balance, string $receipt) {
    expect(fn () => (new MonetaryPrecisionService)->splitCollection($balance, $receipt, 2))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'zero balance' => ['0', '5'],
    'zero receipt' => ['10.125', '0'],
    'negative receipt' => ['10.125', '-5'],
]);
