<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashRegisterShiftStatus;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\PermissionsEnum;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Models\Batch;
use App\Models\CashRegisterShift;
use App\Models\Customer;
use App\Models\CustomerReceivableEntry;
use App\Models\MeasurementUnit;
use App\Models\ProductVariant;
use App\Models\ProductVariantUnit;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderPayment;
use App\Models\SalesOrderStockAllocation;
use App\Models\SalesReceipt;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Models\VariantStoreLocation;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * @phpstan-import-type ReturnInput from SalesOrderCancellationReturnService
 *
 * @phpstan-type HandoverAllocation array{
 *     sales_order_item_id: int,
 *     batch_id: int,
 *     quantity: int,
 *     product: string,
 *     variant: string,
 *     brand: string|null,
 *     base_unit: string,
 *     batch_identifier: string,
 *     expiry_date: string|null,
 *     location_code: string|null
 * }
 * @phpstan-type HandoverPreview array{token: string, customer_id?: int|null, allocations: list<HandoverAllocation>}
 */
final class SalesOrderService
{
    public function __construct(
        private readonly InventoryCostService $inventoryCostService,
        private readonly SalesOrderTotalsService $totalsService,
        private readonly MonetaryPrecisionService $money,
        private readonly BusinessClock $clock,
        private readonly SaleAccessService $saleAccess,
        private readonly ReportingScopeService $receiptScope,
        private readonly ShiftAccessService $shiftAccess,
        private readonly SalesReceiptProofService $proofs,
        private readonly SalesOrderCancellationReturnService $cancellationReturns,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, SalesOrder>
     */
    public function list(
        array $filters,
        User $actor,
        int $perPage = 20,
        ?ReportSelection $selection = null,
        string $orderBy = 'created_at',
        string $orderDirection = 'desc',
    ): LengthAwarePaginator {
        $storeId = $selection === null ? (isset($filters['store_id']) ? (int) $filters['store_id'] : null) : $selection->storeId();
        $query = app(ReportingScopeService::class)->sales($actor, $storeId)
            ->with([
                'customer',
                'user',
                'store' => fn ($stores) => $stores->withTrashed(),
                'cashRegisterShift',
                'items.productVariant.product.brand',
                'items.saleUnit',
                'payments.reassignment',
                'payments.annulment',
                'incomingReceiptReassignments.receipt',
            ]);

        if (! $actor->can('sales.view_all') || ($selection !== null && ! $selection->includesPeers())) {
            $query->where('user_id', $actor->id);
        }

        $query->when(
            $filters['search'] ?? null,
            fn ($q, $search) => $q->where(function ($q) use ($search): void {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($q) => $q->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            }),
        );

        $query->when(
            $filters['status'] ?? null,
            fn ($q, $status) => $q->where('status', $status),
        );

        $paymentStatus = $filters['payment_status'] ?? null;
        if ($paymentStatus === 'unpaid') {
            $query
                ->where(function (Builder $openDebt): void {
                    $openDebt->where('status', SalesOrderStatus::FULFILLED)->orWhere(function (Builder $corrected): void {
                        $corrected->where('status', SalesOrderStatus::COMPLETED)->where(function (Builder $history): void {
                            $history->whereHas('outgoingReceiptReassignments')
                                ->orWhereHas('receivableEntries', fn (Builder $entries) => $entries->whereNotNull('sales_payment_annulment_id'));
                        });
                    });
                })->whereIn('payment_status', [SalesOrderPaymentStatus::PENDING, SalesOrderPaymentStatus::PARTIALLY_PAID]);
        } elseif (is_string($paymentStatus) && ($paymentStatusEnum = SalesOrderPaymentStatus::tryFrom($paymentStatus)) !== null) {
            $query->where('payment_status', $paymentStatusEnum);
        }

        $dateColumn = $selection !== null || ($filters['date_basis'] ?? 'created') === 'fulfilled' ? 'fulfilled_at' : 'created_at';
        if ($dateColumn === 'fulfilled_at') {
            $query->whereIn('status', [SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED]);
        }
        if ($selection !== null) {
            $query->whereIn('store_id', $selection->storeIds());
            ReportSegments::constrain($query, $dateColumn, $selection->segments());
        } else {
            $timezone = (string) Setting::get('timezone', config('app.timezone'));
            $storageTimezone = (string) config('app.timezone');
            if (! empty($filters['from'])) {
                $query->where($dateColumn, '>=', CarbonImmutable::parse($filters['from'], $timezone)->startOfDay()->setTimezone($storageTimezone)->format('Y-m-d H:i:s'));
            }
            if (! empty($filters['to'])) {
                $query->where($dateColumn, '<', CarbonImmutable::parse($filters['to'], $timezone)->addDay()->startOfDay()->setTimezone($storageTimezone)->format('Y-m-d H:i:s'));
            }
            if (! empty($filters['report_to'])) {
                $query->where($dateColumn, '<', CarbonImmutable::parse($filters['report_to'])->setTimezone($storageTimezone)->format('Y-m-d H:i:s'));
            }
        }

        $this->applyWebSort($query, $orderBy, $orderDirection);

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, SalesOrder>
     */
    public function listForPos(array $filters, User $actor, ?CashRegisterShift $shift): Collection
    {
        $query = $this->posVisibleOrdersQuery($actor, $shift)
            ->with([
                'customer:id,first_name,last_name,tax_id,tax_id_name',
                'user:id,first_name,last_name',
                'store' => fn ($stores) => $stores->withTrashed()->select(['id', 'name', 'code']),
            ])
            ->withCount('items');

        $query->when(
            $filters['search'] ?? null,
            fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->where('id', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($query) => $query->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            }),
        );

        $query->when(
            $filters['status'] ?? null,
            fn ($query, $status) => $query->where('status', $status),
        );

        $query->when(
            $filters['from'] ?? null,
            fn ($query, $from) => $query->whereDate('created_at', '>=', $from),
        );

        $query->when(
            $filters['to'] ?? null,
            fn ($query, $to) => $query->whereDate('created_at', '<=', $to),
        );

        return $query->latest('created_at')->get();
    }

    public function getPosVisibleOrder(SalesOrder $order, User $actor, ?CashRegisterShift $shift): SalesOrder
    {
        return $this->posVisibleOrdersQuery($actor, $shift)
            ->with([
                'customer',
                'user' => fn ($users) => $users->withTrashed(),
                'store' => fn ($stores) => $stores->withTrashed(),
                'cashRegisterShift.register',
                'fulfiller' => fn ($users) => $users->withTrashed(),
                'canceller:id,first_name,last_name',
                'items.productVariant.product.brand',
                'items.productVariant.product.measurementUnit',
                'items.productVariant.values',
                'items.saleUnit',
                'items.stockAllocations.batch',
                'payments.user:id,first_name,last_name',
                'payments.receivingStore:id,name',
                'payments.cashRegisterShift',
            ])
            ->whereKey($order->id)
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): SalesOrder
    {
        return $this->createDraft($data, $actor, SalesOrderOrigin::ADMINISTRATION);
    }

    /** @param array<string, mixed> $data */
    public function createPosDraft(array $data, User $actor): SalesOrder
    {
        return DB::transaction(function () use ($data, $actor): SalesOrder {
            $shift = $this->requiredPosShift($actor, true);
            $draft = $this->preparePosDraftData($data, $shift);
            $draft['items'] = $this->normalizePosItems($draft['items']);
            $order = $this->createDraft($draft, $actor, SalesOrderOrigin::POS);

            return $this->loadPosOrder($order);
        });
    }

    /** @param array<string, mixed> $data */
    public function updatePosDraft(SalesOrder $order, array $data, User $actor): SalesOrder
    {
        return DB::transaction(function () use ($order, $data, $actor): SalesOrder {
            $shift = $this->requiredPosShift($actor, true);
            $lockedOrder = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            $this->assertPosDraft($lockedOrder, $actor, $shift);

            $this->updateLockedDraft($lockedOrder, $this->preparePosDraftData($data, $shift), $actor, pos: true);

            return $this->loadPosOrder($lockedOrder);
        });
    }

    public function assertPosCheckout(User $actor, ?SalesOrder $order = null): void
    {
        $shift = $this->requiredPosShift($actor);
        if ($order !== null) {
            $this->assertPosDraft($order, $actor, $shift);
        }
    }

    public function getPosDraft(SalesOrder $order, User $actor): SalesOrder
    {
        $this->assertPosCheckout($actor, $order);

        return $this->loadPosOrder($order);
    }

    public function countPosDrafts(CashRegisterShift $shift, User $actor): int
    {
        return $this->ownPosDrafts($shift, $actor)->count();
    }

    /** @param array<string, mixed> $data */
    public function completePosSale(SalesOrder $order, array $data, User $actor): SalesOrder
    {
        $handoverToken = (string) $data['handover_token'];
        $previewLock = Cache::lock($this->handoverPreviewLockKey($handoverToken), 15);
        if (! $previewLock->get()) {
            throw new InvalidArgumentException('The handover list is currently being used. Generate a new list.');
        }

        $retainedProofs = [];
        try {
            try {
                $completedOrder = DB::transaction(function () use ($order, $data, $actor, $handoverToken, &$retainedProofs): SalesOrder {
                    $this->clock->lock();
                    $shift = $this->requiredPosShift($actor, true);
                    $lockedOrder = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
                    $this->assertPosDraft($lockedOrder, $actor, $shift);
                    $this->assertPosItemsAvailable($lockedOrder);
                    $lockedOrder->load('items');

                    $preview = $this->handoverPreview($handoverToken, $lockedOrder, $actor);
                    $precision = (int) Setting::get('decimal_precision', 2, locked: true);
                    if (($preview['collection_precision'] ?? null) !== $precision
                        || (isset($data['collection_precision']) && (int) $data['collection_precision'] !== $precision)) {
                        throw new InvalidArgumentException(__('The collection precision changed. Refresh the payment and confirm it again.'));
                    }
                    if (($preview['context'] ?? null) !== 'pos'
                        || ($preview['shift_id'] ?? null) !== $shift->id
                        || ($preview['order_fingerprint'] ?? null) !== $this->orderFingerprint($lockedOrder)) {
                        throw new InvalidArgumentException('The handover list is no longer available. Generate a new list.');
                    }

                    $total = $this->requirePositiveTotal($lockedOrder);
                    if (! $this->isUnpaidAndUndelivered($lockedOrder)) {
                        throw new InvalidArgumentException('This POS draft is not available for the current shift.');
                    }
                    $payments = $this->posPayments($data, $total, $precision);
                    $this->validateLockedDraft($lockedOrder, $actor);
                    $this->postPosReceipts($lockedOrder, $shift, $actor, $payments, $total, $precision, $data, $retainedProofs);

                    return $this->fulfillUsingPreview($lockedOrder, $preview['allocations'], $actor, pos: true);
                });
            } catch (Throwable $exception) {
                foreach ($retainedProofs as $path) {
                    $this->proofs->discardRetainedPath($path);
                }

                throw $exception;
            }

            Cache::forget($this->handoverPreviewCacheKey($handoverToken));

            return $completedOrder;
        } finally {
            $previewLock->release();
        }
    }

    public function discardPosDraft(SalesOrder $order, User $actor): void
    {
        DB::transaction(function () use ($order, $actor): void {
            $shift = $this->requiredPosShift($actor, true);
            $lockedOrder = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            $this->assertPosDraft($lockedOrder, $actor, $shift);
            $this->cancelLockedOrder($lockedOrder, 'Discarded at POS checkout.', $actor);
        });
    }

    /** @return list<int> */
    public function discardableClosingDraftIds(CashRegisterShift $shift, User $actor): array
    {
        if ($shift->status !== CashRegisterShiftStatus::OPEN || ! $this->canDiscardClosingDrafts($shift, $actor)) {
            return [];
        }

        $orders = SalesOrder::query()->where('cash_register_shift_id', $shift->id)
            ->where('status', SalesOrderStatus::DRAFT)->orderBy('id')->get();

        return array_values($orders
            ->filter(fn (SalesOrder $order): bool => $this->isDiscardableClosingDraft($order, $shift, $actor))
            ->map(static fn (SalesOrder $order): int => $order->id)->all());
    }

    public function canDiscardClosingDrafts(CashRegisterShift $shift, User $actor): bool
    {
        $grants = $actor->getAllPermissions()->where('guard_name', 'web')->pluck('name');
        if ($shift->user_id === $actor->id) {
            return $grants->contains(PermissionsEnum::POS_ACCESS->value)
                && $this->saleAccess->activeStores($actor, pos: true)->whereKey($shift->register?->store_id)->exists();
        }

        return $grants->contains(PermissionsEnum::SALES_VIEW->value)
            && $grants->contains(PermissionsEnum::SALES_VIEW_ALL->value)
            && $this->shiftAccess->canClose($actor, $shift, exceptional: true)
            && $this->saleAccess->activeStores($actor)->whereKey($shift->register?->store_id)->exists();
    }

    /** @param list<int> $saleIds */
    public function discardClosingDrafts(CashRegisterShift $shift, User $actor, array $saleIds, ?string $reason = null): int
    {
        return DB::transaction(function () use ($shift, $actor, $saleIds, $reason): int {
            // Use the same lock order as checkout, single-draft discard and closing review.
            $lockedShift = CashRegisterShift::query()->lockForUpdate()->findOrFail($shift->id);
            $orders = SalesOrder::query()->where('cash_register_shift_id', $lockedShift->id)
                ->whereKey($saleIds)->orderBy('id')->lockForUpdate()->get();

            // Start non-locking reads only after the sale locks so evidence reads see committed predecessors.
            $currentActor = User::query()->find($actor->id);
            abort_if($currentActor === null || $currentActor->status !== 'active', 401);
            abort_unless($this->canDiscardClosingDrafts($lockedShift, $currentActor), 403);
            if ($lockedShift->user_id !== $currentActor->id && ($reason === null || mb_trim($reason) === '')) {
                throw new InvalidArgumentException('A reason is required to discard another cashier’s drafts.');
            }

            if ($lockedShift->status !== CashRegisterShiftStatus::OPEN || $saleIds === [] || $orders->count() !== count($saleIds)
                || $orders->contains(fn (SalesOrder $order): bool => ! $this->isDiscardableClosingDraft($order, $lockedShift, $currentActor))) {
                throw new InvalidArgumentException('The reviewed drafts changed. No drafts were discarded.');
            }

            foreach ($orders as $order) {
                $this->applyCancellation($order, $reason ?? 'Discarded in bulk at POS.', $currentActor);
            }

            return $orders->count();
        });
    }

    public function discardCurrentPosDrafts(User $actor): int
    {
        return DB::transaction(function () use ($actor): int {
            $shift = $this->requiredPosShift($actor, true);
            $orders = $this->ownPosDrafts($shift, $actor)->lockForUpdate()->get();

            foreach ($orders as $order) {
                $this->assertPosDraft($order, $actor, $shift);
                $this->cancelLockedOrder($order, 'Discarded in bulk at POS.', $actor);
            }

            return $orders->count();
        });
    }

    /**
     * Update a draft sales order.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(SalesOrder $order, array $data, User $actor): SalesOrder
    {
        return DB::transaction(function () use ($order, $data, $actor): SalesOrder {
            if ($order->origin === SalesOrderOrigin::POS && $order->cash_register_shift_id !== null) {
                CashRegisterShift::query()->lockForUpdate()->findOrFail($order->cash_register_shift_id);
            }
            $lockedOrder = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($this->saleAccess->canEdit($actor, $lockedOrder), 403);
            $this->updateLockedDraft($lockedOrder, $data, $actor);

            return $this->loadOrder($lockedOrder);
        });
    }

    public function reopen(SalesOrder $order, User $actor): SalesOrder
    {
        return DB::transaction(function () use ($order, $actor): SalesOrder {
            $lockedOrder = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($this->saleAccess->canManage($actor, $lockedOrder), 403);
            if ($lockedOrder->status !== SalesOrderStatus::VALIDATED) {
                throw new InvalidArgumentException('Only validated orders can be reopened for editing.');
            }

            if ($lockedOrder->payment_status !== SalesOrderPaymentStatus::PENDING || $lockedOrder->payments()->exists()) {
                throw new InvalidArgumentException('Orders with payments cannot be reopened for editing. Create a new sales order for additional products.');
            }

            $lockedOrder->update([
                'status' => SalesOrderStatus::DRAFT,
                'validated_at' => null,
            ]);

            activity('sales_order')
                ->performedOn($lockedOrder)
                ->causedBy($actor)
                ->withProperties(['from' => SalesOrderStatus::VALIDATED->value, 'to' => SalesOrderStatus::DRAFT->value])
                ->log("Order {$lockedOrder->id} reopened for editing");

            return $this->loadOrder($lockedOrder);
        });
    }

    public function validate(SalesOrder $order, User $actor): SalesOrder
    {
        return DB::transaction(function () use ($order, $actor): SalesOrder {
            $lockedOrder = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($this->saleAccess->canManage($actor, $lockedOrder), 403);
            $this->validateLockedDraft($lockedOrder, $actor);

            return $this->loadOrder($lockedOrder);
        });
    }

    /**
     * @return array{
     *     token: string,
     *     allocations: array<int, array{
     *         sales_order_item_id: int,
     *         batch_id: int,
     *         quantity: int,
     *         product: string,
     *         variant: string,
     *         brand: string|null,
     *         base_unit: string,
     *         batch_identifier: string,
     *         expiry_date: string|null,
     *         location_code: string|null
     *     }>
     * }
     */
    public function previewFulfillment(SalesOrder $order, User $actor): array
    {
        $order = SalesOrder::query()
            ->with(['items.productVariant.product.brand', 'items.productVariant.product.measurementUnit'])
            ->findOrFail($order->id);

        abort_unless($this->saleAccess->canManage($actor, $order), 403);
        if ($order->status !== SalesOrderStatus::VALIDATED) {
            throw new InvalidArgumentException('Only validated orders can generate a handover list.');
        }
        $this->requirePaidOrNamedCustomer($order);
        $this->requirePositiveTotal($order);

        return $this->storeHandoverPreview($order, $actor, $this->planFulfillmentAllocations($order), 5);
    }

    /** @return HandoverPreview */
    public function previewPosFulfillment(SalesOrder $order, User $actor): array
    {
        $shift = $this->requiredPosShift($actor);
        $order = SalesOrder::query()
            ->with(['items.productVariant.product.brand', 'items.productVariant.product.measurementUnit'])
            ->findOrFail($order->id);
        $this->assertPosDraft($order, $actor, $shift);

        return ['customer_id' => $order->customer_id] + $this->storeHandoverPreview(
            $order,
            $actor,
            $this->planFulfillmentAllocations($order),
            10,
            $shift->id,
            'pos',
        );
    }

    public function fulfill(SalesOrder $order, string $handoverToken, User $actor): SalesOrder
    {
        $previewLock = Cache::lock($this->handoverPreviewLockKey($handoverToken), 15);
        if (! $previewLock->get()) {
            throw new InvalidArgumentException('The handover list is currently being used. Generate a new list.');
        }

        try {
            $preview = $this->handoverPreview($handoverToken, $order, $actor);
            if (($preview['context'] ?? null) !== 'sales_order') {
                throw new InvalidArgumentException('The handover list is no longer available. Generate a new list.');
            }
            $fulfilledOrder = $this->fulfillUsingPreview($order, $preview['allocations'], $actor);
            Cache::forget($this->handoverPreviewCacheKey($handoverToken));

            return $fulfilledOrder;
        } finally {
            $previewLock->release();
        }
    }

    /** @param array<int, array{payment_method: string, amount: int|float|string, reference?: string|null, tendered_amount?: int|float|string|null, change_amount?: int|float|string}> $payments */
    public function pay(SalesOrder $order, array $payments, User $actor, ?int $confirmedPrecision = null): SalesOrder
    {
        return $this->recordPayments($order, $payments, $actor, $confirmedPrecision);
    }

    public function canReceivePayments(SalesOrder $order, User $actor): bool
    {
        return $this->saleAccess->canCollect($actor, $order)
            && $this->hasPayableStatus($order)
            && $order->exactOutstandingBalance()->isPositive()
            && $this->saleAccess->canReceiveInShift($actor, $this->saleAccess->ownReceivingShift($actor));
    }

    /** @param ReturnInput|null $refund */
    public function cancel(SalesOrder $order, string $reason, User $actor, ?array $refund = null): void
    {
        DB::transaction(function () use ($order, $reason, $actor, $refund): void {
            // Match the collection lock order. No consistent reads before locking the sale.
            $shift = $refund === null ? null : $this->cancellationReturns->lockPinnedShift($refund, $actor);
            $lockedOrder = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            $current = User::query()->find($actor->id);
            abort_if($current === null || $current->status !== 'active', 401);
            abort_unless($this->saleAccess->canAttemptCancellation($current, $lockedOrder), 403);

            if ($refund === null) {
                if ($this->cancellationReturns->actualAdvance($lockedOrder) !== null) {
                    throw ValidationException::withMessages(['refund' => __('Confirm and record the full return before cancelling this sale.')]);
                }
                $this->cancelLockedOrder($lockedOrder, $reason, $current);

                return;
            }

            try {
                $apply = $this->cancellationReturns->record($lockedOrder, $current, $reason, $refund, $shift);
            } catch (UniqueConstraintViolationException) {
                // A competing sale may have claimed the same global operation ID.
                throw ValidationException::withMessages(['refund' => __('This operation does not match the recorded return.')]);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['refund' => $exception->getMessage()]);
            }
            if ($apply) {
                $this->applyCancellation($lockedOrder, $reason, $current);
            }
        }, attempts: 3);
    }

