<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use Normalizer;

/**
 * Version 1 comparison keys. Display values must never be replaced with these keys.
 */
final class CatalogIdentityKey
{
    public static function productName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $decomposed = Normalizer::normalize($name, Normalizer::FORM_D);
        if ($decomposed === false) {
            throw new InvalidArgumentException('Product name must be valid UTF-8.');
        }

        $withoutMarks = preg_replace('/\p{M}+/u', '', $decomposed);
        if ($withoutMarks === null) {
            throw new InvalidArgumentException('Product name must be valid UTF-8.');
        }

        $folded = mb_convert_case($withoutMarks, MB_CASE_FOLD, 'UTF-8');
        $collapsed = preg_replace('/[\p{Z}\x{0009}-\x{000D}\x{0085}]+/u', ' ', $folded);
        if ($collapsed === null) {
            throw new InvalidArgumentException('Product name must be valid UTF-8.');
        }

        return mb_trim($collapsed, ' ', 'UTF-8');
    }

    public static function code(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        if (mb_check_encoding($code, 'UTF-8') === false) {
            throw new InvalidArgumentException('Variant code must be valid UTF-8.');
        }

        return mb_convert_case($code, MB_CASE_FOLD_SIMPLE, 'UTF-8');
    }
}
