<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashMovementType;
use App\Enums\CashRegisterShiftStatus;
use App\Enums\CashRegisterStatus;
use App\Enums\PaymentMethod;
use App\Enums\SalesOrderStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Models\CashRegisterShift;
use App\Models\ReceiptReassignment;
use App\Models\SalesOrder;
use App\Models\SalesReceipt;
use App\Models\User;
use App\Support\QrClosureReview;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use HashContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * @phpstan-import-type ClosingSnapshot from CashRegisterShift
 * @phpstan-import-type ClosureTiming from CashRegisterShift
 * @phpstan-import-type ConfirmedQrReceipt from CashRegisterShift
 * @phpstan-import-type QrAttestation from QrClosureReview
 *
 * @phpstan-type ShiftReconciliation array{
 *     opening_balance: float, cash_sales: float, cash_sales_count: int, cash_in: float, cash_out: float,
 *     expected_closing: float, open_drafts_count: int, has_missing_receipt_evidence: bool,
 *     exact: ClosingSnapshot['exact']
 * }
 */
final class CashRegisterShiftService
{
    private const TRANSITION_MAP = [
        'open' => ['closed', 'forced_close'],
        'closed' => [],
        'forced_close' => [],
    ];

    public function __construct(
        private readonly ShiftAccessService $shiftAccess,
        private readonly BusinessClock $clock,
        private readonly SalesOrderService $salesOrders,
    ) {}

