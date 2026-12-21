<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashRegisterShiftStatus;
use App\Models\CashRegisterCorrection;
use App\Models\CashRegisterShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** @phpstan-type CorrectionIntent array{request_id: string, mode: string, movement_id: ?int, previous_id: ?int, action: string, amount: ?string, type: ?string, reason: string, original_precision: ?int, precision_evidence: ?string} */
final class CashRegisterCorrectionService
{
    public function __construct(private readonly ShiftAccessService $shiftAccess) {}

    /** @param CorrectionIntent $intent */
    public function record(CashRegisterShift $shift, User $actor, array $intent): CashRegisterCorrection
    {
        $intent['request_id'] = mb_strtolower($intent['request_id']);
        ksort($intent);

        return DB::transaction(function () use ($shift, $actor, $intent): CashRegisterCorrection {
            $lockedShift = CashRegisterShift::query()->lockForUpdate()->findOrFail($shift->id);
            $currentActor = User::query()->whereKey($actor->id)->where('status', 'active')->first() ?? abort(403);
            $isMovement = $intent['movement_id'] !== null;
            abort_unless($this->shiftAccess->correctionRights($currentActor, $lockedShift)[$isMovement ? 'movements' : 'opening'], 403);

            // Locking reads see the winner even after waiting on the shift under repeatable read.
            $hash = hash('sha256', json_encode($intent, JSON_THROW_ON_ERROR));
            $committed = $lockedShift->corrections()->where('request_id', $intent['request_id'])->lockForUpdate()->first();
            if ($committed !== null) {
                if ($committed->actor_id !== $currentActor->id || $committed->request_hash !== $hash) {
                    throw new InvalidArgumentException('This request ID has already been used for a different correction.');
                }

                return $committed;
            }

            $isOpen = $lockedShift->status === CashRegisterShiftStatus::OPEN;
            if (! $isOpen && $intent['mode'] === 'open') {
                throw new InvalidArgumentException('The shift has closed. Review and confirm again as a historical clarification; it will not change the close.');
            }
            if ($isOpen && $intent['mode'] === 'historical') {
                throw new InvalidArgumentException('Historical clarification is only available after the shift has closed.');
            }

            $rootPrecision = $lockedShift->opening_precision;
            if ($isMovement) {
                $movement = $lockedShift->movements()->whereKey($intent['movement_id'])->lockForUpdate()->first();
                if ($movement === null) {
                    throw new InvalidArgumentException('The movement does not belong to this shift.');
                }
                $rootPrecision = $movement->monetary_precision;
            }

            $latest = $lockedShift->corrections()->where('movement_id', $intent['movement_id'])->latest('id')->lockForUpdate()->first();
            if ($latest?->id !== $intent['previous_id']) {
                throw new InvalidArgumentException('The evidence has changed. Review the latest correction before confirming again.');
            }

            [$precision, $evidence] = $this->precisionEvidence($rootPrecision, $latest, $intent['original_precision'], $intent['precision_evidence']);
            $amount = $intent['amount'] === null ? null : CashRegisterPrecision::validate($intent['amount'], $precision, $isMovement, correction: true);

            return $lockedShift->corrections()->create([
                ...$intent,
                'actor_id' => $currentActor->id,
                'request_hash' => $hash,
                'amount' => $amount,
                'original_precision' => $precision,
                'precision_evidence' => $evidence,
            ]);
        });
    }

    /** @return array{?int, ?string} */
    private function precisionEvidence(?int $rootPrecision, ?CashRegisterCorrection $latest, ?int $submitted, ?string $reference): array
    {
        $known = $rootPrecision ?? $latest?->original_precision;
        $evidence = $latest?->precision_evidence;
        if ($known !== null) {
            if (($submitted !== null && $submitted !== $known) || ($reference !== null && $reference !== $evidence)) {
                throw new InvalidArgumentException('The documented original precision cannot be changed.');
            }

            return [$known, $evidence];
        }

        if (($submitted === null) !== ($reference === null)) {
            throw new InvalidArgumentException('Provide both the original precision and a documentary evidence reference.');
        }

        return [$submitted, $reference];
    }
}
