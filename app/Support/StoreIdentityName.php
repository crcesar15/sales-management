<?php

declare(strict_types=1);

namespace App\Support;

use Normalizer;

final class StoreIdentityName
{
    public static function key(string $name): string
    {
        $decomposed = Normalizer::normalize($name, Normalizer::FORM_D);
        if ($decomposed === false) {
            // An unnormalizable legacy value must not block unrelated writes.
            return $name;
        }

        $unaccented = preg_replace('/\p{M}+/u', '', $decomposed) ?? $decomposed;
        $spaced = preg_replace('/[\p{Z}\x{0009}-\x{000D}\x{0085}]+/u', ' ', $unaccented) ?? $unaccented;

        return mb_convert_case(mb_trim($spaced, ' ', 'UTF-8'), MB_CASE_FOLD, 'UTF-8');
    }
}
