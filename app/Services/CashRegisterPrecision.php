<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use InvalidArgumentException;

final class CashRegisterPrecision
{
    private const STORAGE_PRECISION = 6;

    /** Read inside the transaction that records a physical cash operation. */
    public static function lockConfigured(): ?int
    {
        $setting = Setting::query()->where('key', 'decimal_precision')->where('group', 'finance')->lockForUpdate()->first();
        if ($setting === null) {
            return null;
        }

        $precision = filter_var($setting->value, FILTER_VALIDATE_INT);
        if ($precision === false || $precision < MonetaryPrecisionService::MIN_PRECISION || $precision > MonetaryPrecisionService::MAX_PRECISION) {
            throw new InvalidArgumentException('The configured monetary precision must be between zero and six.');
        }

        return $precision;
    }

    public static function validate(string|float $value, ?int $precision, bool $movement, bool $correction = false): BigDecimal
    {
        try {
            $amount = (is_float($value) ? BigDecimal::fromFloatShortest($value) : BigDecimal::of($value))->strippedOfTrailingZeros();
        } catch (MathException $exception) {
            throw new InvalidArgumentException('Enter a valid decimal amount.', previous: $exception);
        }

        if ($amount->getScale() > self::STORAGE_PRECISION) {
            throw new InvalidArgumentException('A monetary amount cannot have more than six decimal places.');
        }

        if ($amount->compareTo('9999999999.999999') > 0) {
            throw new InvalidArgumentException('The amount is outside the supported monetary range.');
        }

        if ($amount->compareTo($movement ? '0.01' : '0') < 0) {
            throw new InvalidArgumentException($movement ? 'A cash movement must be at least 0.01.' : 'The opening amount cannot be negative.');
        }

        if ($correction && $precision === null && $amount->getScale() > 0) {
            throw new InvalidArgumentException('Provide the original precision and a documentary evidence reference for this fractional amount.');
        }

        if ($precision !== null && $amount->getScale() > $precision) {
            throw new InvalidArgumentException("The amount cannot have more than {$precision} significant decimal places.");
        }

        return $amount;
    }
}
