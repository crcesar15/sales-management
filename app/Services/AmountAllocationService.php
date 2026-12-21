<?php

declare(strict_types=1);

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

final class AmountAllocationService
{
    /**
     * Largest-remainder allocation at the requested scale, with stable ID-based tie breaking.
     *
     * @param  array<int, string>  $weights
     * @return array<int, string>
     */
    public function allocate(string $amount, array $weights, int $scale = 2): array
    {
        ksort($weights);
        $units = BigDecimal::of($amount)->withPointMovedRight($scale)->toScale(0, RoundingMode::HalfUp)->toInt();
        $sum = BigDecimal::zero();
        foreach ($weights as $weight) {
            if (BigDecimal::of($weight)->isNegative()) {
                throw new InvalidArgumentException('Allocation weights cannot be negative.');
            }
            $sum = $sum->plus($weight);
        }
        if ($units < 0 || ($sum->isZero() && $units !== 0)) {
            throw new InvalidArgumentException('The amount cannot be allocated to these weights.');
        }

        $allocated = [];
        $remainders = [];
        foreach ($weights as $id => $weight) {
            $numerator = BigDecimal::of($weight)->multipliedBy($units);
            $share = $sum->isZero() ? 0 : $numerator->dividedBy($sum, 0, RoundingMode::Down)->toInt();
            $allocated[$id] = $share;
            $remainders[$id] = $numerator->minus($sum->multipliedBy($share));
        }
        uksort($remainders, fn (int $a, int $b): int => $remainders[$b]->compareTo($remainders[$a]) ?: $a <=> $b);
        $remaining = $units - array_sum($allocated);
        foreach (array_keys($remainders) as $id) {
            if ($remaining-- <= 0) {
                break;
            }
            $allocated[$id]++;
        }

        return array_map(fn (int $value): string => (string) BigDecimal::ofUnscaledValue($value, $scale), $allocated);
    }
}
