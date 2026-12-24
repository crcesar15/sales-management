<?php

declare(strict_types=1);

namespace App\Enums;

enum SalesOrderOrigin: string
{
    case ADMINISTRATION = 'administration';
    case POS = 'pos';
}
