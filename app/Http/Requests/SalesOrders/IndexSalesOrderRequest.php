<?php

declare(strict_types=1);

namespace App\Http\Requests\SalesOrders;

use App\Enums\PermissionsEnum;
use App\Models\User;
use App\Services\ReportingScopeService;
use App\Services\ReportSelection;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IndexSalesOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $actor = $this->user();
        if ($actor === null || ! $actor->can(PermissionsEnum::SALES_VIEW->value)) {
            return false;
        }

        $storeId = filter_var($this->input('store_id'), FILTER_VALIDATE_INT);
        if ($storeId !== false) {
            app(ReportingScopeService::class)->storeIds($actor, $storeId);
        }

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'store_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['draft', 'validated', 'fulfilled', 'completed', 'cancelled'])],
            'payment_status' => ['nullable', Rule::in(['pending', 'partially_paid', 'paid', 'voided', 'unpaid'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'date_basis' => ['nullable', Rule::in(['created', 'fulfilled'])],
            'report_to' => ['nullable', 'date'],
            'report_period' => ['sometimes', 'required', 'string'],
            'order_by' => ['sometimes', 'required', 'string', Rule::in(['id', 'customer', 'store', 'created_at', 'status', 'payment_status', 'items_count', 'total'])],
            'order_direction' => ['sometimes', 'required', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function reportSelection(User $actor): ?ReportSelection
    {
        $token = $this->validated('report_period');

        return is_string($token) ? ReportSelection::open($token, $actor, 'fulfilled') : null;
    }
}