    public function canExceptionallyCancelPosDraft(SalesOrder $order, User $actor): bool
    {
        $shift = $order->cashRegisterShift;

        return $this->saleAccess->canAttemptExceptionalPosCancellation($actor, $order, $shift)
            && $shift?->status === CashRegisterShiftStatus::OPEN
            && $this->isExceptionallyCancellableDraft($order);
    }

    public function exceptionallyCancelPosDraft(SalesOrder $order, string $cashierStatus, string $reason, User $actor): void
    {
        DB::transaction(function () use ($order, $cashierStatus, $reason, $actor): void {
            // Serialize with POS checkout/discard and shift closure before locking the sale.
            $shift = $order->cash_register_shift_id === null
                ? null
                : CashRegisterShift::query()->with('register')->lockForUpdate()->find($order->cash_register_shift_id);
            $lockedOrder = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            $currentActor = User::query()->find($actor->id);
            abort_if($currentActor === null || $currentActor->status !== 'active', 401);
            abort_unless($this->saleAccess->canAttemptExceptionalPosCancellation($currentActor, $lockedOrder, $shift), 403);

            if ($shift?->status !== CashRegisterShiftStatus::OPEN) {
                throw new InvalidArgumentException('The original POS shift must be open to cancel this draft.');
            }

            $this->cancelLockedOrder($lockedOrder, $reason, $currentActor, $cashierStatus);
        });
    }

