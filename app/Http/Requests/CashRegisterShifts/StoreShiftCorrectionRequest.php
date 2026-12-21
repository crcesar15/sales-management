<?php

declare(strict_types=1);

namespace App\Http\Requests\CashRegisterShifts;

use App\Enums\CashMovementType;
use App\Models\CashRegisterShift;
use App\Services\ShiftAccessService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreShiftCorrectionRequest extends FormRequest
{
    public function authorize(ShiftAccessService $shiftAccess): bool
    {
        $actor = $this->user();
        $shift = $this->route('shift');

        return $actor !== null && $shift instanceof CashRegisterShift
            && $shiftAccess->correctionRights($actor, $shift)[$this->filled('movement_id') ? 'movements' : 'opening'];
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $replace = $this->input('action') === 'replace';
        $movement = $this->filled('movement_id');

        return [
            'request_id' => ['required', 'uuid'],
            'mode' => ['required', 'string', Rule::in(['open', 'historical'])],
            'movement_id' => ['nullable', is_string($this->input('movement_id')) ? 'integer' : 'integer:strict', 'min:1'],
            'previous_id' => ['nullable', is_string($this->input('previous_id')) ? 'integer' : 'integer:strict', 'min:1'],
            'action' => ['required', 'string', Rule::in($movement ? ['replace', 'annul'] : ['replace'])],
            'amount' => [Rule::requiredIf($replace), Rule::prohibitedIf(! $replace), 'nullable', 'string', 'regex:/\A[0-9]+(?:\.[0-9]+)?\z/'],
            'type' => [Rule::requiredIf($replace && $movement), Rule::prohibitedIf(! $replace || ! $movement), 'nullable', Rule::enum(CashMovementType::class)],
            'reason' => ['required', 'string', 'max:16000'],
            'original_precision' => ['nullable', is_string($this->input('original_precision')) ? 'integer' : 'integer:strict', 'between:0,6'],
            'precision_evidence' => ['nullable', 'string', 'max:16000'],
        ];
    }
}
