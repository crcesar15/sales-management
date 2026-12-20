<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders\Concerns;

use Brick\Math\BigDecimal;

trait NormalizesSaleAmounts
{
    protected function prepareForValidation(): void
    {
        $amounts = [];
        $discount = $this->input('discount_value');
        if (is_float($discount) && is_finite($discount)) {
            $amounts['discount_value'] = BigDecimal::fromFloatShortest($discount)->toString();
        }

        $items = $this->input('items');
        if (is_array($items)) {
            foreach ($items as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }

                foreach (['unit_price', 'line_discount'] as $field) {
                    $value = $item[$field] ?? null;
                    if (is_float($value) && is_finite($value)) {
                        $items[$index][$field] = BigDecimal::fromFloatShortest($value)->toString();
                    }
                }
            }
            $amounts['items'] = $items;
        }

        $this->merge($amounts);
    }
}
