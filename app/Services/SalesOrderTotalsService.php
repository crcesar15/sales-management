<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DiscountType;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use InvalidArgumentException;

final class SalesOrderTotalsService
{
    public const string MAX_AMOUNT = '9999999999.999999';

    public const string MAX_DISCOUNT_VALUE = '99999999.999999';

    public function __construct(
        private readonly MonetaryPrecisionService $precision,
    ) {}

    public static function inputAmount(mixed $value, string $max = self::MAX_AMOUNT): BigDecimal
    {
        $message = 'Sale amounts must be non-negative, within the supported range, and have at most six decimal places.';
        try {
            $amount = match (true) {
                is_float($value) => BigDecimal::fromFloatShortest($value),
                is_int($value), is_string($value) => BigDecimal::of($value),
                default => throw new InvalidArgumentException(__($message)),
            };
        } catch (MathException $e) {
            throw new InvalidArgumentException(__($message), previous: $e);
        }

        if ($amount->isNegative() || $amount->strippedOfTrailingZeros()->getScale() > MonetaryPrecisionService::MAX_PRECISION || $amount->isGreaterThan($max)) {
            throw new InvalidArgumentException(__($message));
        }

        return $amount;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{line_totals: array<int, BigDecimal>, sub_total: BigDecimal, discount: BigDecimal, tax_amount: BigDecimal, total: BigDecimal}
     */
    public function calculate(array $items, string $discountType, BigDecimal $discountValue, string $taxRate, int $precision): array
    {
        $lineTotals = [];
        foreach ($items as $key => $item) {
            $gross = self::inputAmount($item['unit_price'])->multipliedBy((int) $item['quantity']);
            $discount = self::inputAmount($item['line_discount'] ?? 0);
            if ($discount->isGreaterThan($gross)) {
                throw new InvalidArgumentException(__('The line discount must be between zero and the unrounded line amount.'));
            }

            $lineTotals[$key] = $this->precision->roundCommercial($gross->minus($discount), $precision);
        }

        $subTotal = array_reduce($lineTotals, fn (BigDecimal $sum, BigDecimal $line): BigDecimal => $sum->plus($line), BigDecimal::zero());
        $discount = $this->precision->roundCommercial(
            $discountType === DiscountType::FLAT->value
                ? BigDecimal::min($discountValue, $subTotal)
                : $subTotal->multipliedBy(BigDecimal::min($discountValue, 100))->multipliedBy('0.01'),
            $precision,
        );

        $net = $subTotal->minus($discount);
        $taxAmount = $this->precision->roundCommercial($net->multipliedBy($taxRate)->multipliedBy('0.01'), $precision);
        $total = $this->precision->roundCommercial($net->plus($taxAmount), $precision);
        if ($subTotal->isGreaterThan(self::MAX_AMOUNT) || $taxAmount->isGreaterThan(self::MAX_AMOUNT) || $total->isGreaterThan(self::MAX_AMOUNT)) {
            throw new InvalidArgumentException(__('The calculated amounts exceed the maximum supported sale amount.'));
        }

        return [
            'line_totals' => $lineTotals,
            'sub_total' => $subTotal,
            'discount' => $discount,
            'tax_amount' => $taxAmount,
            'total' => $total,
        ];
    }
}
