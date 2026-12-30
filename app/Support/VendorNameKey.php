<?php

declare(strict_types=1);

namespace App\Support;

final class VendorNameKey
{
    public static function fromName(string $fullname): string
    {
        return hash('sha256', (string) CatalogIdentityKey::productName($fullname));
    }
}
