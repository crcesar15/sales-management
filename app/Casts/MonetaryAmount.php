<?php

declare(strict_types=1);

namespace App\Casts;

use Brick\Math\BigDecimal;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\ComparesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/** @implements CastsAttributes<numeric-string, BigDecimal|float|int|string> */
final class MonetaryAmount implements CastsAttributes, ComparesCastableAttributes
{
    // Reading a BigDecimal assignment must return the normalized string even before reload.
    public bool $withoutObjectCaching = true;

    /**
     * @param  array<string, mixed>  $attributes
     * @return numeric-string|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $this->normalize($value);
    }

    /**
     * @param  BigDecimal|float|int|string|null  $value
     * @param  array<string, mixed>  $attributes
     * @return numeric-string|null
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $this->normalize($value);
    }

    public function compare(Model $model, string $key, mixed $firstValue, mixed $secondValue): bool
    {
        return $this->normalize($firstValue) === $this->normalize($secondValue);
    }

    /** @return numeric-string|null */
    private function normalize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $amount = match (true) {
            // Existing callers and SQLite can supply floats; do not do monetary arithmetic on them.
            is_float($value) => BigDecimal::fromFloatShortest($value),
            is_int($value), is_string($value), $value instanceof BigDecimal => BigDecimal::of($value),
            default => throw new InvalidArgumentException('A monetary amount must be a decimal value.'),
        };
        $amount = $amount->strippedOfTrailingZeros();
        $scale = $amount->getScale();

        if ($scale > 6) {
            throw new InvalidArgumentException('A monetary amount cannot have more than six decimal places.');
        }

        return $amount->toScale(max(2, $scale))->toString();
    }
}