    /** @param array<string, mixed> $input */
    public function recordReceipt(SalesOrder $order, CashRegisterShift $shift, User $actor, array $input, ?string $proofFingerprint = null): SalesReceipt
    {
        return $this->recordScopedReceipt($order, $shift, $actor, $input, $proofFingerprint, admin: false);
    }

    /** @param array<string, mixed> $input */
    public function recordAdminReceipt(SalesOrder $order, CashRegisterShift $shift, User $actor, array $input, ?string $proofFingerprint): SalesReceipt
    {
        return $this->recordScopedReceipt($order, $shift, $actor, $input, $proofFingerprint, admin: true);
    }

    /** @param Builder<SalesOrder> $query */
    private function applyWebSort(Builder $query, string $orderBy, string $orderDirection): void
    {
        if ($orderBy === 'items_count') {
            $query->withCount('items');
        }

        $direction = $orderDirection === 'asc' ? 'asc' : 'desc';

        match ($orderBy) {
            'id' => $query->orderBy('id', $direction),
            'customer' => $this->orderByCustomerDisplayName($query, $direction),
            'store' => $query->orderBy(Store::withTrashed()->select('name')->whereColumn('id', $query->qualifyColumn('store_id')), $direction),
            'status' => $query->orderByRaw(
                "CASE status WHEN 'draft' THEN ? WHEN 'validated' THEN ? WHEN 'fulfilled' THEN ? WHEN 'completed' THEN ? WHEN 'cancelled' THEN ? END {$direction}",
                [__('Draft'), __('Validated'), __('Fulfilled'), __('Completed'), __('Cancelled')],
            ),
            'payment_status' => $query->orderByRaw(
                "CASE payment_status WHEN 'pending' THEN ? WHEN 'partially_paid' THEN ? WHEN 'paid' THEN ? WHEN 'voided' THEN ? END {$direction}",
                [__('Pending'), __('Partially Paid'), __('Paid'), __('Voided')],
            ),
            'items_count' => $query->orderBy('items_count', $direction),
            'total' => $query->orderBy('total', $direction),
            default => $query->orderBy('created_at', $direction),
        };

        if ($orderBy !== 'id') {
            $query->orderByDesc('id');
        }
    }

    /**
     * @param  Builder<SalesOrder>  $query
     * @param  'asc'|'desc'  $direction
     * @return Builder<SalesOrder>
     */
    private function orderByCustomerDisplayName(Builder $query, string $direction): Builder
    {
        $name = $query->getModel()->getConnection()->getDriverName() === 'sqlite'
            ? "COALESCE(first_name, '') || ' ' || COALESCE(last_name, '')"
            : "CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))";
        $customerName = "SELECT COALESCE(NULLIF(TRIM({$name}), ''), tax_id_name) FROM customers WHERE customers.id = sales_orders.customer_id";

        return $query->orderByRaw("COALESCE(NULLIF(({$customerName}), ''), ?) {$direction}", [__('Walk-in')]);
    }

    /** @param array<int, array{payment_method: string, amount: int|float|string, reference?: string|null, tendered_amount?: int|float|string|null, change_amount?: int|float|string}> $payments */
    private function recordPayments(SalesOrder $order, array $payments, User $actor, ?int $confirmedPrecision): SalesOrder
    {
        return DB::transaction(function () use ($order, $payments, $actor, $confirmedPrecision): SalesOrder {
            $this->clock->lock();
            $shift = $this->saleAccess->ownReceivingShift($actor, lock: true);
            $lockedOrder = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            $currentActor = User::query()->find($actor->id);
            abort_if($currentActor === null || $currentActor->status !== 'active', 401);
            abort_unless($this->saleAccess->canCollect($currentActor, $lockedOrder), 403);
            if ($shift !== null) {
                abort_unless($this->saleAccess->canReceiveInShift($currentActor, $shift), 403);
            }
            if (! $this->hasPayableStatus($lockedOrder)) {
                throw new InvalidArgumentException('Only validated or fulfilled orders can receive payments.');
            }
            if ($shift === null || $shift->register === null) {
                throw new InvalidArgumentException('No open receiving shift was found for this cashier.');
            }
            if (array_diff(array_column($payments, 'payment_method'), SalesOrderPayment::COLLECTION_METHODS) !== []) {
                throw new InvalidArgumentException('Only cash and QR payments can be collected.');
            }
            $remaining = $this->remainingBalance($lockedOrder);
            $precision = (int) Setting::get('decimal_precision', 2, locked: true);
            $timezone = $this->clock->currentZone(locked: true);
            if ($confirmedPrecision !== null && $confirmedPrecision !== $precision) {
                throw new InvalidArgumentException(__('The collection precision changed. Refresh the payment and confirm it again.'));
            }
            foreach ($payments as $payment) {
                $received = $this->manualReceipt($payment['amount'], $precision);
                if (! $remaining->isPositive()) {
                    throw new InvalidArgumentException('Payments cannot exceed the remaining balance.');
                }
                $split = $this->money->splitCollection($remaining, $received, $precision);
                if ($split['excess']->isPositive()) {
                    throw new InvalidArgumentException('Payments cannot exceed the remaining balance.');
                }
                $effectiveAt = now()->toImmutable();
                $this->postPaymentApplication($lockedOrder, $actor, $split['applied'], [
                    'cash_register_shift_id' => $shift->id,
                    'receiving_store_id' => $shift->register->store_id,
                    'effective_at' => $effectiveAt,
                    'effective_business_date' => $effectiveAt->setTimezone($timezone)->toDateString(),
                    'payment_method' => $payment['payment_method'],
                    'received_amount' => $split['received'],
                    'monetary_precision' => $precision,
                    'settlement_rounding' => $split['settlement_rounding'],
                    'excess_amount' => $split['excess'],
                    'reference' => $payment['reference'] ?? null,
                    'tendered_amount' => $payment['tendered_amount'] ?? null,
                    'change_amount' => $payment['change_amount'] ?? 0,
                ]);
                $remaining = $split['balance'];
            }
            $this->savePaymentPosition($lockedOrder, $remaining);
            activity('sales_order')->performedOn($lockedOrder)->causedBy($actor)->log("Order {$lockedOrder->id} paid");

            return $this->loadOrder($lockedOrder);
        });
    }

