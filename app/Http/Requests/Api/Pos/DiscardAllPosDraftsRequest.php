<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Pos;

use App\Enums\PermissionsEnum;
use Illuminate\Foundation\Http\FormRequest;

final class DiscardAllPosDraftsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(PermissionsEnum::POS_ACCESS->value) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'sale_ids' => ['sometimes', 'required', 'array', 'list', 'min:1'],
            'sale_ids.*' => ['required', 'integer:strict', 'min:1', 'distinct:strict'],
        ];
    }

    /** @return list<int>|null Null is reserved for the legacy absent-list request. */
    public function saleIds(): ?array
    {
        /** @var list<int>|null $ids */
        $ids = $this->validated('sale_ids');

        return $ids;
    }
}
