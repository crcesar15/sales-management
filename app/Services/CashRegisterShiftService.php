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

/**
 * @phpstan-import-type ClosingSnapshot from CashRegisterShift
 *
 * @phpstan-type ShiftReconciliation array{
 *     opening_balance: float, cash_sales: float, cash_sales_count: int, cash_in: float, cash_out: float,
 *     expected_closing: float, open_drafts_count: int, has_missing_receipt_evidence: bool,
 *     exact: ClosingSnapshot['exact'], review_token: string|null
 * }
 */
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
            $precision = CashRegisterPrecision::lockConfigured();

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

            $amount = CashRegisterPrecision::validate($openingBalance, $precision, movement: false);

            $shift = CashRegisterShift::create([
                'cash_register_id' => $lockedRegister->id,
                'user_id' => $cashier->id,
                'status' => CashRegisterShiftStatus::OPEN,
                'opening_balance' => $amount,
                'opening_precision' => $precision,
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
        ?string $reviewToken = null,
    ): CashRegisterShift {
        return DB::transaction(function () use ($shift, $closingBalance, $closingNotes, $discrepancyReason, $actor, $reviewToken): CashRegisterShift {
            $lockedShift = CashRegisterShift::query()->lockForUpdate()->findOrFail($shift->id);
            $this->validateTransition($lockedShift->status->value, CashRegisterShiftStatus::CLOSED->value);
            $snapshot = $this->reviewedClosingSnapshot($lockedShift, $reviewToken);
            $expected = $snapshot['exact']['expected_closing'];
            $counted = is_float($closingBalance) ? BigDecimal::fromFloatShortest($closingBalance) : BigDecimal::of($closingBalance);
            $difference = $counted->minus($expected);
            $this->validateDiscrepancyReason($difference, $discrepancyReason);

            $lockedShift->update([
                'status' => CashRegisterShiftStatus::CLOSED,
                'closing_snapshot' => $snapshot,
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
        ?string $reviewToken = null,
    ): CashRegisterShift {
        return DB::transaction(function () use ($shift, $manager, $closingBalance, $closingNotes, $discrepancyReason, $reviewToken): CashRegisterShift {
            $lockedShift = CashRegisterShift::query()->lockForUpdate()->findOrFail($shift->id);
            $this->validateTransition($lockedShift->status->value, CashRegisterShiftStatus::FORCED_CLOSE->value);
            $snapshot = $this->reviewedClosingSnapshot($lockedShift, $reviewToken);
            $expected = $snapshot['exact']['expected_closing'];
            $counted = is_float($closingBalance) ? BigDecimal::fromFloatShortest($closingBalance) : BigDecimal::of($closingBalance);
            $difference = $counted->minus($expected);
            $this->validateDiscrepancyReason($difference, $discrepancyReason);

            $lockedShift->update([
                'status' => CashRegisterShiftStatus::FORCED_CLOSE,
                'closing_snapshot' => $snapshot,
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

            $precision = CashRegisterPrecision::lockConfigured();
            $validatedAmount = CashRegisterPrecision::validate($amount, $precision, movement: true);

            $movement = CashRegisterMovement::create([
                'cash_register_shift_id' => $lockedShift->id,
                'user_id' => $user->id,
                'type' => $type,
                'amount' => $validatedAmount,
                'monetary_precision' => $precision,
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

    /** @return ShiftReconciliation */
    public function reconciliation(CashRegisterShift $shift, bool $includeReview = false): array
    {
        $open = $shift->status === CashRegisterShiftStatus::OPEN;
        $snapshot = $open ? null : $shift->closing_snapshot;
        $review = $open && $includeReview ? hash_init('sha256') : null;

        if ($snapshot !== null) {
            return $this->reconciliationPayload($snapshot, 0, null);
        }

        if ($review !== null) {
            $shift->loadMissing(['movements', 'corrections']);
            hash_update($review, json_encode([
                $shift->id,
                $shift->opening_balance,
                $shift->movements->sortBy('id')->values()->map(fn (CashRegisterMovement $movement): array => [
                    $movement->id, $movement->type->value, $movement->amount,
                ])->all(),
                $shift->corrections->sortBy('id')->values()->modelKeys(),
            ], JSON_THROW_ON_ERROR));
        }

        $cashSales = BigDecimal::of('0.00');
        $cashSalesCount = 0;
        $hasMissingReceiptEvidence = false;
        $cashPayments = $shift->salesOrderPayments()->where('payment_method', PaymentMethod::CASH->value)
            ->select('id', 'received_amount', 'amount')->when($review !== null, fn ($query) => $query->orderBy('id'))->cursor();
        foreach ($cashPayments as $payment) {
            $receipt = $payment->received_amount;
            $amount = $receipt ?? $payment->amount ?? throw new LogicException('A cash payment must have an applied amount.');
            $cashSales = $cashSales->plus($amount);
            $cashSalesCount++;
            $hasMissingReceiptEvidence = $hasMissingReceiptEvidence || $receipt === null;
            if ($review !== null) {
                hash_update($review, json_encode([$payment->id, $receipt, $payment->amount], JSON_THROW_ON_ERROR));
            }
        }

        return $this->reconciliationPayload([
            'cash_sales_count' => $cashSalesCount,
            'has_missing_receipt_evidence' => $hasMissingReceiptEvidence,
            'exact' => $open ? $this->correctedCash($shift, $cashSales) : $this->cashBreakdown($shift, $cashSales, applyCorrections: false),
        ], $this->openPosDraftCount($shift), $review !== null ? hash_final($review) : null);
    }

    /** @return array{expected_closing: string, difference: string}|null */
    public function historicalComparison(CashRegisterShift $shift): ?array
    {
        $cashSales = $shift->closing_snapshot['exact']['cash_sales'] ?? null;
        $counted = $shift->closing_balance;
        if ($shift->status === CashRegisterShiftStatus::OPEN || $cashSales === null || $counted === null) {
            return null;
        }

        $shift->loadMissing('corrections');
        if (! $shift->corrections->contains('mode', 'historical')) {
            return null;
        }

        $expected = $this->correctedCash($shift, $cashSales)['expected_closing'];

        return [
            'expected_closing' => $expected,
            'difference' => BigDecimal::of($counted)->minus($expected)->toString(),
        ];
    }

    /**
     * Apply the latest evidence to original opening and movements. The caller supplies cash receipts
     * so historical comparison can use a frozen breakdown instead of reading live payments.
     *
     * @return array{opening_balance: string, cash_sales: string, cash_in: string, cash_out: string, expected_closing: string}
     */
    public function correctedCash(CashRegisterShift $shift, BigDecimal|string $cashSales): array
    {
        return $this->cashBreakdown($shift, BigDecimal::of($cashSales), applyCorrections: true);
    }

    /**
     * @param  ClosingSnapshot  $snapshot
     * @return ShiftReconciliation
     */
    private function reconciliationPayload(array $snapshot, int $draftCount, ?string $reviewToken): array
    {
        $exact = $snapshot['exact'];

        return [
            'opening_balance' => (float) $exact['opening_balance'],
            'cash_sales' => (float) $exact['cash_sales'],
            'cash_sales_count' => $snapshot['cash_sales_count'],
            'cash_in' => (float) $exact['cash_in'],
            'cash_out' => (float) $exact['cash_out'],
            'expected_closing' => (float) $exact['expected_closing'],
            'open_drafts_count' => $draftCount,
            'has_missing_receipt_evidence' => $snapshot['has_missing_receipt_evidence'],
            'exact' => [
                'opening_balance' => $exact['opening_balance'],
                'cash_sales' => $exact['cash_sales'],
                'cash_in' => $exact['cash_in'],
                'cash_out' => $exact['cash_out'],
                'expected_closing' => $exact['expected_closing'],
            ],
            'review_token' => $reviewToken,
        ];
    }

    /** @return array{opening_balance: string, cash_sales: string, cash_in: string, cash_out: string, expected_closing: string} */
    private function cashBreakdown(CashRegisterShift $shift, BigDecimal $cashSales, bool $applyCorrections): array
    {
        $latest = [];
        if ($applyCorrections) {
            $corrections = $shift->relationLoaded('corrections') ? $shift->corrections : $shift->corrections()->cursor();
            foreach ($corrections as $correction) {
                $target = $correction->movement_id ?? 0;
                if (! isset($latest[$target]) || $correction->id > $latest[$target]->id) {
                    $latest[$target] = $correction;
                }
            }
        }

        $opening = $latest[0]->amount ?? $shift->opening_balance ?? throw new LogicException('A cash shift must have an opening balance.');
        $openingBalance = BigDecimal::of($opening);
        $cashIn = BigDecimal::of('0.00');
        $cashOut = BigDecimal::of('0.00');
        $movements = $shift->relationLoaded('movements') ? $shift->movements : $shift->movements()->select('id', 'type', 'amount')->cursor();
        foreach ($movements as $movement) {
            $correction = $latest[$movement->id] ?? null;
            if ($correction?->action === 'annul') {
                continue;
            }

            $evidence = $correction ?? $movement;
            $amount = $evidence->amount ?? throw new LogicException('A cash movement must have an amount.');
            if ($evidence->type === CashMovementType::CASH_IN) {
                $cashIn = $cashIn->plus($amount);
            } elseif ($evidence->type === CashMovementType::CASH_OUT) {
                $cashOut = $cashOut->plus($amount);
            }
        }

        return [
            'opening_balance' => $openingBalance->toString(),
            'cash_sales' => $cashSales->toString(),
            'cash_in' => $cashIn->toString(),
            'cash_out' => $cashOut->toString(),
            'expected_closing' => $openingBalance->plus($cashIn)->minus($cashOut)->plus($cashSales)->toString(),
        ];
    }

    /** @return ClosingSnapshot */
    private function reviewedClosingSnapshot(CashRegisterShift $shift, ?string $reviewToken): array
    {
        $summary = $this->reconciliation($shift, includeReview: true);
        if ($summary['open_drafts_count'] > 0) {
            throw new InvalidArgumentException('Complete or discard the active POS sale before closing this shift.');
        }

        if ($reviewToken === null ? $shift->corrections->isNotEmpty() : $reviewToken !== $summary['review_token']) {
            throw new InvalidArgumentException('The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.');
        }

        return [
            'cash_sales_count' => $summary['cash_sales_count'],
            'has_missing_receipt_evidence' => $summary['has_missing_receipt_evidence'],
            'exact' => $summary['exact'],
        ];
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
