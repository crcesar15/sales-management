<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final class SortDirectionNormalizer
{
    /** @return 'asc'|'desc' */
    public static function normalize(string $direction): string
    {
        return match (strtr($direction, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')) {
            'asc' => 'asc',
            'desc' => 'desc',
            default => throw new InvalidArgumentException('Order direction must be a SortDirection, "asc" or "desc".'),
        };
    }
}
