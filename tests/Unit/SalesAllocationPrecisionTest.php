<?php

declare(strict_types=1);

use App\Services\AmountAllocationService;

it('allocates the exact net amount with stable ID ties and leaves zero weights unallocated', function (string $net, int $scale, array $weights, array $expected): void {
    expect((new AmountAllocationService)->allocate($net, $weights, $scale))->toBe($expected);
})->with([
    'three decimal places' => ['10.125', 3, [3 => '1', 2 => '0', 1 => '1'], [1 => '5.063', 2 => '0.000', 3 => '5.062']],
    'AC-19 line precision exceeds net precision' => ['20.25', 3, [2 => '10.125', 1 => '10.125'], [1 => '10.125', 2 => '10.125']],
    'six decimal places' => ['10.123456', 6, [3 => '4', 2 => '4', 1 => '4'], [1 => '3.374486', 2 => '3.374485', 3 => '3.374485']],
]);

it('still rounds half up and allocates cents by default', function (): void {
    expect((new AmountAllocationService)->allocate('10.125', [3 => '1', 2 => '0', 1 => '1']))
        ->toBe([1 => '5.07', 2 => '0.00', 3 => '5.06']);
});
