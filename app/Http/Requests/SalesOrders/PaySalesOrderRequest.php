<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Models\SalesOrder;
use App\Models\SalesReceipt;
use App\Rules\ValidSalesReceiptProof;
use App\Services\SaleAccessService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class PaySalesOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $order = $this->route('salesOrder');

        return $actor !== null && $order instanceof SalesOrder
            && app(SaleAccessService::class)->canCollect($actor, $order);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $amount = ['string', 'regex:/\A(?=[0-9.]*[1-9])[0-9]{1,10}(?:\.[0-9]{1,6})?\z/'];

        return [
            'payments' => ['missing'],
            'operation_id' => ['required', 'uuid'],
            'payment_method' => ['required', 'string', 'in:cash,qr'],
            'amount' => ['required', ...$amount],
            'tendered_amount' => ['prohibited_if:payment_method,qr', 'nullable', ...$amount],
            'effective_business_date' => ['required', 'string', 'regex:/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'],
            'effective_at' => [
                'bail', 'nullable', 'string',
                'regex:/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](?:\.[0-9]{1,6})?(?:Z|(?!-00:00)[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/',
                static function (string $attribute, string $value, Closure $fail): void {
                    [$year, $month, $day] = explode('-', mb_substr($value, 0, 10));
                    if (! checkdate((int) $month, (int) $day, (int) $year)) {
                        $fail(__('An effective time must be a valid timestamp with a known offset.'));
                    }
                },
            ],
            'qr_confirmed' => ['boolean:strict', 'accepted_if:payment_method,qr'],
            'reference' => ['nullable', 'string', 'max:255'],
            'proof' => [
                'bail', 'nullable', 'file', 'max:' . ValidSalesReceiptProof::MAX_KIB,
                'mimetypes:' . implode(',', SalesReceipt::PROOF_MIME_TYPES), 'extensions:jpg,jpeg,png,pdf',
                new ValidSalesReceiptProof,
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $confirmed = $this->input('qr_confirmed');
        if (in_array($confirmed, [1, '1', 'true', 0, '0', 'false'], true)) {
            $this->merge(['qr_confirmed' => in_array($confirmed, [1, '1', 'true'], true)]);
        }
    }
}