    /** @param array<string, mixed> $input */
    private function recordScopedReceipt(SalesOrder $order, CashRegisterShift $shift, User $actor, array $input, ?string $proofFingerprint, bool $admin): SalesReceipt
    {
        return DB::transaction(function () use ($order, $shift, $actor, $input, $proofFingerprint, $admin): SalesReceipt {
            $this->clock->lock();
            $actor = User::query()->find($actor->id);
            abort_unless($actor !== null && $actor->status === 'active', $admin ? 401 : 403);

            $shift = CashRegisterShift::query()->with('register')->where('user_id', $actor->id)
                ->lockForUpdate()->find($shift->id) ?? abort(403);
            $register = $shift->register ?? abort(403);

            $stores = [];
            if ($admin) {
                $order = SalesOrder::query()->lockForUpdate()->find($order->id) ?? abort(403);
                abort_unless($this->saleAccess->canCollect($actor, $order), 403);
                $this->assertReceiptCollectionStatus($order);
            } else {
                // The T2 producer accepts validated synthetic sales without an Administration origin.
                abort_unless($actor->can(PermissionsEnum::SALES_VIEW->value) && $actor->can(PermissionsEnum::SALES_MANAGE->value), 403);
                $stores = $this->receiptScope->storeIds($actor);
                abort_unless(in_array($register->store_id, $stores, true), 403);
                $order = $this->receiptScope->sales($actor)->lockForUpdate()->find($order->id) ?? abort(403);
            }

            $data = $this->normalizeReceiptInput($input);
            $operation = $data['operation_id'];
            $fingerprint = $this->receiptFingerprint($order, $shift, $actor, $data, $proofFingerprint);
            $original = SalesReceipt::query()->where('operation_id', $operation)->lockForUpdate()->first();
            if ($original !== null) {
                if (! hash_equals($original->operation_fingerprint, $fingerprint)
                    || (! $admin && ! in_array($original->receiving_store_id, $stores, true))) {
                    throw new InvalidArgumentException('The receipt operation does not match the submitted collection.');
                }
                if ($admin) {
                    // A matching retry needs no new open shift, but neither ownership nor old store
                    // access grants permission to recover this operation.
                    $receivingStores = array_unique([$register->store_id, $original->receiving_store_id]);
                    abort_unless($this->saleAccess->activeStores($actor)->whereKey($receivingStores)->count() === count($receivingStores), 403);
                }

                return $original;
            }

            if ($order->hasAnnulledPosPayment()) {
                throw new InvalidArgumentException('An annulled POS payment cannot be collected again.');
            }
            if ($shift->status !== CashRegisterShiftStatus::OPEN || $shift->closed_at !== null) {
                throw new InvalidArgumentException('An eligible open receiving shift is required.');
            }
            if ($admin) {
                abort_unless($this->saleAccess->canReceiveInShift($actor, $shift), 403);
                $currentShiftId = $this->saleAccess->ownReceivingShift($actor)?->id;
            } else {
                $currentShiftId = $register->store()->where('status', 'active')->exists()
                    ? $this->shiftAccess->findOwnOpenShift($actor)?->id : null;
            }
            if ($currentShiftId !== $shift->id) {
                throw new InvalidArgumentException('An eligible open receiving shift is required.');
            }
            if (! $admin) {
                $this->assertReceiptCollectionStatus($order);
            }

            $registeredAt = now()->toImmutable();
            $today = $registeredAt->setTimezone($this->clock->currentZone(locked: true))->toDateString();
            $effectiveAt = $data['effective_at'];
            $date = $data['effective_business_date'];
            if ($shift->opened_at === null || $registeredAt->lt($shift->opened_at)) {
                throw new InvalidArgumentException('The receiving shift has not opened.');
            }
            if ($date > $today || ($effectiveAt !== null && ($effectiveAt->gt($registeredAt)
                || $date !== $this->clock->classifyDate($effectiveAt)['date']))) {
                throw new InvalidArgumentException('The effective receipt date or time is invalid.');
            }
            $cash = $data['payment_method'] === PaymentMethod::CASH;
            if ($cash) {
                if ($effectiveAt === null) {
                    $openingDate = $shift->business_date ?? ($shift->business_timezone === null
                        ? $this->clock->classifyDate($shift->opened_at)['date']
                        : $shift->opened_at->toImmutable()->setTimezone($shift->business_timezone)->toDateString());
                    $outsideShift = $date < $openingDate;
                } else {
                    $outsideShift = $effectiveAt->lt($shift->opened_at);
                }
                if ($outsideShift) {
                    throw new InvalidArgumentException('Cash must have been received within this shift.');
                }
            }

            $received = $data['received_amount'];
            $tendered = $cash ? ($data['tendered_amount'] ?? $received) : null;
            $precision = (int) Setting::get('decimal_precision', 2, locked: true);
            $this->manualReceipt($received->toString(), $precision);
            if ($tendered !== null) {
                $this->manualReceipt($tendered->toString(), $precision);
                if ($tendered->isLessThan($received)) {
                    throw new InvalidArgumentException('Cash tender must cover the amount received.');
                }
            }
            $balance = $this->remainingBalance($order);
            $split = $balance->isPositive() ? $this->money->splitCollection($balance, $received, $precision) : [
                'applied' => BigDecimal::zero(), 'settlement_rounding' => BigDecimal::zero(), 'excess' => $received, 'balance' => $balance,
            ];
            if ($cash && $split['excess']->isPositive()) {
                throw new InvalidArgumentException('Cash payments cannot exceed the amount to collect.');
            }
            if ($admin && ! $cash && $split['excess']->isPositive()) {
                throw new InvalidArgumentException(__('The QR amount cannot exceed the amount due.'));
            }

            $evidence = [
                'cash_register_shift_id' => $shift->id,
                'receiving_store_id' => $register->store_id,
                'effective_at' => $effectiveAt?->setTimezone($registeredAt->getTimezone()),
                'effective_business_date' => $date,
                'payment_method' => $data['payment_method'],
                'received_amount' => $received,
                'monetary_precision' => $precision,
                'settlement_rounding' => $split['settlement_rounding'],
                'excess_amount' => $split['excess'],
                'reference' => $data['reference'],
                'tendered_amount' => $tendered,
                'change_amount' => $tendered?->minus($received),
            ];

            return $this->persistReceipt(
                $order, $actor, $evidence, $split['applied'], $operation, $fingerprint,
                $registeredAt, $cash ? null : $registeredAt, $split['balance'],
            );
        });
    }

