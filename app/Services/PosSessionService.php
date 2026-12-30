<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\User;
use App\Support\QrClosureReview;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * @phpstan-import-type ShiftReconciliation from CashRegisterShiftService
 */
final class PosSessionService
{
    public function __construct(
        private readonly CashRegisterShiftService $shiftService,
        private readonly SalesOrderService $salesOrderService,
        private readonly ShiftAccessService $shiftAccess,
    ) {}

    public function currentShift(User $user): ?CashRegisterShift
    {
        $shift = $this->shiftAccess->findOwnOpenShift($user);

        return $shift !== null && $this->shiftAccess->canAccessPosShift($user, $shift)
            ? $shift->load(['register.store', 'cashier'])
            : null;
    }

    /** @return Collection<int, CashRegister> */
    public function availableRegisters(User $user): Collection
    {
        return $this->shiftAccess->availableRegisters($user, pos: true)
            ->with('store')
            ->orderBy('name')
            ->get();
    }

    public function openShift(User $user, int $registerId, float|string $openingBalance, ?string $openingNotes = null): CashRegisterShift
    {
        $register = CashRegister::query()->findOrFail($registerId);
        $this->shiftAccess->assertCanOpen($user, $register, pos: true);

        return $this->shiftService->openShift($register, $user, $openingBalance, $openingNotes);
    }

    /** @return array<string, mixed> */
    public function closingSummary(User $user, string $closingBalance, bool $exceptional, ?int $expectedShiftId = null): array
    {
        $shift = $this->requiredCurrentShift($user);
        if ($expectedShiftId !== null && $shift->id !== $expectedShiftId) {
            throw new InvalidArgumentException('The active shift has changed. Reopen the shift before reviewing the close.');
        }

        return $this->shiftService->reviewClosing($shift, $user, $closingBalance, $exceptional, pos: true);
    }

    public function closeShift(
        User $user,
        float|string $closingBalance,
        ?string $closingNotes = null,
        ?string $discrepancyReason = null,
        ?string $reviewToken = null,
        bool $exceptional = false,
        ?QrClosureReview $qrReview = null,
    ): CashRegisterShift {
        $shift = $this->requiredCurrentShift($user);

        return $exceptional
            ? $this->shiftService->forceCloseShift($shift, $user, $closingBalance, $closingNotes, $discrepancyReason, $reviewToken, pos: true, qrReview: $qrReview)
            : $this->shiftService->closeShift($shift, $closingBalance, $user, $closingNotes, $discrepancyReason, $reviewToken, pos: true, qrReview: $qrReview);
    }

    public function addMovement(User $user, string $type, float|string $amount, string $reason): CashRegisterShift
    {
        $shift = $this->requiredCurrentShift($user);
        abort_unless($this->shiftAccess->canMove($user, $shift, pos: true), 403);
        $this->shiftService->addMovement($shift, $type, $amount, $reason, $user);

        return $shift->fresh(['register.store', 'cashier']) ?? $shift;
    }

    /** @param list<int>|null $saleIds */
    public function discardCurrentShiftDrafts(User $user, ?array $saleIds = null): int
    {
        $shift = $this->requiredCurrentShift($user);

        return $saleIds === null
            ? $this->salesOrderService->discardCurrentPosDrafts($user)
            : $this->salesOrderService->discardClosingDrafts($shift, $user, $saleIds);
    }

    /** @return ShiftReconciliation */
    public function reconciliation(CashRegisterShift $shift): array
    {
        return $this->shiftService->reconciliation($shift);
    }

    private function requiredCurrentShift(User $user): CashRegisterShift
    {
        $shift = $this->shiftAccess->findOwnOpenShift($user) ?? throw new InvalidArgumentException('No open shift was found for this cashier.');
        abort_unless($this->shiftAccess->canAccessPosShift($user, $shift), 403);

        return $shift;
    }
}
