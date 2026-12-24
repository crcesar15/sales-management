<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Variants;

use App\Enums\PermissionsEnum;
use App\Services\SaleAccessService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

final class SearchVariantsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->requiresPosStore() || ($this->user()?->can(PermissionsEnum::POS_ACCESS->value) ?? false);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->requiresPosStore() ? ['store_id' => ['required', 'integer', 'min:1']] : [];
    }

    /** @return array<int, string> */
    public function includes(): array
    {
        return array_filter(explode(',', $this->string('includes', '')->value()));
    }

    protected function failedValidation(Validator $validator): void
    {
        // Keep legacy API failures at 422 even when the caller does not request JSON.
        abort(422);
    }

    protected function passedValidation(): void
    {
        if ($this->requiresPosStore()) {
            $actor = $this->user() ?? abort(401);
            abort_unless(app(SaleAccessService::class)->activeStores($actor, pos: true)->whereKey($this->integer('store_id'))->exists(), 403);
        }
    }

    private function requiresPosStore(): bool
    {
        return array_intersect(['location', 'saleUnits'], $this->includes()) !== [];
    }
}