    /**
     * @param  array{payment_method: PaymentMethod, received_amount: BigDecimal, tendered_amount: ?BigDecimal, reference: ?string, effective_business_date: string, effective_at: ?CarbonImmutable, qr_confirmed: bool}  $data
     */
    private function receiptFingerprint(SalesOrder $order, CashRegisterShift $shift, User $actor, array $data, ?string $proofFingerprint): string
    {
        $operationData = [
            $actor->id, $order->id, $shift->id, $data['payment_method']->value,
            $data['received_amount']->strippedOfTrailingZeros()->toString(),
            $data['tendered_amount']?->strippedOfTrailingZeros()->toString(), $data['reference'],
            $data['effective_business_date'], $data['effective_at']?->toISOString(), $data['qr_confirmed'],
        ];
        if ($proofFingerprint !== null) {
            $operationData[] = $proofFingerprint;
        }

        return hash('sha256', json_encode($operationData, JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $evidence */
    private function persistReceipt(SalesOrder $order, User $actor, array $evidence, BigDecimal $applied, string $operation, string $fingerprint, CarbonImmutable $registeredAt, ?CarbonImmutable $confirmedAt, ?BigDecimal $balanceAfter = null): SalesReceipt
    {
        $payment = null;
        if ($applied->isPositive()) {
            $payment = $this->postPaymentApplication($order, $actor, $applied, array_replace($evidence, [
                'change_amount' => $evidence['change_amount'] ?? 0,
            ]));
            if ($balanceAfter !== null) {
                $this->savePaymentPosition($order, $balanceAfter);
            }
        }

        return SalesReceipt::create($evidence + [
            'operation_id' => $operation,
            'operation_fingerprint' => $fingerprint,
            'sales_order_id' => $order->id,
            'sales_order_payment_id' => $payment?->id,
            'user_id' => $actor->id,
            'registered_at' => $registeredAt,
            'confirmed_at' => $confirmedAt,
        ]);
    }

    private function assertReceiptCollectionStatus(SalesOrder $order): void
    {
        if (! in_array($order->status, [SalesOrderStatus::VALIDATED, SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED], true)) {
            throw new InvalidArgumentException('This sale cannot receive collections.');
        }
    }

    private function hasPayableStatus(SalesOrder $order): bool
    {
        return ! $order->hasAnnulledPosPayment() && (in_array($order->status, [SalesOrderStatus::VALIDATED, SalesOrderStatus::FULFILLED], true)
            || ($order->status === SalesOrderStatus::COMPLETED && $order->outgoingReceiptReassignments()->exists()));
    }

    private function isUnpaidAndUndelivered(SalesOrder $order): bool
    {
        return $order->payment_status === SalesOrderPaymentStatus::PENDING
            && $order->fulfilled_at === null
            && ! $order->payments()->exists()
            && ! $order->receipts()->exists()
            && ! $order->outgoingReceiptReassignments()->exists();
    }

    private function isDiscardableClosingDraft(SalesOrder $order, CashRegisterShift $shift, User $actor): bool
    {
        return ($shift->user_id === $actor->id
                ? $this->saleAccess->canResumePos($actor, $order, $shift)
                : $this->saleAccess->canAttemptExceptionalPosCancellation($actor, $order, $shift)
                    && $this->saleAccess->canView($actor, $order))
            && $this->isExceptionallyCancellableDraft($order);
    }

    private function isExceptionallyCancellableDraft(SalesOrder $order): bool
    {
        return $order->status === SalesOrderStatus::DRAFT
            && $order->fulfilled_by === null
            && $order->completed_at === null
            && $order->paid_at === null
            && $this->isUnpaidAndUndelivered($order)
            && ! $order->incomingReceiptReassignments()->exists()
            && ! $order->items()->whereHas('stockAllocations')->exists();
    }

    private function cancelLockedOrder(SalesOrder $lockedOrder, string $reason, User $actor, ?string $cashierStatus = null): void
    {
        if ($cashierStatus !== null) {
            if (! $this->isExceptionallyCancellableDraft($lockedOrder)) {
                throw new InvalidArgumentException('Only unpaid and undelivered POS drafts can be exceptionally cancelled.');
            }
        } elseif (! in_array($lockedOrder->status, [SalesOrderStatus::DRAFT, SalesOrderStatus::VALIDATED], true)
            || ! $this->isUnpaidAndUndelivered($lockedOrder)) {
            throw new InvalidArgumentException('Only unpaid draft or validated orders can be cancelled.');
        }

        $this->applyCancellation($lockedOrder, $reason, $actor, $cashierStatus);
    }

    private function applyCancellation(SalesOrder $lockedOrder, string $reason, User $actor, ?string $cashierStatus = null): void
    {
        $previousStatus = $lockedOrder->status->value;
        $lockedOrder->update([
            'status' => SalesOrderStatus::CANCELLED,
            'payment_status' => SalesOrderPaymentStatus::VOIDED,
            'cancelled_at' => now(),
            'cancellation_reason' => $reason,
            'cancelled_by' => $actor->id,
            ...($cashierStatus === null ? [] : ['cancellation_cashier_status' => $cashierStatus]),
        ]);

        activity('sales_order')
            ->performedOn($lockedOrder)
            ->causedBy($actor)
            ->withProperties(['from' => $previousStatus, 'to' => 'cancelled', 'reason' => $reason])
            ->log("Order {$lockedOrder->id} cancelled: {$reason}");
    }

    private function validateLockedDraft(SalesOrder $order, User $actor): void
    {
        if ($order->status !== SalesOrderStatus::DRAFT) {
            throw new InvalidArgumentException('Only draft orders can be validated.');
        }
        $this->requirePositiveTotal($order);
        $this->planFulfillmentAllocations($order);

        $order->update(['status' => SalesOrderStatus::VALIDATED, 'validated_at' => now()]);
        activity('sales_order')->performedOn($order)->causedBy($actor)->log("Order {$order->id} validated");
    }

    /** @param array<string, mixed> $data */
    private function createDraft(array $data, User $actor, SalesOrderOrigin $origin): SalesOrder
    {
        return DB::transaction(function () use ($data, $actor, $origin): SalesOrder {
            $items = $data['items'] ?? [];
            $discountType = $data['discount_type'] ?? DiscountType::FLAT->value;
            $discountValue = SalesOrderTotalsService::inputAmount($data['discount_value'] ?? 0, SalesOrderTotalsService::MAX_DISCOUNT_VALUE);
            // Setting::get() casts tax_rate to float for legacy consumers.
            $taxRate = (string) (Setting::query()->where('key', 'tax_rate')->value('value') ?? '0');
            $precision = (int) Setting::get('decimal_precision', 2);
            $this->assertFixedDiscountPrecision($items, $discountType, $discountValue, $precision);
            $totals = $this->totalsService->calculate($items, $discountType, $discountValue, $taxRate, $precision);

            $order = new SalesOrder([
                'customer_id' => $this->resolveDraftCustomerId($data['customer_id'] ?? null),
                'user_id' => $actor->id,
                'store_id' => $data['store_id'],
                'cash_register_shift_id' => $data['cash_register_shift_id'] ?? null,
                'status' => SalesOrderStatus::DRAFT,
                'payment_status' => SalesOrderPaymentStatus::PENDING,
                'monetary_precision' => $precision,
                'tax_rate_snapshot' => $taxRate,
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'sub_total' => $totals['sub_total'],
                'discount' => $totals['discount'],
                'tax_amount' => $totals['tax_amount'],
                'total' => $totals['total'],
                'notes' => $data['notes'] ?? null,
            ]);
            $order->origin = $origin;
            $order->save();

            $this->createOrderItems($order, $items, $totals['line_totals']);

            activity('sales_order')
                ->performedOn($order)
                ->causedBy($actor)
                ->withProperties(['status' => SalesOrderStatus::DRAFT->value])
                ->log("Order {$order->id} created as draft");

            return $order->load(['customer', 'user', 'store', 'cashRegisterShift', 'items.productVariant.product.brand', 'items.saleUnit', 'payments']);
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{operation_id: string, payment_method: PaymentMethod, received_amount: BigDecimal, tendered_amount: ?BigDecimal, reference: ?string, effective_business_date: string, effective_at: ?CarbonImmutable, qr_confirmed: bool}
     */
    private function normalizeReceiptInput(array $input): array
    {
        $operation = $input['operation_id'] ?? null;
        $method = $input['payment_method'] ?? null;
        $received = $input['received_amount'] ?? null;
        $tendered = $input['tendered_amount'] ?? null;
        $reference = $input['reference'] ?? null;
        $date = $input['effective_business_date'] ?? null;
        $confirmed = $input['qr_confirmed'] ?? false;
        if (array_diff(array_keys($input), [
            'operation_id', 'payment_method', 'received_amount', 'tendered_amount', 'reference',
            'effective_business_date', 'effective_at', 'qr_confirmed',
        ]) !== [] || ! is_string($operation) || ! Str::isUuid($operation)) {
            throw new InvalidArgumentException('Invalid receipt operation or fields.');
        }
        if (! in_array($method, [PaymentMethod::CASH->value, PaymentMethod::QR->value], true)) {
            throw new InvalidArgumentException('Only cash and QR receipts can be recorded.');
        }
        $method = PaymentMethod::from($method);
        if ($method === PaymentMethod::QR ? ($confirmed !== true || $tendered !== null) : $confirmed !== false) {
            throw new InvalidArgumentException('QR receipts require explicit confirmation and cannot include cash tender.');
        }
        if ($reference !== null && (! is_string($reference) || ! mb_check_encoding($reference, 'UTF-8') || mb_strlen($reference) > 255)) {
            throw new InvalidArgumentException('Invalid receipt reference.');
        }
        if (! is_string($date) || ! $this->isReceiptBusinessDate($date)) {
            throw new InvalidArgumentException('A valid effective business date is required.');
        }

        return [
            'operation_id' => Str::lower($operation),
            'payment_method' => $method,
            'received_amount' => $this->exactReceiptInputAmount($received),
            'tendered_amount' => $tendered === null ? null : $this->exactReceiptInputAmount($tendered),
            'reference' => $reference,
            'effective_business_date' => $date,
            'effective_at' => $this->parseReceiptTime($input['effective_at'] ?? null),
            'qr_confirmed' => $confirmed,
        ];
    }

    private function exactReceiptInputAmount(mixed $value): BigDecimal
    {
        if (! is_string($value) || preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,6})?\z/', $value) !== 1) {
            throw new InvalidArgumentException('Receipt amounts must be exact decimal strings.');
        }

        return SalesOrderTotalsService::inputAmount($value);
    }

    private function isReceiptBusinessDate(string $date): bool
    {
        return preg_match('/\A([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})\z/', $date, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private function parseReceiptTime(mixed $time): ?CarbonImmutable
    {
        if ($time === null) {
            return null;
        }
        if (! is_string($time) || preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2})T(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](?:\.[0-9]{1,6})?(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/', $time, $parts) !== 1
            || ! $this->isReceiptBusinessDate($parts[1]) || str_ends_with($time, '-00:00')) {
            throw new InvalidArgumentException('An effective time must be a valid timestamp with a known offset.');
        }
        $instant = CarbonImmutable::parse($time)->utc();
        if (! $this->isReceiptBusinessDate($instant->toDateString())) {
            throw new InvalidArgumentException('The effective time is outside the supported date range.');
        }

        return $instant;
    }

    /** @param array<string, mixed> $evidence */
    private function postPaymentApplication(SalesOrder $order, User $actor, BigDecimal $amount, array $evidence): SalesOrderPayment
    {
        $payment = SalesOrderPayment::create([
            'sales_order_id' => $order->id,
            'user_id' => $actor->id,
            'amount' => $amount,
        ] + $evidence);
        if (in_array($order->status, [SalesOrderStatus::FULFILLED, SalesOrderStatus::COMPLETED], true)) {
            CustomerReceivableEntry::create([
                'customer_id' => $order->customer_id,
                'sales_order_id' => $order->id,
                'sales_order_payment_id' => $payment->id,
                'user_id' => $actor->id,
                'type' => 'payment',
                'amount' => $amount,
            ]);
        }

        return $payment;
    }

    private function savePaymentPosition(SalesOrder $order, BigDecimal $remaining): void
    {
        $updates = ['payment_status' => $remaining->isZero() ? SalesOrderPaymentStatus::PAID : SalesOrderPaymentStatus::PARTIALLY_PAID];
        if ($remaining->isZero()) {
            $updates['paid_at'] = now();
            if ($order->status === SalesOrderStatus::FULFILLED) {
                $updates += ['status' => SalesOrderStatus::COMPLETED, 'completed_at' => now()];
            }
        }
        $order->update($updates);
    }

    /** @param array<string, mixed> $data */
    private function updateLockedDraft(SalesOrder $lockedOrder, array $data, User $actor, bool $pos = false): void
    {
        if ($lockedOrder->status !== SalesOrderStatus::DRAFT) {
            throw new InvalidArgumentException('Only draft orders can be updated.');
        }

        $savedItems = $lockedOrder->items;
        $savedLines = $savedItems->toArray();
        $items = $data['items'] ?? $savedLines;
        $matchedItems = $this->matchSavedItems($items, $savedItems);
        foreach ($items as $key => &$item) {
            $item['line_discount'] ??= $matchedItems[$key]->line_discount ?? 0;
            if ($pos && isset($matchedItems[$key])) {
                $item['unit_price'] ??= $matchedItems[$key]->unit_price;
            }
        }
        unset($item);
        if ($pos) {
            $items = $this->normalizePosItems($items);
        }

        $discountType = $data['discount_type'] ?? $lockedOrder->discount_type->value;
        $discountValue = SalesOrderTotalsService::inputAmount($data['discount_value'] ?? $lockedOrder->discount_value, SalesOrderTotalsService::MAX_DISCOUNT_VALUE);
        $commercialChange = $discountType !== $lockedOrder->discount_type->value
            || ! $discountValue->isEqualTo($lockedOrder->discount_value ?? 0)
            || $this->commercialLines($items) !== $this->commercialLines($savedLines);

        $changes = ['notes' => $data['notes'] ?? $lockedOrder->notes];
        if ($commercialChange) {
            $precision = (int) Setting::get('decimal_precision', 2);
            $this->assertFixedDiscountPrecision($items, $discountType, $discountValue, $precision, $lockedOrder, $matchedItems);
            $taxRate = $lockedOrder->tax_rate_snapshot ?? throw new InvalidArgumentException(__('This order cannot be recalculated because its original tax rate is unknown.'));
            $totals = $this->totalsService->calculate($items, $discountType, $discountValue, $taxRate, $precision);
            $this->assertCollectedFloor($lockedOrder, $totals['total']);

            $changes += [
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'monetary_precision' => $precision,
                'sub_total' => $totals['sub_total'],
                'discount' => $totals['discount'],
                'tax_amount' => $totals['tax_amount'],
                'total' => $totals['total'],
            ];
        }
        if (array_key_exists('customer_id', $data)) {
            $changes['customer_id'] = $this->resolveDraftCustomerId($data['customer_id'], $lockedOrder->customer_id);
        }
        $lockedOrder->update($changes);
        if (isset($totals)) {
            $lockedOrder->items()->delete();
            $this->createOrderItems($lockedOrder, $items, $totals['line_totals'], $matchedItems);
        }

        activity('sales_order')
            ->performedOn($lockedOrder)
            ->causedBy($actor)
            ->log("Order {$lockedOrder->id} updated");
    }

    private function resolveDraftCustomerId(mixed $requestedId, ?int $savedId = null): ?int
    {
        if ($requestedId === null) {
            return null;
        }

        $customerId = filter_var($requestedId, FILTER_VALIDATE_INT);
        if ($customerId === false) {
            throw new InvalidArgumentException(__('The selected customer is no longer available.'));
        }
        if ($customerId === $savedId) {
            return $customerId;
        }

        // A new link locks the customer after any shift and order locks, serializing with archive/restore.
        $customer = Customer::withTrashed()->lockForUpdate()->find($customerId);
        if ($customer === null || $customer->trashed()) {
            throw new InvalidArgumentException(__('The selected customer is no longer available.'));
        }

        return $customerId;
    }

    private function lineKey(int $variantId, ?int $unitId): string
    {
        return $variantId . ':' . ($unitId ?? 'base');
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return list<string>
     */
    private function commercialLines(array $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            $lines[] = implode(':', [
                $this->lineKey((int) $item['product_variant_id'], isset($item['sale_unit_id']) ? (int) $item['sale_unit_id'] : null),
                (int) $item['quantity'],
                SalesOrderTotalsService::inputAmount($item['unit_price'])->strippedOfTrailingZeros()->toString(),
                SalesOrderTotalsService::inputAmount($item['line_discount'] ?? 0)->strippedOfTrailingZeros()->toString(),
            ]);
        }
        sort($lines, SORT_STRING);

        return $lines;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  Collection<int, SalesOrderItem>  $savedItems
     * @return array<int, SalesOrderItem>
     */
    private function matchSavedItems(array $items, Collection $savedItems): array
    {
        $remaining = [];
        foreach ($savedItems->sortBy('id') as $saved) {
            $remaining[$this->lineKey($saved->product_variant_id, $saved->sale_unit_id)][$saved->id] = $saved;
        }

        $identities = [];
        $compatible = [];
        $sameAmounts = [];
        foreach ($items as $key => $item) {
            $identity = $identities[$key] = $this->lineKey((int) $item['product_variant_id'], isset($item['sale_unit_id']) ? (int) $item['sale_unit_id'] : null);
            $price = isset($item['unit_price']) ? SalesOrderTotalsService::inputAmount($item['unit_price']) : null;
            $discount = isset($item['line_discount']) ? SalesOrderTotalsService::inputAmount($item['line_discount']) : null;
            foreach ($remaining[$identity] ?? [] as $saved) {
                if (($price !== null && ! $price->isEqualTo($saved->unit_price ?? 0))
                    || ($discount !== null && ! $discount->isEqualTo($saved->line_discount ?? 0))) {
                    continue;
                }
                if ($saved->quantity === (int) $item['quantity']) {
                    $compatible[$key][] = $saved->id;
                } elseif ($price !== null || $discount !== null) {
                    $sameAmounts[$key][$saved->id] = true;
                }
            }
        }

        uasort($compatible, static fn (array $left, array $right): int => count($left) <=> count($right));
        $owners = [];
        foreach (array_keys($compatible) as $key) {
            $visited = [];
            $this->assignCompatibleItem($key, $compatible, $owners, $visited);
        }

        $matches = [];
        foreach ($owners as $savedId => $key) {
            $identity = $identities[$key];
            $matches[$key] = $remaining[$identity][$savedId];
            unset($remaining[$identity][$savedId]);
        }

        // A quantity edit should not move a historical discount to another price.
        foreach (['amounts', 'quantity', 'variant'] as $pass) {
            foreach ($items as $key => $item) {
                if (isset($matches[$key])) {
                    continue;
                }
                $identity = $identities[$key];
                foreach ($remaining[$identity] ?? [] as $saved) {
                    if ($pass === 'amounts' && ! isset($sameAmounts[$key][$saved->id])) {
                        continue;
                    }
                    if ($pass === 'quantity' && $saved->quantity !== (int) $item['quantity']) {
                        continue;
                    }

                    $matches[$key] = $saved;
                    unset($remaining[$identity][$saved->id]);
                    break;
                }
            }
        }

        return $matches;
    }

    /**
     * @param  array<array-key, list<int>>  $compatible
     * @param  array<int, array-key>  $owners
     * @param  array<int, true>  $visited
     */
    private function assignCompatibleItem(int|string $key, array $compatible, array &$owners, array &$visited): bool
    {
        foreach ($compatible[$key] as $savedId) {
            if (! isset($owners[$savedId])) {
                $owners[$savedId] = $key;

                return true;
            }
        }

        // If all candidates are occupied, try moving an earlier row along a compatible path.
        foreach ($compatible[$key] as $savedId) {
            if (isset($visited[$savedId])) {
                continue;
            }
            $visited[$savedId] = true;
            if ($this->assignCompatibleItem($owners[$savedId], $compatible, $owners, $visited)) {
                $owners[$savedId] = $key;

                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, SalesOrderItem>  $matchedItems
     */
    private function assertFixedDiscountPrecision(array $items, string $discountType, BigDecimal $discountValue, int $precision, ?SalesOrder $savedOrder = null, array $matchedItems = []): void
    {
        $message = __('A fixed discount must fit the current monetary precision (:precision decimal places).', ['precision' => $precision]);
        $errors = [];
        $savedFlatDiscount = $savedOrder?->discount_type === DiscountType::FLAT ? $savedOrder->discount_value : null;
        if ($discountType === DiscountType::FLAT->value
            && $discountValue->strippedOfTrailingZeros()->getScale() > $precision
            && ($savedFlatDiscount === null || ! $discountValue->isEqualTo($savedFlatDiscount))) {
            $errors['discount_value'] = $message;
        }

        foreach ($items as $index => $item) {
            $amount = SalesOrderTotalsService::inputAmount($item['line_discount'] ?? 0)->strippedOfTrailingZeros();
            $savedAmount = $matchedItems[$index]->line_discount ?? null;
            if ($amount->getScale() > $precision && ($savedAmount === null || ! $amount->isEqualTo($savedAmount))) {
                $errors["items.{$index}.line_discount"] = $message;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function assertCollectedFloor(SalesOrder $order, BigDecimal $total): void
    {
        if ($total->isLessThan($order->exactAppliedAmount())) {
            throw new InvalidArgumentException(__('The corrected total cannot be lower than the amount already collected.'));
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, BigDecimal>  $lineTotals
     * @param  array<int, SalesOrderItem>  $matchedItems
     */
    private function createOrderItems(SalesOrder $order, array $items, array $lineTotals, array $matchedItems = []): void
    {
        foreach ($items as $key => $item) {
            SalesOrderItem::create([
                'sales_order_id' => $order->id,
                'product_variant_id' => $item['product_variant_id'],
                'sale_unit_id' => $item['sale_unit_id'] ?? null,
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'line_discount' => $item['line_discount'] ?? 0,
                'conversion_factor' => $matchedItems[$key]->conversion_factor ?? $this->conversionFactorFor($item),
                'line_total' => $lineTotals[$key],
            ]);
        }
    }

    /** @param array<int, mixed> $allocations */
    private function fulfillUsingPreview(SalesOrder $order, array $allocations, User $actor, bool $pos = false): SalesOrder
    {
        return DB::transaction(function () use ($order, $allocations, $actor, $pos): SalesOrder {
            $this->clock->lock();
            $today = $this->clock->localNow(locked: true)->toDateString();
            $lockedOrder = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($pos) {
                if ($lockedOrder->payment_status !== SalesOrderPaymentStatus::PAID) {
                    throw new InvalidArgumentException('POS orders must be paid before handover.');
                }
            } else {
                abort_unless($this->saleAccess->canManage($actor, $lockedOrder), 403);
            }
            if ($lockedOrder->status !== SalesOrderStatus::VALIDATED) {
                throw new InvalidArgumentException('Only validated orders can be fulfilled.');
            }
            $this->requirePaidOrNamedCustomer($lockedOrder);
            $this->requirePositiveTotal($lockedOrder);
            $lockedOrder->load('items');

            $items = $lockedOrder->items->keyBy('id');
            $quantitiesByItem = [];
            $quantitiesByBatch = [];
            foreach ($allocations as $allocation) {
                if (! is_array($allocation)
                    || ! isset($allocation['sales_order_item_id'], $allocation['batch_id'], $allocation['quantity'])
                    || ! is_int($allocation['sales_order_item_id'])
                    || ! is_int($allocation['batch_id'])
                    || ! is_int($allocation['quantity'])
                    || $allocation['quantity'] <= 0) {
                    throw new InvalidArgumentException('The handover list is no longer available. Generate a new list.');
                }

                $item = $items->get($allocation['sales_order_item_id']);
                if ($item === null) {
                    throw new InvalidArgumentException('The handover list is no longer available. Generate a new list.');
                }

                $quantitiesByItem[$item->id] = ($quantitiesByItem[$item->id] ?? 0) + $allocation['quantity'];
                $quantitiesByBatch[$allocation['batch_id']] = ($quantitiesByBatch[$allocation['batch_id']] ?? 0) + $allocation['quantity'];
            }

            foreach ($lockedOrder->items as $item) {
                $requiredQuantity = $item->quantity * $item->conversion_factor;
                if (($quantitiesByItem[$item->id] ?? 0) !== $requiredQuantity) {
                    throw new InvalidArgumentException('The handover list is no longer available. Generate a new list.');
                }
            }

            $batches = Batch::query()
                ->whereIn('id', array_keys($quantitiesByBatch))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($allocations as $allocation) {
                $item = $items->get($allocation['sales_order_item_id']);
                $batch = $batches->get($allocation['batch_id']);
                if ($item === null
                    || $batch === null
                    || $batch->product_variant_id !== $item->product_variant_id
                    || $batch->store_id !== $lockedOrder->store_id
                    || $batch->status !== 'active'
                    || $batch->isExpiredOn($today)) {
                    throw new InvalidArgumentException('The handover list is no longer available. Generate a new list.');
                }
            }

            foreach ($quantitiesByBatch as $batchId => $quantity) {
                $batch = $batches->get($batchId);
                if ($batch === null || $batch->remaining_quantity < $quantity) {
                    throw new InvalidArgumentException('The handover list is no longer available. Generate a new list.');
                }
            }

            SalesOrderStockAllocation::query()
                ->whereIn('sales_order_item_id', $lockedOrder->items->pluck('id'))
                ->delete();

            foreach ($allocations as $allocation) {
                $item = $items->get($allocation['sales_order_item_id']);
                $item?->stockAllocations()->create([
                    'batch_id' => $allocation['batch_id'],
                    'quantity' => $allocation['quantity'],
                    'unit_cost' => $batches->get($allocation['batch_id'])?->unit_cost,
                ]);
            }

            $this->inventoryCostService->snapshotLineRevenue($lockedOrder);

            foreach ($quantitiesByBatch as $batchId => $quantity) {
                $batch = $batches->get($batchId);
                $batch?->decrement('remaining_quantity', $quantity);
                $batch?->increment('sold_quantity', $quantity);
                $batch?->refresh();
                if ($batch?->remaining_quantity === 0) {
                    $batch->update(['status' => 'closed']);
                }
            }

            foreach ($lockedOrder->items->pluck('product_variant_id')->unique() as $variantId) {
                ProductVariant::query()->whereKey($variantId)->firstOrFail()->recalculateStock();
            }

            $updates = ['fulfilled_by' => $actor->id, 'fulfilled_at' => now()];
            if ($lockedOrder->payment_status === SalesOrderPaymentStatus::PAID) {
                $updates += ['status' => SalesOrderStatus::COMPLETED, 'completed_at' => now()];
            } else {
                $updates['status'] = SalesOrderStatus::FULFILLED;
                CustomerReceivableEntry::create([
                    'customer_id' => $lockedOrder->customer_id,
                    'sales_order_id' => $lockedOrder->id,
                    'user_id' => $actor->id,
                    'type' => 'charge',
                    'amount' => $this->remainingBalance($lockedOrder),
                ]);
            }
            $lockedOrder->update($updates);
            activity('sales_order')->performedOn($lockedOrder)->causedBy($actor)->log("Order {$lockedOrder->id} fulfilled");

            return $this->loadOrder($lockedOrder);
        });
    }

    /**
     * @param  list<HandoverAllocation>  $allocations
     * @return HandoverPreview
     */
    private function storeHandoverPreview(
        SalesOrder $order,
        User $actor,
        array $allocations,
        int $ttlMinutes,
        ?int $shiftId = null,
        string $context = 'sales_order',
    ): array {
        $token = (string) Str::uuid();
        Cache::put($this->handoverPreviewCacheKey($token), [
            'order_id' => $order->id,
            'actor_id' => $actor->id,
            'shift_id' => $shiftId,
            'context' => $context,
            'collection_precision' => $context === 'pos' ? (int) Setting::get('decimal_precision', 2) : null,
            'order_fingerprint' => $this->orderFingerprint($order),
            'allocations' => array_map(
                fn (array $allocation): array => [
                    'sales_order_item_id' => $allocation['sales_order_item_id'],
                    'batch_id' => $allocation['batch_id'],
                    'quantity' => $allocation['quantity'],
                ],
                $allocations,
            ),
        ], now()->addMinutes($ttlMinutes));

        return ['token' => $token, 'allocations' => $allocations];
    }

    /** @return list<HandoverAllocation> */
    private function planFulfillmentAllocations(SalesOrder $order): array
    {
        $order->loadMissing(['items.productVariant.product.brand', 'items.productVariant.product.measurementUnit']);
        $variantIds = $order->items->pluck('product_variant_id')->unique();
        $locations = VariantStoreLocation::query()->where('store_id', $order->store_id)
            ->whereIn('product_variant_id', $variantIds)->pluck('location_code', 'product_variant_id');
        $batchesByVariant = Batch::query()
            ->whereIn('product_variant_id', $variantIds)
            ->fulfillableAt($order->store_id)
            ->fefo()
            ->get()
            ->groupBy('product_variant_id');
        $virtualRemaining = [];
        $allocations = [];

        foreach ($order->items as $item) {
            $remainingQuantity = (int) ($item->quantity * $item->conversion_factor);
            $batches = $batchesByVariant->get($item->product_variant_id, collect());

            foreach ($batches as $batch) {
                if ($remainingQuantity === 0) {
                    break;
                }

                $availableQuantity = $virtualRemaining[$batch->id] ?? (int) $batch->remaining_quantity;
                if ($availableQuantity === 0) {
                    continue;
                }

                $quantity = min($remainingQuantity, $availableQuantity);
                $productVariant = $item->productVariant;
                $product = $productVariant?->product;
                if ($product === null) {
                    throw new InvalidArgumentException('The handover list is no longer available. Generate a new list.');
                }

                $measurementUnit = $product->getRelation('measurementUnit');
                $allocations[] = [
                    'sales_order_item_id' => $item->id,
                    'batch_id' => $batch->id,
                    'quantity' => $quantity,
                    'product' => $product->name,
                    'variant' => $productVariant->name ?? $productVariant->identifier ?? '---',
                    'brand' => $product->brand?->name,
                    'base_unit' => $measurementUnit instanceof MeasurementUnit ? $measurementUnit->name : 'Unit',
                    'batch_identifier' => $batch->batch_identifier ?? "#{$batch->id}",
                    'expiry_date' => $batch->expiry_date?->toDateString(),
                    'location_code' => $locations->get($item->product_variant_id),
                ];
                $remainingQuantity -= $quantity;
                $virtualRemaining[$batch->id] = $availableQuantity - $quantity;
            }

            if ($remainingQuantity > 0) {
                throw new InvalidArgumentException('Insufficient available stock to generate the handover list.');
            }
        }

        return $allocations;
    }

    private function handoverPreviewCacheKey(string $token): string
    {
        return "sales-order-handover-preview:{$token}";
    }

    private function handoverPreviewLockKey(string $token): string
    {
        return "sales-order-handover-preview-lock:{$token}";
    }

    /** @return array{order_id: int, actor_id: int, allocations: array<int, mixed>, shift_id?: int|null, context?: string, collection_precision?: int|null, order_fingerprint?: string} */
    private function handoverPreview(string $token, SalesOrder $order, User $actor): array
    {
        $preview = Cache::get($this->handoverPreviewCacheKey($token));
        if (! is_array($preview)
            || ($preview['order_id'] ?? null) !== $order->id
            || ($preview['actor_id'] ?? null) !== $actor->id
            || ! isset($preview['allocations'])
            || ! is_array($preview['allocations'])) {
            throw new InvalidArgumentException('The handover list is no longer available. Generate a new list.');
        }

        return $preview;
    }

    private function orderFingerprint(SalesOrder $order): string
    {
        $order->loadMissing('items');
        $items = $order->items
            ->sortBy('id')
            ->map(fn (SalesOrderItem $item): array => [
                'id' => $item->id,
                'product_variant_id' => $item->product_variant_id,
                'sale_unit_id' => $item->sale_unit_id,
                'quantity' => $item->quantity,
                'conversion_factor' => $item->conversion_factor,
            ])
            ->values()
            ->all();

        return hash('sha256', json_encode([
            'order_id' => $order->id,
            'actor_id' => $order->user_id,
            'customer_id' => $order->customer_id,
            'store_id' => $order->store_id,
            'shift_id' => $order->cash_register_shift_id,
            'items' => $items,
        ], JSON_THROW_ON_ERROR));
    }

    private function requirePositiveTotal(SalesOrder $order): BigDecimal
    {
        $total = BigDecimal::of($order->total ?? 0);
        if (! $total->isPositive()) {
            throw new InvalidArgumentException(__('Total must be greater than zero'));
        }

        return $total;
    }

    private function requirePaidOrNamedCustomer(SalesOrder $order): void
    {
        if ($order->customer_id === null && $order->payment_status !== SalesOrderPaymentStatus::PAID) {
            throw new InvalidArgumentException('Walk-in orders must be paid before handover.');
        }
    }

    private function remainingBalance(SalesOrder $order): BigDecimal
    {
        return BigDecimal::max(0, BigDecimal::of($order->total ?? 0)->minus($order->exactAppliedAmount()));
    }

    private function manualReceipt(mixed $value, int $precision): BigDecimal
    {
        $amount = SalesOrderTotalsService::inputAmount($value);
        if (! $amount->isPositive() || $amount->strippedOfTrailingZeros()->getScale() > $precision) {
            throw new InvalidArgumentException(__('The payment must be positive and fit the current monetary precision.'));
        }

        return $amount;
    }

    private function loadOrder(SalesOrder $order): SalesOrder
    {
        return $order->fresh(['customer', 'user', 'store', 'cashRegisterShift', 'fulfiller', 'items.productVariant.product.brand', 'items.saleUnit', 'items.stockAllocations.batch', 'payments.user', 'payments.cashRegisterShift', 'receivableEntries']) ?? $order;
    }

    private function loadPosOrder(SalesOrder $order): SalesOrder
    {
        return $order->fresh([
            'customer',
            'user',
            'store',
            'cashRegisterShift.register',
            'fulfiller',
            'items.productVariant.product.brand',
            'items.productVariant.product.measurementUnit',
            'items.productVariant.values',
            'items.productVariant.activeSaleUnits',
            'items.productVariant.storeLocations' => fn (HasMany $query): HasMany => $query->where('store_id', $order->store_id),
            'items.productVariant.batches' => fn (HasMany $query): HasMany => $query
                ->whereIn('batches.id', Batch::query()->select('id')->fulfillableAt($order->store_id))
                ->orderByRaw('expiry_date IS NULL')
                ->orderBy('expiry_date')
                ->orderBy('created_at'),
            'items.saleUnit',
            'items.stockAllocations.batch',
            'payments.user',
            'payments.cashRegisterShift',
        ]) ?? $order;
    }

    /** @return Builder<SalesOrder> */
    private function ownPosDrafts(CashRegisterShift $shift, User $actor): Builder
    {
        return SalesOrder::query()
            ->where('user_id', $actor->id)
            ->where('store_id', $shift->register?->store_id)
            ->where('cash_register_shift_id', $shift->id)
            ->where('origin', SalesOrderOrigin::POS)
            ->where('status', SalesOrderStatus::DRAFT)
            ->where('payment_status', SalesOrderPaymentStatus::PENDING)
            ->whereNull('fulfilled_at')
            ->whereDoesntHave('payments')
            ->whereDoesntHave('outgoingReceiptReassignments');
    }

    /** @return Builder<SalesOrder> */
    private function posVisibleOrdersQuery(User $actor, ?CashRegisterShift $shift): Builder
    {
        $storeId = $shift?->register?->store_id;
        if ($storeId !== null && $this->saleAccess->activeStores($actor, pos: true)->whereKey($storeId)->exists()) {
            return SalesOrder::query()
                ->where('store_id', $storeId)
                ->where(function (Builder $query) use ($actor): void {
                    $query->where('user_id', $actor->id);
                    if ($actor->can(PermissionsEnum::SALES_VIEW_ALL->value)) {
                        $query->orWhere('status', SalesOrderStatus::DRAFT);
                    }
                });
        }

        return SalesOrder::query()
            ->where('user_id', $actor->id)
            ->whereIn('store_id', $actor->stores()->withTrashed()->select('stores.id'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function preparePosDraftData(array $data, CashRegisterShift $shift): array
    {
        $register = $shift->register;
        if ($register === null) {
            throw new InvalidArgumentException('The current shift has no cash register.');
        }

        return [
            'customer_id' => $data['customer_id'] ?? null,
            'store_id' => $register->store_id,
            'cash_register_shift_id' => $shift->id,
            'discount_type' => $data['discount_type'],
            'discount_value' => $data['discount_value'],
            'items' => $data['items'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array{product_variant_id: int, sale_unit_id: int|null, quantity: int, unit_price: mixed, line_discount?: mixed}>
     */
    private function normalizePosItems(array $items): array
    {
        $variantIds = collect($items)->pluck('product_variant_id')->map(fn ($id): int => (int) $id)->unique();
        $variants = ProductVariant::query()
            ->with('activeSaleUnits')
            ->whereKey($variantIds)
            ->where('status', 'active')
            ->whereHas('product', fn ($query) => $query->where('status', 'active'))
            ->get()
            ->keyBy('id');

        return array_map(function (array $item) use ($variants): array {
            $variantId = (int) $item['product_variant_id'];
            $variant = $variants->get($variantId);
            if (! $variant instanceof ProductVariant) {
                throw new InvalidArgumentException('A selected product is no longer available for sale.');
            }

            $saleUnitId = isset($item['sale_unit_id']) ? (int) $item['sale_unit_id'] : null;
            $unitPrice = $variant->price;
            if ($saleUnitId !== null) {
                $saleUnit = $variant->activeSaleUnits->firstWhere('id', $saleUnitId);
                if (! $saleUnit instanceof ProductVariantUnit) {
                    throw new InvalidArgumentException('A selected sale unit is no longer available.');
                }
                $unitPrice = $saleUnit->price;
            }

            $normalized = [
                'product_variant_id' => $variantId,
                'sale_unit_id' => $saleUnitId,
                'quantity' => (int) $item['quantity'],
                'unit_price' => $item['unit_price'] ?? $unitPrice,
            ];
            if (array_key_exists('line_discount', $item)) {
                $normalized['line_discount'] = $item['line_discount'];
            }

            return $normalized;
        }, $items);
    }

    private function requiredPosShift(User $actor, bool $lock = false): CashRegisterShift
    {
        abort_unless($actor->can(PermissionsEnum::POS_ACCESS->value), 403);
        $shift = $this->saleAccess->ownReceivingShift($actor, lock: $lock);
        if ($shift === null || ! $this->saleAccess->canReceiveInShift($actor, $shift, pos: true)) {
            throw new InvalidArgumentException('No open POS shift was found for this cashier.');
        }

        return $shift;
    }

    private function assertPosDraft(SalesOrder $order, User $actor, CashRegisterShift $shift): void
    {
        if (! $this->saleAccess->canResumePos($actor, $order, $shift)) {
            throw new InvalidArgumentException('This POS draft is not available for the current shift.');
        }
    }

    private function assertPosItemsAvailable(SalesOrder $order): void
    {
        $order->load('items');
        $this->normalizePosItems($order->items->map(fn (SalesOrderItem $item): array => [
            'product_variant_id' => $item->product_variant_id,
            'sale_unit_id' => $item->sale_unit_id,
            'quantity' => $item->quantity,
        ])->all());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{payment_method: PaymentMethod, received_amount: BigDecimal, tendered_amount: ?BigDecimal, reference: ?string}>
     */
    private function posPayments(array $data, BigDecimal $balance, int $precision): array
    {
        $total = $this->money->roundForCollection($balance, $precision);
        $cashOnly = $data['payment_mode'] === PaymentMethod::CASH->value;
        $qrOnly = $data['payment_mode'] === PaymentMethod::QR->value;
        $cash = BigDecimal::zero();
        $payments = [];

        if (! $qrOnly) {
            $cash = $cashOnly ? $total : $this->manualReceipt($data['cash_amount'], $precision);
            if (! $cashOnly && $cash->isGreaterThanOrEqualTo($total)) {
                throw new InvalidArgumentException('Split cash amount must be less than the sale total.');
            }
            $tendered = $cashOnly || isset($data['cash_received'])
                ? $this->manualReceipt($data['cash_received'] ?? null, $precision) : $cash;
            if ($tendered->isLessThan($cash)) {
                throw new InvalidArgumentException($cashOnly
                    ? 'Cash received must cover the sale total.'
                    : __('Cash tender must cover the amount received.'));
            }
            $reference = mb_trim((string) ($data['cash_reference'] ?? ''));
            $payments[] = [
                'payment_method' => PaymentMethod::CASH,
                'received_amount' => $cash,
                'tendered_amount' => $tendered,
                'reference' => $reference === '' ? null : $reference,
            ];
        }
        if (! $cashOnly) {
            $qr = $this->manualReceipt($this->exactReceiptInputAmount($data['qr_amount'] ?? null)->toString(), $precision);
            $expectedQr = $total->minus($cash);
            if ($qr->isLessThan($expectedQr)) {
                throw new InvalidArgumentException(__('The confirmed payment does not cover the sale total.'));
            }
            if ($qr->isGreaterThan($expectedQr)) {
                throw new InvalidArgumentException(__('The QR amount cannot exceed the amount due.'));
            }
            $reference = mb_trim((string) ($data['qr_reference'] ?? ''));
            $payments[] = [
                'payment_method' => PaymentMethod::QR,
                'received_amount' => $qr,
                'tendered_amount' => null,
                'reference' => $reference === '' ? null : $reference,
            ];
        }

        return $payments;
    }

    /**
     * @param  list<array{payment_method: PaymentMethod, received_amount: BigDecimal, tendered_amount: ?BigDecimal, reference: ?string}>  $payments
     * @param  array<string, mixed>  $data
     * @param  list<string>  $retainedProofs
     */
    private function postPosReceipts(SalesOrder $order, CashRegisterShift $shift, User $actor, array $payments, BigDecimal $remaining, int $precision, array $data, array &$retainedProofs): void
    {
        $register = $shift->register ?? throw new InvalidArgumentException('No open receiving shift was found for this cashier.');
        $now = now()->toImmutable();
        $date = $now->setTimezone($this->clock->currentZone(locked: true))->toDateString();
        foreach ($payments as $component) {
            $method = $component['payment_method'];
            $received = $component['received_amount'];
            $tendered = $component['tendered_amount'];
            $split = $this->money->splitCollection($remaining, $received, $precision);
            $field = $method->value . '_proof';
            $proof = $data[$field] ?? null;
            $fingerprint = $proof instanceof UploadedFile ? $this->proofs->fingerprint($proof, $field) : null;
            $evidence = $component + [
                'cash_register_shift_id' => $shift->id,
                'receiving_store_id' => $register->store_id,
                'effective_at' => $now,
                'effective_business_date' => $date,
                'monetary_precision' => $precision,
                'settlement_rounding' => $split['settlement_rounding'],
                'excess_amount' => $split['excess'],
                'change_amount' => $tendered?->minus($received),
            ];
            $confirmedAt = $method === PaymentMethod::QR ? $now : null;
            $receipt = $this->persistReceipt(
                $order, $actor, $evidence, $split['applied'], (string) Str::uuid(),
                $this->receiptFingerprint($order, $shift, $actor, $component + [
                    'effective_at' => $now,
                    'effective_business_date' => $date,
                    'qr_confirmed' => $confirmedAt !== null,
                ], $fingerprint),
                $now, $confirmedAt,
            );
            if ($proof instanceof UploadedFile && $fingerprint !== null) {
                $retainedProofs[] = $this->proofs->retain($receipt, $proof, $fingerprint, $field);
            }
            $remaining = $split['balance'];
        }

        $this->savePaymentPosition($order, $remaining);
        activity('sales_order')->performedOn($order)->causedBy($actor)->log("Order {$order->id} paid");
    }

    /** @param array<string, mixed> $item */
    private function conversionFactorFor(array $item): int
    {
        if (($item['sale_unit_id'] ?? null) === null) {
            return 1;
        }

        $saleUnit = ProductVariantUnit::query()
            ->whereKey($item['sale_unit_id'])
            ->where('product_variant_id', $item['product_variant_id'])
            ->first();

        if ($saleUnit === null) {
            throw new InvalidArgumentException('The selected sale unit does not belong to the product variant.');
        }

        return $saleUnit->conversion_factor;
    }
}
