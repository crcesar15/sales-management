<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashMovementType;
use App\Enums\CashRegisterShiftStatus;
use App\Enums\CashRegisterStatus;
use App\Enums\PaymentMethod;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\SalesOrder;
use App\Models\Setting;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

final class CashRegisterShiftService
{
    private const TRANSITION_MAP = [
        'open' => ['closed', 'forced_close'],
        'closed' => [],
        'forced_close' => [],
    ];

    /**
     * Paginated, filtered list of shifts.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, CashRegisterShift>
     */
    public function list(array $filters, int $perPage = 20, ?User $actor = null): LengthAwarePaginator
    {
        $dateColumn = ($filters['date_basis'] ?? 'opened') === 'closed' ? 'closed_at' : 'opened_at';
        $timezone = (string) Setting::get('timezone', config('app.timezone'));
        $query = $actor === null
            ? CashRegisterShift::query()->with('cashier')
            : app(ShiftAccessService::class)->visibleShifts($actor, isset($filters['store_id']) ? (int) $filters['store_id'] : null)
                ->with(['cashier' => fn ($cashier) => $cashier->withTrashed()->select('id', 'first_name', 'last_name')]);

        return $query->with(['register', 'movements'])
            ->when(
                isset($filters['cash_register_id']),
                fn ($q) => $q->where('cash_register_id', $filters['cash_register_id']),
            )
            ->when(
                isset($filters['user_id']),
                fn ($q) => $q->where('user_id', $filters['user_id']),
            )
            ->when(
                isset($filters['status']),
                fn ($q) => $q->where('status', $filters['status']),
            )
            ->when(
                isset($filters['date_from']),
                fn ($q) => $q->where($dateColumn, '>=', CarbonImmutable::parse($filters['date_from'], $timezone)->startOfDay()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')),
            )
            ->when(
                isset($filters['date_to']),
                fn ($q) => $q->where($dateColumn, '<', CarbonImmutable::parse($filters['date_to'], $timezone)->addDay()->startOfDay()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')),
            )
            ->when(! empty($filters['report_to']), fn ($q) => $q->where($dateColumn, '<', CarbonImmutable::parse($filters['report_to'])->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')))
            ->orderBy('opened_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Open a new shift on a cash register.
     *
     * @throws InvalidArgumentException if register is inactive or already has an open shift
     */
    public function openShift(
        CashRegister $register,
        User $cashier,
        float|string $openingBalance,
        ?string $openingNotes = null,
    ): CashRegisterShift {
        return DB::transaction(function () use ($register, $cashier, $openingBalance, $openingNotes): CashRegisterShift {
            $lockedRegister = CashRegister::query()
                ->lockForUpdate()
                ->findOrFail($register->id);

            if ($lockedRegister->status !== CashRegisterStatus::ACTIVE) {
                throw new InvalidArgumentException('Cannot open a shift on an inactive register.');
            }

            if (CashRegisterShift::query()
                ->where('cash_register_id', $lockedRegister->id)
                ->where('status', CashRegisterShiftStatus::OPEN)
                ->exists()) {
                throw new InvalidArgumentException('A shift is already open on this register.');
            }

            if (CashRegisterShift::query()
                ->where('user_id', $cashier->id)
                ->where('status', CashRegisterShiftStatus::OPEN)
                ->exists()) {
                throw new InvalidArgumentException('This cashier already has an open shift.');
            }

            $shift = CashRegisterShift::create([
                'cash_register_id' => $lockedRegister->id,
                'user_id' => $cashier->id,
                'status' => CashRegisterShiftStatus::OPEN,
                'opening_balance' => $openingBalance,
                'opened_at' => now(),
                'opening_notes' => $openingNotes,
            ]);

            activity('cash_register_shift')
                ->performedOn($shift)
                ->causedBy($cashier)
                ->withProperties(['register' => $lockedRegister->name])
                ->log("Shift opened on register {$lockedRegister->name}");

            return $shift->load(['register', 'cashier']);
        });
    }

    /**
     * Close a shift normally.
     *
     * @throws InvalidArgumentException if shift is not open
     */
    public function closeShift(
        CashRegisterShift $shift,
        float|string $closingBalance,
        ?string $closingNotes = null,
        ?string $discrepancyReason = null,
        ?User $actor = null,
    ): CashRegisterShift {
        return DB::transaction(function () use ($shift, $closingBalance, $closingNotes, $discrepancyReason, $actor): CashRegisterShift {
            $lockedShift = CashRegisterShift::query()->lockForUpdate()->findOrFail($shift->id);
            $this->validateTransition($lockedShift->status->value, CashRegisterShiftStatus::CLOSED->value);
            $this->requireNoOpenPosDrafts($lockedShift);
            $expected = $this->reconciliation($lockedShift)['exact']['expected_closing'];
            $counted = is_float($closingBalance) ? BigDecimal::fromFloatShortest($closingBalance) : BigDecimal::of($closingBalance);
            $difference = $counted->minus($expected);
            $this->validateDiscrepancyReason($difference, $discrepancyReason);

            $lockedShift->update([
                'status' => CashRegisterShiftStatus::CLOSED,
                'closing_balance' => $counted,
                'expected_closing' => $expected,
                'difference' => $difference,
                'closed_at' => now(),
                'closing_notes' => $closingNotes,
                'discrepancy_reason' => $discrepancyReason,
            ]);

            activity('cash_register_shift')
                ->performedOn($lockedShift)
                ->causedBy($actor)
                ->withProperties(['difference' => $difference->toString()])
                ->log("Shift closed. Difference: {$difference}");

            return $lockedShift->load(['register', 'cashier', 'movements']);
        });
    }

    /**
     * Force-close a shift with manager permission.
     *
     * @throws InvalidArgumentException if shift is not open
     */
    public function forceCloseShift(
        CashRegisterShift $shift,
        User $manager,
        float|string $closingBalance,
        ?string $closingNotes = null,
        ?string $discrepancyReason = null,
    ): CashRegisterShift {
        return DB::transaction(function () use ($shift, $manager, $closingBalance, $closingNotes, $discrepancyReason): CashRegisterShift {
            $lockedShift = CashRegisterShift::query()->lockForUpdate()->findOrFail($shift->id);
            $this->validateTransition($lockedShift->status->value, CashRegisterShiftStatus::FORCED_CLOSE->value);
            $this->requireNoOpenPosDrafts($lockedShift);
            $expected = $this->reconciliation($lockedShift)['exact']['expected_closing'];
            $counted = is_float($closingBalance) ? BigDecimal::fromFloatShortest($closingBalance) : BigDecimal::of($closingBalance);
            $difference = $counted->minus($expected);
            $this->validateDiscrepancyReason($difference, $discrepancyReason);

            $lockedShift->update([
                'status' => CashRegisterShiftStatus::FORCED_CLOSE,
                'closing_balance' => $counted,
                'expected_closing' => $expected,
                'difference' => $difference,
                'closed_at' => now(),
                'closing_notes' => $closingNotes,
                'discrepancy_reason' => $discrepancyReason,
            ]);

            activity('cash_register_shift')
                ->performedOn($lockedShift)
                ->causedBy($manager)
                ->withProperties(['manager' => $manager->full_name, 'difference' => $difference->toString()])
                ->log("Shift force-closed by {$manager->full_name}");

            return $lockedShift->load(['register', 'cashier', 'movements']);
        });
    }

    /**
     * Add a cash movement to an open shift.
     *
     * @throws InvalidArgumentException if shift is not open
     */
    public function addMovement(CashRegisterShift $shift, string $type, float|string $amount, string $reason, User $user): CashRegisterMovement
    {
        return DB::transaction(function () use ($shift, $type, $amount, $reason, $user): CashRegisterMovement {
            $lockedShift = CashRegisterShift::query()->lockForUpdate()->findOrFail($shift->id);

            if ($lockedShift->status !== CashRegisterShiftStatus::OPEN) {
                throw new InvalidArgumentException("Cannot add a movement to a {$lockedShift->status->value} shift.");
            }

            $movement = CashRegisterMovement::create([
                'cash_register_shift_id' => $lockedShift->id,
                'user_id' => $user->id,
                'type' => $type,
                'amount' => $amount,
                'reason' => $reason,
            ]);

            activity('cash_register_movement')
                ->performedOn($movement)
                ->causedBy($user)
                ->withProperties(['type' => $type, 'amount' => $amount, 'shift_id' => $lockedShift->id])
                ->log("Movement ({$type}) of {$amount} added to shift {$lockedShift->id}");

            return $movement->load('user');
        });
    }

    /**
     * @return array{
     *     opening_balance: float, cash_sales: float, cash_sales_count: int, cash_in: float, cash_out: float,
     *     expected_closing: float, open_drafts_count: int, has_missing_receipt_evidence: bool,
     *     exact: array{opening_balance: string, cash_sales: string, cash_in: string, cash_out: string, expected_closing: string}
     * }
     */
    public function reconciliation(CashRegisterShift $shift): array
    {
        $cashIn = BigDecimal::of('0.00');
        $cashOut = BigDecimal::of('0.00');
        foreach ($shift->movements()->select('type', 'amount')->cursor() as $movement) {
            $amount = $movement->amount ?? throw new LogicException('A cash movement must have an amount.');
            if ($movement->type === CashMovementType::CASH_IN) {
                $cashIn = $cashIn->plus($amount);
            } elseif ($movement->type === CashMovementType::CASH_OUT) {
                $cashOut = $cashOut->plus($amount);
            }
        }

        $cashSales = BigDecimal::of('0.00');
        $cashSalesCount = 0;
        $hasMissingReceiptEvidence = false;
        $cashPayments = $shift->salesOrderPayments()->where('payment_method', PaymentMethod::CASH->value)
            ->select('received_amount', 'amount')->cursor();
        foreach ($cashPayments as $payment) {
            $receipt = $payment->received_amount;
            $amount = $receipt ?? $payment->amount ?? throw new LogicException('A cash payment must have an applied amount.');
            $cashSales = $cashSales->plus($amount);
            $cashSalesCount++;
            $hasMissingReceiptEvidence = $hasMissingReceiptEvidence || $receipt === null;
        }

        $openingBalance = BigDecimal::of($shift->opening_balance ?? throw new LogicException('A cash shift must have an opening balance.'));
        $expected = $openingBalance->plus($cashIn)->minus($cashOut)->plus($cashSales);

        return [
            'opening_balance' => $openingBalance->toFloat(),
            'cash_sales' => $cashSales->toFloat(),
            'cash_sales_count' => $cashSalesCount,
            'cash_in' => $cashIn->toFloat(),
            'cash_out' => $cashOut->toFloat(),
            'expected_closing' => $expected->toFloat(),
            'open_drafts_count' => $this->openPosDraftCount($shift),
            'has_missing_receipt_evidence' => $hasMissingReceiptEvidence,
            'exact' => [
                'opening_balance' => $openingBalance->toString(),
                'cash_sales' => $cashSales->toString(),
                'cash_in' => $cashIn->toString(),
                'cash_out' => $cashOut->toString(),
                'expected_closing' => $expected->toString(),
            ],
        ];
    }

    private function requireNoOpenPosDrafts(CashRegisterShift $shift): void
    {
        if ($this->openPosDraftCount($shift) > 0) {
            throw new InvalidArgumentException('Complete or discard the active POS sale before closing this shift.');
        }
    }

    private function openPosDraftCount(CashRegisterShift $shift): int
    {
        return SalesOrder::query()
            ->where('cash_register_shift_id', $shift->id)
            ->where('status', SalesOrderStatus::DRAFT)
            ->where('payment_status', SalesOrderPaymentStatus::PENDING)
            ->count();
    }

    private function validateTransition(string $from, string $to): void
    {
        $allowed = self::TRANSITION_MAP[$from] ?? [];

        if (! in_array($to, $allowed, true)) {
            throw new InvalidArgumentException("Cannot transition shift from {$from} to {$to}.");
        }
    }

    private function validateDiscrepancyReason(BigDecimal $difference, ?string $discrepancyReason): void
    {
        if (! $difference->isZero() && blank($discrepancyReason)) {
            throw new InvalidArgumentException('A discrepancy reason is required when the counted cash does not match the expected closing.');
        }
    }
}
