<?php

declare(strict_types=1);

namespace App\Http\Requests\ReceptionOrders;

use App\Enums\PermissionsEnum;
use App\Models\ReceptionOrder;
use App\Services\ReceptionStoreScopeService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class CancelReceptionOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $reception = $this->route('receptionOrder');

        return $actor !== null
            && $actor->can(PermissionsEnum::RECEPTION_ORDERS_MANAGE->value)
            && $reception instanceof ReceptionOrder
            && app(ReceptionStoreScopeService::class)->canAccess($actor, (int) $reception->store_id);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
