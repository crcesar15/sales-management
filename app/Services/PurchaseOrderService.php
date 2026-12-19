<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PermissionsEnum;
use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderProduct;
use App\Models\ReceptionOrderProduct;
use App\Models\User;
use App\Support\SortDirectionNormalizer;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class PurchaseOrderService
{
    public const API_LIST_INCLUDES = [
        'user', 'vendor', 'lineItems', 'lineItems.productVariant',
        'lineItems.productVariant.product', 'lineItems.catalog', 'lineItems.unit',
        'receptionOrders', 'lineItems.receptionOrderItems',
        'lineItems.receptionOrderItems.receptionOrder',
    ];

    private const TRANSITION_MAP = [
        'draft' => ['approved', 'cancelled'],
        'approved' => ['closed', 'cancelled'],
        'closed' => [],
        'cancelled' => [],
    ];

    /**
     * @param  array{status?: string|null, vendor_id?: int|null, from?: string|null, to?: string|null, is_paid?: bool|null}  $filters
     * @return LengthAwarePaginator<int, PurchaseOrder>
     */
    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        $isPaid = $filters['is_paid'] ?? null;

        return PurchaseOrder::query()
            ->with(['vendor', 'user', 'lineItems.productVariant.product'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['vendor_id'] ?? null, fn ($q, $vendorId) => $q->where('vendor_id', $vendorId))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('order_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('order_date', '<=', $to))
            ->when($isPaid !== null, fn ($q) => $q->where('is_paid', $isPaid))
            ->orderBy('created_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  list<string>  $includes
     * @return LengthAwarePaginator<int, PurchaseOrder>
     */
    public function apiList(User $actor, array $includes, string $status, string $filter, string $orderBy, string $direction, int $perPage): LengthAwarePaginator
    {
        $includes = array_values(array_intersect(self::API_LIST_INCLUDES, $includes));
        $canView = $actor->can(PermissionsEnum::RECEPTION_ORDERS_VIEW->value);
        $scope = app(ReceptionStoreScopeService::class);
        $storeIds = $scope->query($actor)->select('stores.id');
        $visible = fn ($query) => $canView ? $query->whereIn('store_id', clone $storeIds) : $query->whereKey([]);

        $relations = [
            'lineItems' => fn ($query) => $query->withSum([
                'receptionOrderItems as completed_quantity' => fn ($items) => $items
                    ->whereHas('receptionOrder', fn ($reception) => $reception->where('status', 'completed')),
            ], 'quantity'),
        ];
        foreach (['user', 'vendor', 'lineItems.productVariant', 'lineItems.productVariant.product', 'lineItems.catalog', 'lineItems.unit'] as $relation) {
            if (in_array($relation, $includes, true)) {
                $relations[] = $relation;
            }
        }
        if (in_array('lineItems.productVariant', $includes, true) || in_array('lineItems.productVariant.product', $includes, true)) {
            $relations[] = 'lineItems.productVariant.values.option';
        }
        if (in_array('receptionOrders', $includes, true)) {
            $relations['receptionOrders'] = $visible;
        }

        $orders = PurchaseOrder::query()
            ->with($relations)
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when(! empty($filter), fn ($query) => $query->where('name', 'like', '%' . $filter . '%'))
            ->orderBy($orderBy, SortDirectionNormalizer::normalize($direction))
            ->paginate($perPage)
            ->withQueryString();

        $includeParent = in_array('lineItems.receptionOrderItems.receptionOrder', $includes, true);
        if ($includeParent || in_array('lineItems.receptionOrderItems', $includes, true)) {
            $lines = $orders->getCollection()->flatMap(fn (PurchaseOrder $order) => $order->lineItems);
            $this->loadVisibleReceptionItems($lines, $visible, $includeParent);
        }

        return $orders;
    }

    public function apiDetail(PurchaseOrder $order): PurchaseOrder
    {
        return $order->load(['vendor', 'user', 'lineItems.unit', 'lineItems.productVariant.product', 'lineItems.receptionOrderItems.receptionOrder']);
    }

    public function webDetail(PurchaseOrder $order, User $actor): PurchaseOrder
    {
        $scope = app(ReceptionStoreScopeService::class);
        $canView = $actor->can(PermissionsEnum::RECEPTION_ORDERS_VIEW->value);
        $stores = $scope->query($actor)->select('stores.id');
        $visible = fn ($query) => $canView ? $query->whereIn('store_id', clone $stores) : $query->whereKey([]);

        $order->load([
            'vendor', 'user',
            'lineItems' => fn ($query) => $query->withSum([
                'receptionOrderItems as completed_quantity' => fn ($items) => $items
                    ->whereHas('receptionOrder', fn ($reception) => $reception->where('status', 'completed')),
            ], 'quantity'),
            'lineItems.productVariant.product.measurementUnit',
            'lineItems.productVariant.product.brand',
            'lineItems.unit',
            'lineItems.catalog.unit',
            'receptionOrders' => fn ($query) => $visible($query)->with(['vendor', 'store', 'user']),
        ]);
        $this->loadVisibleReceptionItems($order->lineItems, $visible, includeParent: true);

        $order->setAttribute('can_view_reception_history', $canView);
        $order->setAttribute('can_create_reception',
            $actor->can(PermissionsEnum::RECEPTION_ORDERS_CREATE->value)
            && $order->status === PurchaseOrderStatus::APPROVED
            && $scope->query($actor)->whereNull('stores.deleted_at')->where('stores.status', 'active')->exists());

        return $order;
    }

    /** @return array<string, mixed>|null */
    public function proofOfPayment(PurchaseOrder $order): ?array
    {
        $media = $order->getFirstMedia('proof-of-payment');
        if ($media === null) {
            return null;
        }

        return [
            'id' => $media->id,
            'file_name' => $media->file_name,
            'mime_type' => $media->mime_type,
            'size' => $media->size,
            'url' => $media->getUrl(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $actor): PurchaseOrder {
            $vendorId = $data['vendor_id'];
            $calculator = app(PurchaseOrderTotalsService::class);
            $items = $calculator->effectiveItems($data);
            $totals = $calculator->forInput($data);

            $po = PurchaseOrder::create([
                'user_id' => $actor->id,
                'vendor_id' => $vendorId,
                'status' => PurchaseOrderStatus::DRAFT,
                'order_date' => $data['order_date'],
                'expected_arrival_date' => $data['expected_arrival_date'] ?? null,
                'discount' => $totals['discount'],
                'discount_type' => $totals['discount_type'],
                'discount_value' => $totals['discount_value'],
                'notes' => $data['notes'] ?? null,
                'sub_total' => $totals['sub_total'],
                'total' => $totals['total'],
            ]);

            foreach ($items as $index => $item) {
                $line = $totals['items'][$index];

                PurchaseOrderProduct::create([
                    'purchase_order_id' => $po->id,
                    'product_variant_id' => $item['product_variant_id'],
                    'catalog_id' => $item['catalog_id'] ?? null,
                    'unit_id' => $item['unit_id'] ?? null,
                    'quantity' => $item['quantity'],
                    'price' => $item['price'],
                    'discount_type' => $line['discount_type'],
                    'discount_value' => $line['discount_value'],
                    'discount_amount' => $line['discount_amount'],
                    'pricing_reference' => $item['pricing_reference'] ?? false,
                    'total' => $line['total'],
                ]);
            }

            activity()
                ->causedBy($actor)
                ->performedOn($po)
                ->log('created');

            return $po->load(['vendor', 'user', 'lineItems.productVariant.product']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PurchaseOrder $po, array $data, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $data, $actor): PurchaseOrder {
            $po = PurchaseOrder::query()->lockForUpdate()->whereKey($po->id)->sole();

            if ($po->status !== PurchaseOrderStatus::DRAFT) {
                throw new InvalidArgumentException('Only draft purchase orders can be updated.');
            }

            $calculator = app(PurchaseOrderTotalsService::class);
            $totals = $calculator->forInput($data, $po);
            $items = array_key_exists('items', $data) ? $calculator->effectiveItems($data, $po) : null;
            $vendorId = $data['vendor_id'] ?? $po->vendor_id;

            if ($items !== null) {
                $po->lineItems()->delete();

                foreach ($items as $index => $item) {
                    $line = $totals['items'][$index];

                    PurchaseOrderProduct::create([
                        'purchase_order_id' => $po->id,
                        'product_variant_id' => $item['product_variant_id'],
                        'catalog_id' => $item['catalog_id'] ?? null,
                        'unit_id' => $item['unit_id'] ?? null,
                        'quantity' => $item['quantity'],
                        'price' => $item['price'],
                        'discount_type' => $line['discount_type'],
                        'discount_value' => $line['discount_value'],
                        'discount_amount' => $line['discount_amount'],
                        'pricing_reference' => $item['pricing_reference'] ?? false,
                        'total' => $line['total'],
                    ]);
                }
            }

            $po->update([
                'vendor_id' => $vendorId,
                'order_date' => $data['order_date'] ?? $po->order_date,
                'expected_arrival_date' => $data['expected_arrival_date'] ?? $po->expected_arrival_date,
                'discount' => $totals['discount'],
                'discount_type' => $totals['discount_type'],
                'discount_value' => $totals['discount_value'],
                'sub_total' => $totals['sub_total'],
                'total' => $totals['total'],
                'notes' => $data['notes'] ?? $po->notes,
            ]);

            activity()
                ->causedBy($actor)
                ->performedOn($po)
                ->log('updated');

            return $po->load(['vendor', 'user', 'lineItems.productVariant.product']);
        });
    }

    public function approve(PurchaseOrder $po, User $actor): void
    {
        $this->transitionStatus($po, PurchaseOrderStatus::APPROVED, $actor);
    }

    public function close(PurchaseOrder $po, ?string $completionNotes, User $actor): void
    {
        $this->transitionStatus($po, PurchaseOrderStatus::CLOSED, $actor, $completionNotes);
    }

    public function cancel(PurchaseOrder $po, ?string $reason, User $actor): void
    {
        DB::transaction(function () use ($po, $reason, $actor): void {
            $po = PurchaseOrder::query()->lockForUpdate()->whereKey($po->id)->sole();

            if ($po->is_paid) {
                throw new InvalidArgumentException('Paid purchase orders cannot be cancelled without a payment reversal.');
            }

            if ($po->receptionOrders()->where('status', 'completed')->exists()) {
                throw new InvalidArgumentException('Purchase orders with completed receptions cannot be cancelled.');
            }

            if ($po->receptionOrders()->where('status', 'pending')->exists()) {
                throw new InvalidArgumentException('Cancel pending reception orders before cancelling this purchase order.');
            }

            $this->validateTransition($po->status, PurchaseOrderStatus::CANCELLED);
            $oldStatus = $po->status;
            $po->update(['status' => PurchaseOrderStatus::CANCELLED]);
            app(ReplacementCostService::class)->withdrawOrder($po);

            activity()
                ->causedBy($actor)
                ->performedOn($po)
                ->withProperties(['from' => $oldStatus->value, 'to' => PurchaseOrderStatus::CANCELLED->value, 'reason' => $reason])
                ->log('cancelled');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function markAsPaid(PurchaseOrder $po, array $data, User $actor): void
    {
        DB::transaction(function () use ($po, $data, $actor): void {
            $po = PurchaseOrder::query()->lockForUpdate()->whereKey($po->id)->sole();

            if ($po->is_paid) {
                throw new InvalidArgumentException('This purchase order is already marked as paid.');
            }

            if (! in_array($po->status, [PurchaseOrderStatus::APPROVED, PurchaseOrderStatus::CLOSED], true)) {
                throw new InvalidArgumentException("Cannot mark purchase order with status {$po->status->value} as paid.");
            }

            $po->update([
                'is_paid' => true,
                'paid_at' => now(),
                'proof_of_payment_type' => $data['proof_of_payment_type'],
                'proof_of_payment_number' => $data['proof_of_payment_number'],
            ]);

            activity()
                ->causedBy($actor)
                ->performedOn($po)
                ->withProperties([
                    'proof_of_payment_type' => $data['proof_of_payment_type'],
                    'proof_of_payment_number' => $data['proof_of_payment_number'],
                ])
                ->log('marked as paid');
        });
    }

    public function recalculate(PurchaseOrder $po): void
    {
        DB::transaction(function () use ($po): void {
            $locked = PurchaseOrder::query()->lockForUpdate()->whereKey($po->id)->sole();
            if ($locked->status !== PurchaseOrderStatus::DRAFT) {
                throw new InvalidArgumentException('Only draft purchase orders can be recalculated.');
            }
            $totals = app(PurchaseOrderTotalsService::class)->forInput([], $locked);
            foreach ($totals['items'] as $id => $line) {
                $locked->lineItems()->whereKey($id)->update(['discount_amount' => $line['discount_amount'], 'total' => $line['total']]);
            }
            $locked->update(collect($totals)->only(['sub_total', 'discount_type', 'discount_value', 'discount', 'total'])->all());
        });
    }

    /**
     * Close the purchase order when completed receptions fulfill every line item.
     * Called from the reception-completion transaction.
     */
    public function updateReceptionStatus(PurchaseOrder $po, User $actor): void
    {
        $po->loadMissing('lineItems.receptionOrderItems.receptionOrder');

        if (! $po->is_fully_received || $po->status === PurchaseOrderStatus::CLOSED) {
            return;
        }

        $this->transitionStatus($po, PurchaseOrderStatus::CLOSED, $actor);
    }

    /** @param Collection<int, PurchaseOrderProduct> $lines */
    private function loadVisibleReceptionItems(Collection $lines, Closure $visible, bool $includeParent): void
    {
        $items = ReceptionOrderProduct::query()
            ->whereIn('purchase_order_item_id', $lines->pluck('id')->all())
            ->whereHas('receptionOrder', $visible)
            ->with(['receptionOrder' => fn ($query) => $visible($query)->when(! $includeParent, fn ($parent) => $parent->select('id'))])
            ->get()
            // The parent may have moved after the item query; omit the entire item in that case.
            ->filter(fn (ReceptionOrderProduct $item): bool => $item->receptionOrder !== null)
            ->groupBy('purchase_order_item_id');

        foreach ($lines as $line) {
            $visibleItems = $items->get($line->id, new EloquentCollection);
            if (! $includeParent) {
                $visibleItems->each(fn (ReceptionOrderProduct $item) => $item->unsetRelation('receptionOrder'));
            }
            $line->setRelation('visibleReceptionItems', $visibleItems);
        }
    }

    private function transitionStatus(PurchaseOrder $po, PurchaseOrderStatus $newStatus, User $actor, ?string $completionNotes = null): void
    {
        DB::transaction(function () use ($po, $newStatus, $actor, $completionNotes): void {
            $po = PurchaseOrder::query()->lockForUpdate()->whereKey($po->id)->sole();
            $po->loadMissing('lineItems.receptionOrderItems.receptionOrder');
            $this->validateTransition($po->status, $newStatus);

            if ($newStatus === PurchaseOrderStatus::CLOSED) {
                if (! $po->is_fully_received && blank($completionNotes)) {
                    throw new InvalidArgumentException('A reason is required when closing a purchase order before all items have been fully received.');
                }

                if ($po->receptionOrders()->where('status', 'pending')->exists()) {
                    throw new InvalidArgumentException('Cancel pending reception orders before closing this purchase order.');
                }
            }

            $oldStatus = $po->status;
            $updateData = ['status' => $newStatus];

            if ($newStatus === PurchaseOrderStatus::CLOSED && $completionNotes !== null) {
                $updateData['completion_notes'] = $completionNotes;
            }

            $po->update($updateData);

            if ($newStatus === PurchaseOrderStatus::APPROVED) {
                app(ReplacementCostService::class)->publishOrder($po, $actor);
            }

            $properties = ['from' => $oldStatus->value, 'to' => $newStatus->value];
            if ($completionNotes !== null && $completionNotes !== '') {
                $properties['completion_notes'] = $completionNotes;
            }

            activity()
                ->causedBy($actor)
                ->performedOn($po)
                ->withProperties($properties)
                ->log("Status changed to {$newStatus->value}");
        });
    }

    private function validateTransition(PurchaseOrderStatus $from, PurchaseOrderStatus $to): void
    {
        $allowed = self::TRANSITION_MAP[$from->value];

        if (! in_array($to->value, $allowed, true)) {
            throw new InvalidArgumentException("Invalid transition: {$from->value} → {$to->value}.");
        }
    }
}
