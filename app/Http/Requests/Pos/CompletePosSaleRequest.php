<?php

declare(strict_types=1);

namespace App\Http\Requests\Pos;

use Illuminate\Contracts\Validation\ValidationRule;

final class CompletePosSaleRequest extends PosSaleRequest
{
    protected string $checkoutErrorKey = 'payment';

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'handover_token' => ['required', 'uuid'],
            'collection_precision' => ['sometimes', 'integer', 'between:0,6'],
            'payment_mode' => ['required', 'string', 'in:cash,qr,split'],
            'cash_received' => ['nullable', 'required_if:payment_mode,cash', 'numeric', 'min:0.000001'],
            'cash_amount' => ['nullable', 'required_if:payment_mode,split', 'numeric', 'min:0.000001'],
            'qr_reference' => ['nullable', 'string', 'max:255'],
            'qr_confirmed' => ['exclude_if:payment_mode,cash', 'required_if:payment_mode,qr,split', 'accepted'],
        ];
    }
}
