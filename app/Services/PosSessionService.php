<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashRegisterShiftStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterShift;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * @phpstan-type ShiftReconciliation array{
 *     opening_balance: float, cash_sales: float, cash_sales_count: int, cash_in: float, cash_out: float,
 *     expected_closing: float, open_drafts_count: int, has_missing_receipt_evidence: bool,
 *     exact: array{opening_balance: string, cash_sales: string, cash_in: string, cash_out: string, expected_closing: string}
 * }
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
        $shift = $this->findCurrentShift($user);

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

    /** @return ShiftReconciliation */
    public function closingSummary(User $user): array
    {
        $shift = $this->requiredCurrentShift($user);
        abort_unless($this->shiftAccess->canReviewOwnPosClose($user, $shift), 403);

        return $this->shiftService->reconciliation($shift);
    }

    public function closeShift(
        User $user,
        float|string $closingBalance,
        ?string $closingNotes = null,
        ?string $discrepancyReason = null,
    ): CashRegisterShift {
        $shift = $this->requiredCurrentShift($user);
        abort_unless($this->shiftAccess->canClose($user, $shift, pos: true), 403);

        return $this->shiftService->closeShift($shift, $closingBalance, $closingNotes, $discrepancyReason, actor: $user);
    }

    public function addMovement(User $user, string $type, float|string $amount, string $reason): CashRegisterShift
    {
        $shift = $this->requiredCurrentShift($user);
        abort_unless($this->shiftAccess->canMove($user, $shift, pos: true), 403);
        $this->shiftService->addMovement($shift, $type, $amount, $reason, $user);

        return $shift->fresh(['register.store', 'cashier']) ?? $shift;
    }

    public function discardCurrentShiftDrafts(User $user): int
    {
        $this->requiredCurrentShift($user);

        return $this->salesOrderService->discardCurrentPosDrafts($user);
    }

    /** @return ShiftReconciliation */
    public function reconciliation(CashRegisterShift $shift): array
    {
        return $this->shiftService->reconciliation($shift);
    }

    private function requiredCurrentShift(User $user): CashRegisterShift
    {
        $shift = $this->findCurrentShift($user) ?? throw new InvalidArgumentException('No open shift was found for this cashier.');
        abort_unless($this->shiftAccess->canAccessPosShift($user, $shift), 403);

        return $shift;
    }

    private function findCurrentShift(User $user): ?CashRegisterShift
    {
        return CashRegisterShift::query()
            ->where('user_id', $user->id)
            ->where('status', CashRegisterShiftStatus::OPEN)
            ->latest('opened_at')
            ->first();
    }
}