    /**
     * Paginated, filtered list of shifts.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, CashRegisterShift>
     */
    public function list(array $filters, int $perPage = 20, ?User $actor = null, ?ReportSelection $selection = null): LengthAwarePaginator
    {
        $dateColumn = $selection !== null || ($filters['date_basis'] ?? 'opened') === 'closed' ? 'closed_at' : 'opened_at';
        $storeId = $selection === null ? (isset($filters['store_id']) ? (int) $filters['store_id'] : null) : $selection->storeId();
        $query = $actor === null
            ? CashRegisterShift::query()->with('cashier')
            : $this->shiftAccess->visibleShifts($actor, $storeId)
                ->with(['cashier' => fn ($cashier) => $cashier->withTrashed()->select('id', 'first_name', 'last_name')]);
        if ($selection !== null) {
            $selection->restrictShifts($query, $actor ?? abort(403));
            $query->whereIn('status', [CashRegisterShiftStatus::CLOSED, CashRegisterShiftStatus::FORCED_CLOSE]);
            ReportSegments::constrain($query, $dateColumn, $selection->segments());
        } else {
            $timezone = $this->clock->currentZone();
            $query->when(
                isset($filters['date_from']),
                fn ($q) => $q->where($dateColumn, '>=', CarbonImmutable::parse($filters['date_from'], $timezone)->startOfDay()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')),
            )->when(
                isset($filters['date_to']),
                fn ($q) => $q->where($dateColumn, '<', CarbonImmutable::parse($filters['date_to'], $timezone)->addDay()->startOfDay()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')),
            )->when(! empty($filters['report_to']), fn ($q) => $q->where($dateColumn, '<', CarbonImmutable::parse($filters['report_to'])->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')));
        }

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
            $this->clock->lock();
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
            $timezone = $this->clock->currentZone(locked: true);
            $openedAt = now()->toImmutable();

            $shift = CashRegisterShift::create([
                'cash_register_id' => $lockedRegister->id,
                'user_id' => $cashier->id,
                'status' => CashRegisterShiftStatus::OPEN,
                'opening_balance' => $amount,
                'opening_precision' => $precision,
                'opened_at' => $openedAt,
                'business_date' => $openedAt->setTimezone($timezone)->toDateString(),
                'business_timezone' => $timezone,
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

    /** @return array<string, mixed> */
    public function reviewClosing(CashRegisterShift $shift, User $actor, string $closingBalance, bool $exceptional, bool $pos = false): array
    {
        return DB::transaction(function () use ($shift, $actor, $closingBalance, $exceptional, $pos): array {
            $lockedShift = CashRegisterShift::query()->lockForUpdate()->findOrFail($shift->id);
            $currentActor = $this->authorizeLockedClose($actor, $lockedShift, $exceptional, $pos);
            $this->validateTransition($lockedShift->status->value, $this->closingStatus($exceptional)->value);

            $counted = CashRegisterPrecision::validate($closingBalance, null, movement: false);
            [$summary, $reviewToken, $timing, , $qrReceipts] = $this->closingReview($lockedShift, $currentActor, $counted, $exceptional);

            $draftIds = $summary['open_drafts_count'] === 0 ? [] : $this->salesOrders->discardableClosingDraftIds($lockedShift, $currentActor);

            return [
                ...$summary,
                ...$lockedShift->openingBusinessContext(),
                'closure_timing' => $timing,
                'exact' => [
                    ...$summary['exact'],
                    'closing_balance' => $counted->toScale(max(2, $counted->getScale()))->toString(),
                    'difference' => $counted->minus($summary['exact']['expected_closing'])->toString(),
                ],
                'review_token' => $reviewToken,
                ...($draftIds === [] ? [] : [
                    'discardable_draft_ids' => $draftIds,
                    'draft_discard_requires_reason' => $lockedShift->user_id !== $currentActor->id,
                ]),
                ...($qrReceipts === [] ? [] : ['qr_receipts' => array_map(static fn (array $receipt): array => [
                    'receipt_id' => $receipt['receipt_id'],
                    'received_amount' => $receipt['received_amount'],
                ], $qrReceipts)]),
            ];
        });
    }

    public function closeShift(
        CashRegisterShift $shift,
        float|string $closingBalance,
        User $actor,
        ?string $closingNotes = null,
        ?string $discrepancyReason = null,
        ?string $reviewToken = null,
        bool $pos = false,
        ?QrClosureReview $qrReview = null,
    ): CashRegisterShift {
        return $this->confirmClosing($shift, $actor, $closingBalance, $closingNotes, $discrepancyReason, $reviewToken, false, $pos, $qrReview);
    }

    public function forceCloseShift(
        CashRegisterShift $shift,
        User $manager,
        float|string $closingBalance,
        ?string $closingNotes = null,
        ?string $discrepancyReason = null,
        ?string $reviewToken = null,
        bool $pos = false,
        ?QrClosureReview $qrReview = null,
    ): CashRegisterShift {
        return $this->confirmClosing($shift, $manager, $closingBalance, $closingNotes, $discrepancyReason, $reviewToken, true, $pos, $qrReview);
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
    public function reconciliation(CashRegisterShift $shift): array
    {
        return $this->buildReconciliation($shift);
    }

    /** @return list<array{id: int, sale_id: int, amount: string, registered_by: ?string, recorded_at: string}> */
    public function cancellationCashOutflows(CashRegisterShift $shift): array
    {
        $returns = $shift->cancellationReturns()
            ->where('cash_amount', '>', 0)
            ->with(['user' => fn ($query) => $query->withTrashed()->select('id', 'first_name', 'last_name')])
            ->orderBy('recorded_at')->orderBy('id')->get();
        $rows = [];
        foreach ($returns as $return) {
            $rows[] = [
                'id' => $return->id,
                'sale_id' => $return->sales_order_id,
                'amount' => $return->cash_amount ?? throw new LogicException('A cancellation return must have a cash amount.'),
                'registered_by' => $return->user?->full_name,
                'recorded_at' => $return->recorded_at->toISOString() ?? throw new LogicException('A cancellation return must have a recorded timestamp.'),
            ];
        }

        return $rows;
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

    private function confirmClosing(
        CashRegisterShift $shift,
        User $actor,
        float|string $closingBalance,
        ?string $closingNotes,
        ?string $discrepancyReason,
        ?string $reviewToken,
        bool $exceptional,
        bool $pos,
        ?QrClosureReview $qrReview,
    ): CashRegisterShift {
        return DB::transaction(function () use ($shift, $actor, $closingBalance, $closingNotes, $discrepancyReason, $reviewToken, $exceptional, $pos, $qrReview): CashRegisterShift {
            $lockedShift = CashRegisterShift::query()->lockForUpdate()->findOrFail($shift->id);
            $currentActor = $this->authorizeLockedClose($actor, $lockedShift, $exceptional, $pos);
            $status = $this->closingStatus($exceptional);
            $this->validateTransition($lockedShift->status->value, $status->value);

            $counted = CashRegisterPrecision::validate($closingBalance, null, movement: false);
            [$snapshot, $closedAt] = $this->reviewedClosingSnapshot($lockedShift, $currentActor, $counted, $exceptional, $reviewToken, $qrReview);
            $expected = $snapshot['exact']['expected_closing'];
            $difference = $counted->minus($expected);

            if (! $exceptional && ! $difference->isZero()) {
                throw new InvalidArgumentException('Ordinary closure requires the counted cash to match the expected closing.');
            }

            if (! $exceptional && ($snapshot['closure_timing'] ?? 'unknown') === 'unknown') {
                throw new InvalidArgumentException('Ordinary closure requires a known opening business day.');
            }

            if ($exceptional && blank($discrepancyReason)) {
                throw new InvalidArgumentException('A reason is required for exceptional closure.');
            }

            $lockedShift->update([
                'status' => $status,
                'closing_snapshot' => $snapshot,
                'closing_balance' => $counted,
                'expected_closing' => $expected,
                'difference' => $difference,
                'closed_at' => $closedAt,
                'closed_by' => $currentActor->id,
                'closing_notes' => $closingNotes,
                'discrepancy_reason' => $discrepancyReason,
            ]);

            activity('cash_register_shift')
                ->performedOn($lockedShift)
                ->causedBy($currentActor)
                ->withProperties($exceptional
                    ? ['manager' => $currentActor->full_name, 'difference' => $difference->toString()]
                    : ['difference' => $difference->toString()])
                ->log($exceptional ? "Shift force-closed by {$currentActor->full_name}" : "Shift closed. Difference: {$difference}");

            return $lockedShift->load([
                'register',
                'cashier' => fn ($cashier) => $cashier->withTrashed(),
                'closer',
                'movements',
            ]);
        });
    }

    private function closingStatus(bool $exceptional): CashRegisterShiftStatus
    {
        return $exceptional ? CashRegisterShiftStatus::FORCED_CLOSE : CashRegisterShiftStatus::CLOSED;
    }

    private function authorizeLockedClose(User $actor, CashRegisterShift $shift, bool $exceptional, bool $pos): User
    {
        $currentActor = User::query()->find($actor->id);
        abort_if($currentActor === null || $currentActor->status !== 'active', 401);
        abort_unless($this->shiftAccess->canClose($currentActor, $shift, $exceptional, $pos), 403);

        return $currentActor;
    }

    /** @return ShiftReconciliation */
    private function buildReconciliation(CashRegisterShift $shift, ?HashContext $review = null): array
    {
        $open = $shift->status === CashRegisterShiftStatus::OPEN;
        $snapshot = $open ? null : $shift->closing_snapshot;

        if ($snapshot !== null) {
            return $this->reconciliationPayload($snapshot, 0);
        }

        if ($review !== null) {
            $shift->loadMissing(['movements', 'corrections']);
            hash_update($review, json_encode([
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
            ->when($open,
                fn ($query) => $query->whereDoesntHave('annulment')->whereDoesntHave('supersededByReplacement'),
                fn ($query) => $query->whereDoesntHave('introducedByReplacement'))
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
            'exact' => $this->cashBreakdown($shift, $cashSales, applyCorrections: $open, review: $review),
        ], $this->openPosDraftCount($shift));
    }

    /**
     * @param  ClosingSnapshot  $snapshot
     * @return ShiftReconciliation
     */
    private function reconciliationPayload(array $snapshot, int $draftCount): array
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
        ];
    }

    /** @return array{opening_balance: string, cash_sales: string, cash_in: string, cash_out: string, expected_closing: string} */
    private function cashBreakdown(CashRegisterShift $shift, BigDecimal $cashSales, bool $applyCorrections, ?HashContext $review = null): array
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

        // Cancellation returns are immutable cash exits, never adjustable movements.
        foreach ($shift->cancellationReturns()->orderBy('id')->select('id', 'cash_amount')->cursor() as $return) {
            $amount = $return->cash_amount ?? throw new LogicException('A cancellation return must have a cash amount.');
            $cashOut = $cashOut->plus($amount);
            if ($review !== null) {
                hash_update($review, json_encode(['cancellation_return', $return->id, $amount], JSON_THROW_ON_ERROR));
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

    /** @return list<ConfirmedQrReceipt> */
    private function confirmedQrReceipts(CashRegisterShift $shift): array
    {
        $receipts = SalesReceipt::query()
            ->where('cash_register_shift_id', $shift->id)
            ->where('payment_method', PaymentMethod::QR->value)
            ->whereNotNull('confirmed_at')
            ->whereDoesntHave('payment.annulment')
            ->with(['payment:id,amount', 'payment.latestAmountReplacement.replacementPayment'])
            ->orderBy('id')
            ->get(['id', 'sales_order_payment_id', 'received_amount', 'settlement_rounding', 'excess_amount', 'monetary_precision', 'confirmed_at']);

        $evidence = [];
        foreach ($receipts as $receipt) {
            $paymentId = $receipt->sales_order_payment_id;
            // Legacy replacement changes the applied version, not the confirmed physical receipt.
            $active = $receipt->payment?->latestAmountReplacement?->replacementPayment;
            $received = $active->received_amount ?? $receipt->received_amount;
            $rounding = $active->settlement_rounding ?? $receipt->settlement_rounding;
            $excess = $active->excess_amount ?? $receipt->excess_amount;
            $confirmedAt = $receipt->confirmed_at?->toISOString();
            if ($received === null || $rounding === null || $excess === null || $confirmedAt === null) {
                throw new LogicException('A confirmed QR receipt must have amounts and a confirmation timestamp.');
            }

            $evidence[] = [
                'receipt_id' => $receipt->id,
                'sales_order_payment_id' => $paymentId,
                'received_amount' => $received,
                'applied_amount' => $paymentId === null ? '0.00' : ($active->amount ?? $receipt->payment?->amount),
                'settlement_rounding' => $rounding,
                'excess_amount' => $excess,
                'monetary_precision' => $receipt->monetary_precision,
                'confirmed_at' => $confirmedAt,
            ];
        }

        return $evidence;
    }

    /** @return array{ShiftReconciliation, string, ClosureTiming, CarbonImmutable, list<ConfirmedQrReceipt>} */
    private function closingReview(CashRegisterShift $shift, User $actor, BigDecimal $counted, bool $exceptional): array
    {
        $key = config()->string('app.key');
        if ($key === '') {
            throw new LogicException('An application key is required to sign shift reviews.');
        }

        $review = hash_init('sha256', HASH_HMAC, $key);
        hash_update($review, json_encode([
            'cash-register-shift-close',
            $shift->id,
            $actor->id,
            $exceptional,
            $counted->toString(),
        ], JSON_THROW_ON_ERROR));

        $summary = $this->buildReconciliation($shift, $review);
        $instant = now()->toImmutable();
        $context = $shift->openingBusinessContext();
        $localDate = $context['business_timezone'] !== null
            ? $instant->setTimezone($context['business_timezone'])->toDateString()
            : null;
        $openingDate = $context['business_date'];
        $timing = match (true) {
            $localDate === null || $openingDate === null => 'unknown',
            $localDate === $openingDate => 'on_time',
            $localDate > $openingDate => 'late',
            default => 'unknown',
        };
        hash_update($review, json_encode([$context, $localDate, $timing], JSON_THROW_ON_ERROR));
        $qrReceipts = $this->confirmedQrReceipts($shift);
        hash_update($review, json_encode($qrReceipts, JSON_THROW_ON_ERROR));
        if ($shift->status === CashRegisterShiftStatus::OPEN) {
            $reassignments = ReceiptReassignment::query()
                ->whereIn('receipt_id', $shift->salesOrderPayments()->select('id'))
                ->orderBy('id')->pluck('id')->all();
            if ($reassignments !== []) {
                hash_update($review, json_encode(['receipt_reassignments', $reassignments], JSON_THROW_ON_ERROR));
            }
        }

        return [$summary, hash_final($review), $timing, $instant, $qrReceipts];
    }

    /** @return array{ClosingSnapshot, CarbonImmutable} */
    private function reviewedClosingSnapshot(
        CashRegisterShift $shift,
        User $actor,
        BigDecimal $counted,
        bool $exceptional,
        ?string $reviewToken,
        ?QrClosureReview $qrReview,
    ): array {
        [$summary, $expectedToken, $timing, $instant, $qrReceipts] = $this->closingReview($shift, $actor, $counted, $exceptional);
        if ($summary['open_drafts_count'] > 0) {
            throw new InvalidArgumentException('Complete or discard the active POS sale before closing this shift.');
        }

        if ($reviewToken === null || ! hash_equals($expectedToken, $reviewToken)) {
            throw new InvalidArgumentException('The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.');
        }

        $attestation = $this->validateQrReview($qrReceipts, $qrReview, $exceptional);

        $snapshot = [
            'cash_sales_count' => $summary['cash_sales_count'],
            'has_missing_receipt_evidence' => $summary['has_missing_receipt_evidence'],
            'closure_timing' => $timing,
            'exact' => $summary['exact'],
            'confirmed_qr_receipts' => $qrReceipts,
        ];
        if ($attestation !== null) {
            $snapshot['qr_review'] = $attestation;
        }

        return [$snapshot, $instant];
    }

    /**
     * @param  list<ConfirmedQrReceipt>  $receipts
     * @return QrAttestation|null
     */
    private function validateQrReview(array $receipts, ?QrClosureReview $review, bool $exceptional): ?array
    {
        if ($receipts === []) {
            if ($review !== null) {
                throw new InvalidArgumentException('There are no QR receipts to attest to in this shift.');
            }

            return null;
        }

        if ($review === null || ! $review->attested) {
            throw new InvalidArgumentException('Attest to the reviewed QR receipts before closing.');
        }

        $reviewedIds = array_column($receipts, 'receipt_id', 'receipt_id');
        foreach ($review->pending as $incident) {
            $id = $incident['receipt_id'];
            if (! isset($reviewedIds[$id])) {
                throw new InvalidArgumentException('QR incidents must identify distinct receipts in the reviewed shift.');
            }
            unset($reviewedIds[$id]);
            if (blank($incident['reason'])) {
                throw new InvalidArgumentException('A reason is required for each unresolved QR receipt.');
            }
        }

        if ($review->pending !== [] && ! $exceptional) {
            throw new InvalidArgumentException('Unresolved QR receipts require exceptional closure.');
        }

        $attestation = ['attested' => true, 'pending' => $review->pending];
        if ($review->confirmedTotal !== null) {
            $expectedTotal = BigDecimal::sum(...array_column($receipts, 'received_amount'));
            $confirmedTotal = BigDecimal::of($review->confirmedTotal);
            $difference = $confirmedTotal->minus($expectedTotal);
            if (! $exceptional && ! $difference->isZero()) {
                throw new InvalidArgumentException('An unresolved QR total difference requires exceptional closure.');
            }

            $attestation['aggregate'] = [
                'expected_total' => $expectedTotal->toString(),
                'confirmed_total' => $confirmedTotal->toString(),
                'difference' => $difference->toString(),
            ];
        }

        return $attestation;
    }

    private function openPosDraftCount(CashRegisterShift $shift): int
    {
        return SalesOrder::query()
            ->where('cash_register_shift_id', $shift->id)
            ->where('status', SalesOrderStatus::DRAFT)
            ->count();
    }

    private function validateTransition(string $from, string $to): void
    {
        $allowed = self::TRANSITION_MAP[$from] ?? [];

        if (! in_array($to, $allowed, true)) {
            throw new InvalidArgumentException("Cannot transition shift from {$from} to {$to}.");
        }
    }
}
