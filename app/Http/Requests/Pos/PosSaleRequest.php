<?php

declare(strict_types=1);

namespace App\Http\Requests\Pos;

use App\Enums\PermissionsEnum;
use App\Models\SalesOrder;
use App\Services\SalesOrderService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

abstract class PosSaleRequest extends FormRequest
{
    protected string $checkoutErrorKey = 'checkout';

    final public function authorize(SalesOrderService $sales): bool
    {
        $actor = $this->user();
        if ($actor === null || ! $actor->can(PermissionsEnum::POS_ACCESS->value)) {
            return false;
        }

        $order = $this->route('salesOrder');
        try {
            $sales->assertPosCheckout($actor, $order instanceof SalesOrder ? $order : null);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$this->checkoutErrorKey => $e->getMessage()]);
        }

        return true;
    }
}
