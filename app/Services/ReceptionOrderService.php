<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PurchaseOrderStatus;
use App\Models\Batch;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\ReceptionOrder;
use App\Models\ReceptionOrderBatchAllocation;
use App\Models\ReceptionOrderProduct;
use App\Models\User;
use App\Models\Vendor;
use App\Support\SortDirectionNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ReceptionOrderService
{
    private const TRANSITION_MAP = [
        'pending' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly InventoryCostService $inventoryCostService,
        private readonly ReceptionStoreScopeService $storeScope,
        private readonly BusinessClock $businessClock,
    ) {}

    /**
     * @param  array{status?: string|null, purchase_order_id?: int|null, vendor_id?: int|null, store_id?: int|null, from?: string|null, to?: string|null, filter?: string|null, order_by?: string|null, order_direction?: string|null}  $filters
     * @return LengthAwarePaginator<int, ReceptionOrder>
     */
    public function list(array $filters, int $perPage, User $actor): LengthAwarePaginator
    {
        $orderBy = in_array($filters['order_by'] ?? '', ['id', 'status', 'reception_date', 'created_at'], true)
            ? $filters['order_by']
            : 'created_at';
        $filter = $filters['filter'] ?? '';
        try {
            $direction = SortDirectionNormalizer::normalize($filters['order_direction'] ?? 'desc');
        } catch (InvalidArgumentException) {
            $direction = 'desc';
        }
        $stores = $this->storeScope->query($actor)->select('stores.id');
        $visible = fn ($query) => $query->whereIn('store_id', clone $stores);

        return ReceptionOrder::query()
            ->whereIn('store_id', clone $stores)
            ->with([
                'purchaseOrder', 'vendor', 'store', 'user',
                'lineItems' => fn ($query) => $query->whereHas('receptionOrder', $visible),
                'lineItems.productVariant.product.brand', 'lineItems.productVariant.product.measurementUnit', 'lineItems.purchaseOrderItem.unit',
                'lineItems.batchAllocations' => fn ($query) => $query->whereHas('receptionOrderProduct.receptionOrder', $visible),
            ])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['purchase_order_id'] ?? null, fn ($q, $poId) => $q->where('purchase_order_id', $poId))
            ->when($filters['vendor_id'] ?? null, fn ($q, $vendorId) => $q->where('vendor_id', $vendorId))
            ->when($filters['store_id'] ?? null, fn ($q, $storeId) => $q->where('store_id', $storeId))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('reception_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('reception_date', '<=', $to))
            ->when($filter !== '', fn ($q) => $q->where(function ($search) use ($filter): void {
                $term = '%' . $filter . '%';
                $search->where('id', 'like', $term)
                    ->orWhereHas('vendor', fn ($vendor) => $vendor->where('fullname', 'like', $term))
                    ->orWhereHas('store', fn ($store) => $store->where('name', 'like', $term));
            }))
            ->orderBy($orderBy, $direction)
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return Collection<int, Vendor> */
    public function vendors(): Collection
    {
        return Vendor::query()->where('status', 'active')->orderBy('fullname')->get(['id', 'fullname']);
    }

    /** @return Collection<int, PurchaseOrder> */
    public function purchaseOptions(): Collection
    {
        $orders = PurchaseOrder::query()
            ->where('status', PurchaseOrderStatus::APPROVED->value)
            ->orderByDesc('created_at')->get();
        $this->preparePurchaseOptions($orders);

        return $orders;
    }

    public function view(ReceptionOrder $receptionOrder, User $actor, bool $edit = false): ReceptionOrder
    {
        return DB::transaction(function () use ($receptionOrder, $actor, $edit): ReceptionOrder {
            // Authorize the current row and keep its store stable while loading lots and lines.
            $order = ReceptionOrder::query()->whereKey($receptionOrder->id)
                ->whereIn('store_id', $this->storeScope->query($actor)->select('stores.id'))
                ->sharedLock()->first();
            abort_if($order === null, 403);

            if ($edit && $order->status !== 'pending') {
                throw new InvalidArgumentException('Only pending reception orders can be edited.');
            }

            $order->load([
                $edit ? 'purchaseOrder' : 'purchaseOrder.vendor', 'vendor', 'store', 'user',
                'lineItems.productVariant.product.measurementUnit', 'lineItems.productVariant.product.brand',
                'lineItems.productVariant.values.option', 'lineItems.purchaseOrderItem.unit', 'lineItems.batchAllocations',
            ]);
            if ($edit && $order->purchaseOrder !== null) {
                $this->preparePurchaseOptions($order->purchaseOrder->newCollection([$order->purchaseOrder]), $order->id);
            }

            return $order;
        });
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor): ReceptionOrder
    {
        return DB::transaction(function () use ($data, $actor): ReceptionOrder {
            $purchaseOrder = PurchaseOrder::query()->with('lineItems.unit', 'lineItems.productVariant:id,has_expiration')->lockForUpdate()->whereKey($data['purchase_order_id'])->sole();
            $this->storeScope->assertEligible($actor, (int) $data['store_id']);
            $this->guardPurchaseOrderStatus($purchaseOrder);
            $businessDate = $this->businessClock->localNow()->toDateString();
            $receptionDate = isset($data['reception_date'])
                ? $this->validateReceptionDate((string) $data['reception_date'], $businessDate)
                : $businessDate;
            $items = $this->normalizeItems($data['items'], $purchaseOrder, $businessDate);
            $this->guardAgainstOverReceiving($items, $purchaseOrder);

            $receptionOrder = ReceptionOrder::create([
                'purchase_order_id' => $purchaseOrder->id,
                'user_id' => $actor->id,
                'vendor_id' => $purchaseOrder->vendor_id,
                'store_id' => $data['store_id'],
                'reception_date' => $receptionDate,
                'notes' => $data['notes'] ?? null,
                'status' => 'pending',
            ]);

            $this->storeItems($receptionOrder, $items, $purchaseOrder);

            activity()->causedBy($actor)->performedOn($receptionOrder)->log('created');

            return $this->loadReceptionOrder($receptionOrder);
        }, attempts: 3);
    }

    /** @param array<string, mixed> $data */
    public function update(ReceptionOrder $receptionOrder, array $data, User $actor): ReceptionOrder
    {
        return DB::transaction(function () use ($receptionOrder, $data, $actor): ReceptionOrder {
            $receptionOrder = ReceptionOrder::query()->lockForUpdate()->whereKey($receptionOrder->id)->sole();
            $purchaseOrder = PurchaseOrder::query()->with('lineItems.unit', 'lineItems.productVariant:id,has_expiration')->lockForUpdate()->whereKey($receptionOrder->purchase_order_id)->sole();
            $this->storeScope->assertAccess($actor, (int) $receptionOrder->store_id);
            if (array_key_exists('store_id', $data) && (int) $data['store_id'] !== (int) $receptionOrder->store_id) {
                $this->storeScope->assertEligible($actor, (int) $data['store_id']);
            }

            if ($receptionOrder->status !== 'pending') {
                throw new InvalidArgumentException('Only pending reception orders can be updated.');
            }

            $businessDate = $this->businessClock->localNow()->toDateString();
            $receptionDate = isset($data['reception_date'])
                ? $this->validateReceptionDate((string) $data['reception_date'], $businessDate)
                : $receptionOrder->reception_date;

            if (array_key_exists('items', $data)) {
                $items = $this->normalizeItems($data['items'], $purchaseOrder, $businessDate);
                $this->guardAgainstOverReceiving($items, $purchaseOrder, $receptionOrder->id);
                $receptionOrder->lineItems()->delete();
                $this->storeItems($receptionOrder, $items, $purchaseOrder);
            }

            $receptionOrder->update([
                'store_id' => $data['store_id'] ?? $receptionOrder->store_id,
                'reception_date' => $receptionDate,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $receptionOrder->notes,
            ]);

            activity()->causedBy($actor)->performedOn($receptionOrder)->log('updated');

            return $this->loadReceptionOrder($receptionOrder);
        }, attempts: 3);
    }

    public function complete(ReceptionOrder $receptionOrder, User $actor): ReceptionOrder
    {
        return DB::transaction(function () use ($receptionOrder, $actor): ReceptionOrder {
            $receptionOrder = ReceptionOrder::query()->lockForUpdate()->whereKey($receptionOrder->id)->sole();
            $purchaseOrder = PurchaseOrder::query()->lockForUpdate()->whereKey($receptionOrder->purchase_order_id)->sole();

            $this->storeScope->assertEligible($actor, (int) $receptionOrder->store_id);

            $this->validateTransition($receptionOrder->status, 'completed');

            $this->guardPurchaseOrderStatus($purchaseOrder);
            $receptionOrder->load('lineItems.batchAllocations', 'lineItems.productVariant:id,has_expiration');
            $businessDate = $this->businessClock->localNow()->toDateString();
            foreach ($receptionOrder->lineItems as $lineItem) {
                $requiresExpiry = $lineItem->productVariant->has_expiration ?? false;
                foreach ($lineItem->batchAllocations as $allocation) {
                    $this->guardExpiryDate($allocation->expiry_date?->toDateString(), $requiresExpiry, $businessDate);
                }
            }

            $stockChanges = [];

            foreach ($receptionOrder->lineItems as $lineItem) {
                $unitCost = $this->inventoryCostService->receiptUnitCost($lineItem, $purchaseOrder);
                foreach ($lineItem->batchAllocations as $allocation) {
                    Batch::create([
                        'product_variant_id' => $lineItem->product_variant_id,
                        'reception_order_id' => $receptionOrder->id,
                        'reception_order_batch_allocation_id' => $allocation->id,
                        'store_id' => $receptionOrder->store_id,
                        'unit_cost' => $unitCost,
                        'cost_source' => 'purchase_receipt',
                        'expiry_date' => $allocation->expiry_date,
                        'batch_identifier' => $allocation->batch_identifier,
                        'initial_quantity' => $allocation->base_quantity,
                        'remaining_quantity' => $allocation->base_quantity,
                        'missing_quantity' => 0,
                        'sold_quantity' => 0,
                        'transferred_quantity' => 0,
                        'status' => 'active',
                    ]);
                    $stockChanges[$lineItem->product_variant_id] = ($stockChanges[$lineItem->product_variant_id] ?? 0) + $allocation->base_quantity;
                }
            }

            foreach (array_keys($stockChanges) as $variantId) {
                ProductVariant::query()->whereKey($variantId)->sole()->recalculateStock();
            }

            $receptionOrder->update(['status' => 'completed']);
            (new PurchaseOrderService)->updateReceptionStatus($purchaseOrder, $actor);

            activity()->causedBy($actor)->performedOn($receptionOrder)->withProperties(['stock_changes' => $stockChanges])->log('completed');

            return $this->loadReceptionOrder($receptionOrder);
        }, attempts: 3);
    }

    public function cancel(ReceptionOrder $receptionOrder, ?string $reason, User $actor): void
    {
        DB::transaction(function () use ($receptionOrder, $reason, $actor): void {
            $receptionOrder = ReceptionOrder::query()->lockForUpdate()->whereKey($receptionOrder->id)->sole();
            $this->storeScope->assertAccess($actor, (int) $receptionOrder->store_id);
            $this->validateTransition($receptionOrder->status, 'cancelled');
            $receptionOrder->update(['status' => 'cancelled']);
            activity()->causedBy($actor)->performedOn($receptionOrder)->withProperties(['reason' => $reason])->log('cancelled');
        }, attempts: 3);
    }

    /** @return array<int, string> */
    public function getClaimedQuantities(PurchaseOrder $po, ?int $excludeReceptionOrderId = null): array
    {
        return $po->receptionOrders()
            ->where('status', '!=', 'cancelled')
            ->when($excludeReceptionOrderId, fn ($query) => $query->where('id', '!=', $excludeReceptionOrderId))
            ->with('lineItems')
            ->get()
            ->flatMap(fn (ReceptionOrder $receptionOrder) => $receptionOrder->lineItems)
            ->groupBy('purchase_order_item_id')
            ->map(fn ($items) => number_format((float) $items->sum('quantity'), 4, '.', ''))
            ->all();
    }

    private function validateTransition(string $status, string $target): void
    {
        if (in_array($target, self::TRANSITION_MAP[$status] ?? [], true) === false) {
            $action = $target === 'completed' ? 'complete' : 'cancel';
            throw new InvalidArgumentException("Cannot {$action} a reception order with status: {$status}.");
        }
    }

    /** @param Collection<int, PurchaseOrder> $purchases */
    private function preparePurchaseOptions(Collection $purchases, ?int $excludeReceptionOrderId = null): void
    {
        $purchases->load([
            'vendor',
            'lineItems' => fn ($query) => $query->withSum([
                'receptionOrderItems as completed_quantity' => fn ($items) => $items
                    ->whereHas('receptionOrder', fn ($reception) => $reception->where('status', 'completed')),
                'receptionOrderItems as claimed_quantity' => fn ($items) => $items
                    ->whereHas('receptionOrder', fn ($reception) => $reception->where('status', '!=', 'cancelled')
                        ->when($excludeReceptionOrderId !== null, fn ($query) => $query->whereKeyNot($excludeReceptionOrderId))),
            ], 'quantity'),
            'lineItems.productVariant.product.brand',
            'lineItems.productVariant.product.measurementUnit',
            'lineItems.productVariant.values.option',
            'lineItems.unit',
        ]);
        foreach ($purchases as $purchase) {
            foreach ($purchase->lineItems as $line) {
                $claimed = number_format((float) $line->getAttribute('claimed_quantity'), 4, '.', '');
                $line->setAttribute('available_quantity', (string) ((float) $line->quantity - (float) $claimed));
            }
        }
    }

    private function validateReceptionDate(string $date, string $businessDate): string
    {
        $date = CarbonImmutable::parse($date)->toDateString();
        if ($date > $businessDate) {
            throw new InvalidArgumentException('The reception date cannot be after the current business date.');
        }

        return $date;
    }

    private function guardExpiryDate(?string $date, bool $required, string $businessDate): void
    {
        if ($date === null && $required) {
            throw new InvalidArgumentException('The expiry date is required for this product variant.');
        }
        if ($date !== null && $date <= $businessDate) {
            throw new InvalidArgumentException('The expiry date must be after the current business date.');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function normalizeItems(array $items, PurchaseOrder $purchaseOrder, string $businessDate): array
    {
        $poLineItems = $purchaseOrder->lineItems->keyBy('id');
        $normalized = [];

        foreach ($items as $index => $item) {
            $poLineItem = $poLineItems->get($item['purchase_order_item_id'] ?? null);
            if ($poLineItem === null) {
                throw new InvalidArgumentException("Purchase order item at position {$index} does not belong to purchase order #{$purchaseOrder->id}.");
            }
            $unit = $poLineItem->unit;
            $conversionFactor = $unit === null ? 1 : $unit->conversion_factor;
            $baseQuantity = 0;
            $requiresExpiry = $poLineItem->productVariant->has_expiration ?? false;
            $batches = $item['batches'] ?? [];
            foreach ($batches as $batchIndex => $batch) {
                $expiryDate = isset($batch['expiry_date']) ? CarbonImmutable::parse((string) $batch['expiry_date'])->toDateString() : null;
                $this->guardExpiryDate($expiryDate, $requiresExpiry, $businessDate);
                $batches[$batchIndex]['expiry_date'] = $expiryDate;
                $purchaseUnits = (int) ($batch['purchase_unit_quantity'] ?? 0);
                $looseUnits = (int) ($batch['loose_unit_quantity'] ?? 0);
                if ($purchaseUnits < 0 || $looseUnits < 0 || $looseUnits >= $conversionFactor) {
                    throw new InvalidArgumentException('Each batch must contain valid purchase and loose unit quantities.');
                }
                $baseQuantity += ($purchaseUnits * $conversionFactor) + $looseUnits;
            }
            if ($baseQuantity === 0 || $baseQuantity % $conversionFactor !== 0) {
                throw new InvalidArgumentException('Batch allocations must add up to a whole received purchase unit quantity.');
            }
            $normalized[] = [
                'purchase_order_item_id' => $poLineItem->id,
                'product_variant_id' => $poLineItem->product_variant_id,
                'quantity' => $baseQuantity / $conversionFactor,
                'conversion_factor' => $conversionFactor,
                'batches' => $batches,
            ];
        }

        return $normalized;
    }

    /** @param array<int, array<string, mixed>> $items */
    private function storeItems(ReceptionOrder $receptionOrder, array $items, PurchaseOrder $purchaseOrder): void
    {
        $poLineItems = $purchaseOrder->lineItems->keyBy('id');
        foreach ($items as $item) {
            $poLineItem = $poLineItems->get($item['purchase_order_item_id']);
            if ($poLineItem === null) {
                throw new InvalidArgumentException('The selected purchase order item could not be found.');
            }
            $lineItem = ReceptionOrderProduct::create([
                'reception_order_id' => $receptionOrder->id,
                'purchase_order_item_id' => $item['purchase_order_item_id'],
                'product_variant_id' => $item['product_variant_id'],
                'quantity' => $item['quantity'],
                'conversion_factor' => $item['conversion_factor'],
                'price' => $poLineItem->price,
                'total' => round((float) $poLineItem->price * $item['quantity'], 2),
            ]);
            foreach ($item['batches'] as $batch) {
                $purchaseUnits = (int) ($batch['purchase_unit_quantity'] ?? 0);
                $looseUnits = (int) ($batch['loose_unit_quantity'] ?? 0);
                ReceptionOrderBatchAllocation::create([
                    'reception_order_product_id' => $lineItem->id,
                    'purchase_unit_quantity' => $purchaseUnits,
                    'loose_unit_quantity' => $looseUnits,
                    'base_quantity' => ($purchaseUnits * $item['conversion_factor']) + $looseUnits,
                    'expiry_date' => $batch['expiry_date'] ?? null,
                    'batch_identifier' => $batch['batch_identifier'] ?? null,
                ]);
            }
        }
    }

    /** @param array<int, array<string, mixed>> $items */
    private function guardAgainstOverReceiving(array $items, PurchaseOrder $po, ?int $excludeReceptionOrderId = null): void
    {
        $claimed = $this->getClaimedQuantities($po, $excludeReceptionOrderId);
        foreach ($items as $item) {
            $poLineItem = $po->lineItems->firstWhere('id', $item['purchase_order_item_id']);
            if ($poLineItem === null) {
                throw new InvalidArgumentException('The selected purchase order item could not be found.');
            }
            $ordered = (float) $poLineItem->quantity;
            $available = $ordered - (float) ($claimed[$item['purchase_order_item_id']] ?? 0);
            if ($item['quantity'] > $available) {
                throw new InvalidArgumentException("Cannot receive {$item['quantity']} units. Only {$available} are available to receive.");
            }
        }
    }

    private function guardPurchaseOrderStatus(PurchaseOrder $purchaseOrder): void
    {
        if ($purchaseOrder->status !== PurchaseOrderStatus::APPROVED) {
            throw new InvalidArgumentException("Cannot create a reception order against a purchase order with status: {$purchaseOrder->status->value}.");
        }
    }

    private function loadReceptionOrder(ReceptionOrder $receptionOrder): ReceptionOrder
    {
        return $receptionOrder->load(['purchaseOrder', 'vendor', 'store', 'user', 'lineItems.productVariant.product.brand', 'lineItems.productVariant.product.measurementUnit', 'lineItems.purchaseOrderItem.unit', 'lineItems.batchAllocations']);
    }
}
