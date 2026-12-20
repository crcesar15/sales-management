<?php

declare(strict_types=1);

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

final class MonetaryPrecisionService
{
    public const int MIN_PRECISION = 0;

    public const int MAX_PRECISION = 6;

    public function roundCommercial(BigDecimal|int|string $amount, int $precision): BigDecimal
    {
        $this->validatePrecision($precision);

        return BigDecimal::of($amount)->toScale($precision, RoundingMode::HalfUp);
    }

    /** @param iterable<BigDecimal|int|string> $lineAmounts */
    public function sumCommercialLines(iterable $lineAmounts, int $precision): BigDecimal
    {
        $total = $this->roundCommercial(0, $precision);

        foreach ($lineAmounts as $amount) {
            $total = $total->plus($this->roundCommercial($amount, $precision));
        }

        return $total;
    }

    public function roundForCollection(BigDecimal|int|string $amount, int $precision): BigDecimal
    {
        $this->validatePrecision($precision);

        return BigDecimal::of($amount)->toScale($precision, RoundingMode::Ceiling);
    }

    /** @return array{received: BigDecimal, applied: BigDecimal, settlement_rounding: BigDecimal, excess: BigDecimal, balance: BigDecimal} */
    public function splitCollection(BigDecimal|int|string $balance, BigDecimal|int|string $received, int $precision): array
    {
        $balance = BigDecimal::of($balance);
        $received = BigDecimal::of($received);

        if (! $balance->isPositive() || ! $received->isPositive()) {
            throw new InvalidArgumentException('The outstanding balance and actual receipt must be positive.');
        }

        $applied = BigDecimal::min($received, $balance);
        $collectionAmount = $this->roundForCollection($balance, $precision);
        $settlementRounding = BigDecimal::min($received, $collectionAmount)->minus($applied);

        return [
            'received' => $received,
            'applied' => $applied,
            'settlement_rounding' => $settlementRounding,
            'excess' => $received->minus($applied)->minus($settlementRounding),
            'balance' => $balance->minus($applied),
        ];
    }

    /** @phpstan-assert non-negative-int $precision */
    private function validatePrecision(int $precision): void
    {
        if ($precision < self::MIN_PRECISION || $precision > self::MAX_PRECISION) {
            throw new InvalidArgumentException('Monetary precision must be between 0 and 6.');
        }
    }
}
