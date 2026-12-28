<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Models\SalesReceipt;
use App\Models\User;
use App\Rules\ValidSalesReceiptProof;
use App\Services\SalesReceiptDocumentCorrectionService;
use Illuminate\Foundation\Http\FormRequest;

final class StoreSalesReceiptDocumentCorrectionRequest extends FormRequest
{
    public function authorize(SalesReceiptDocumentCorrectionService $corrections): bool
    {
        $actor = $this->user();
        $receipt = $this->route('receipt');

        return $actor instanceof User && $receipt instanceof SalesReceipt && $corrections->canCorrect($actor, $receipt);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'operation_id' => ['required', 'uuid'],
            'expected_version' => ['required', 'integer', 'min:0'],
            'reference' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:2000'],
            'proof' => [
                'bail', 'required', 'file', 'max:' . ValidSalesReceiptProof::MAX_KIB,
                'mimetypes:' . implode(',', SalesReceipt::PROOF_MIME_TYPES), 'extensions:jpg,jpeg,png,pdf',
                new ValidSalesReceiptProof,
            ],
        ];
    }
}
