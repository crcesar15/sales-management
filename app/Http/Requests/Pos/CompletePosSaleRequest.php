<?php

declare(strict_types=1);

namespace App\Http\Requests\Pos;

use App\Models\SalesReceipt;
use App\Rules\ValidSalesReceiptProof;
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
        $proof = [
            'bail', 'nullable', 'file', 'max:' . ValidSalesReceiptProof::MAX_KIB,
            'mimetypes:' . implode(',', SalesReceipt::PROOF_MIME_TYPES), 'extensions:jpg,jpeg,png,pdf',
            new ValidSalesReceiptProof,
        ];

        return [
            'handover_token' => ['required', 'uuid'],
            'collection_precision' => ['sometimes', 'integer', 'between:0,6'],
            'payment_mode' => ['required', 'string', 'in:cash,qr,split'],
            'cash_received' => ['nullable', 'required_if:payment_mode,cash', 'numeric', 'min:0.000001'],
            'cash_amount' => ['nullable', 'required_if:payment_mode,split', 'numeric', 'min:0.000001'],
            'cash_reference' => ['nullable', 'string', 'max:255'],
            'cash_proof' => ['prohibited_if:payment_mode,qr', ...$proof],
            'qr_amount' => [
                'exclude_if:payment_mode,cash', 'required_if:payment_mode,qr,split', 'string',
                'regex:/\A(?=[0-9.]*[1-9])[0-9]{1,10}(?:\.[0-9]{1,6})?\z/',
            ],
            'qr_reference' => ['nullable', 'string', 'max:255'],
            'qr_confirmed' => ['exclude_if:payment_mode,cash', 'required_if:payment_mode,qr,split', 'accepted'],
            'qr_proof' => ['prohibited_if:payment_mode,cash', ...$proof],
        ];
    }
}
