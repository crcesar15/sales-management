<?php

declare(strict_types=1);

namespace App\Http\Requests\Dashboard;

use App\Services\ReportingPeriodService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** @phpstan-import-type ReportPeriod from ReportingPeriodService */
final class IndexDashboardRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'store_id' => ['nullable', 'integer', 'exists:stores,id'],
            'preset' => ['sometimes', Rule::in(['today', 'last_7_days', 'last_30_days', 'month_to_date', 'custom'])],
            'comparison' => ['sometimes', Rule::in(['automatic', 'off'])],
            'from' => ['nullable', 'required_if:preset,custom', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_if:preset,custom', 'date_format:Y-m-d', 'after_or_equal:from'],
            'store_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /** @return ReportPeriod */
    public function period(ReportingPeriodService $periods): array
    {
        return $periods->resolve($this->validated());
    }
}
