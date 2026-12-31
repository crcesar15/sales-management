<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RolesEnum;
use App\Models\Batch;
use App\Models\ProductVariant;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class StockTransferService
{
    private const TRANSITION_MAP = [
        'requested' => ['picked'],
        'picked' => ['in_transit'],
        'in_transit' => ['received'],
        'received' => ['completed'],
    ];

    private readonly BatchService $batchService;

    public function __construct(BatchService $batchService)
    {
        $this->batchService = $batchService;
    }

    /**
     * @param  array{status?: string|null, from_store_id?: int|null, to_store_id?: int|null}  $filters
     * @return LengthAwarePaginator<int, StockTransfer>
     */
    public function list(array $filters, int $perPage, User $user): LengthAwarePaginator
    {
        $query = StockTransfer::query()
            ->with([
                'fromStore' => fn ($store) => $store->withTrashed(),
                'toStore' => fn ($store) => $store->withTrashed(),
                'requestedBy',
                'items.productVariant.product.measurementUnit',
            ]);

        if (! $user->hasRole(RolesEnum::ADMIN->value)) {
            // Archived endpoints still count for the list's existing assignment scope.
            $storeIds = $user->stores()->withTrashed()->pluck('stores.id');

            $query->where(function ($q) use ($storeIds): void {
                $q->whereIn('from_store_id', $storeIds)
                    ->orWhereIn('to_store_id', $storeIds);
            });
        }

        $query->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['from_store_id'] ?? null, fn ($q, $storeId) => $q->where('from_store_id', $storeId))
            ->when($filters['to_store_id'] ?? null, fn ($q, $storeId) => $q->where('to_store_id', $storeId))
            ->orderBy('created_at', 'desc');

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTransfer(array $data, User $actor): StockTransfer
    {
        return DB::transaction(function () use ($data, $actor): StockTransfer {
            $this->assertActiveEndpoints($data['from_store_id'], $data['to_store_id']);
            $this->assertSourceAvailability($data['items'], $data['from_store_id']);

            $transfer = StockTransfer::create([
                'from_store_id' => $data['from_store_id'],
                'to_store_id' => $data['to_store_id'],
                'requested_by' => $actor->id,
                'status' => 'requested',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                StockTransferItem::create([
                    'stock_transfer_id' => $transfer->id,
                    'product_variant_id' => $item['product_variant_id'],
                    'quantity_requested' => $item['quantity_requested'],
                ]);
            }

            activity()
                ->causedBy($actor)
                ->performedOn($transfer)
                ->log('created');

            return $transfer->load(['fromStore', 'toStore', 'requestedBy', 'items.productVariant']);
        });
    }

    /**
     * @param  array<int, array{id: int, quantity_sent?: int, quantity_received?: int}>|null  $itemQuantities
     */
    public function transitionStatus(
        StockTransfer $transfer,
        string $newStatus,
        User $actor,
        ?array $itemQuantities = null
    ): void {
        $this->validateTransition($transfer->status, $newStatus);

        if ($newStatus === 'completed') {
            $this->completeTransfer($transfer, $actor);

            return;
        }

        DB::transaction(function () use ($transfer, $newStatus, $actor, $itemQuantities): void {
            $this->assertActiveEndpoints($transfer->from_store_id, $transfer->to_store_id);

            if ($newStatus === 'picked' && $itemQuantities) {
                $this->updateItemQuantities($transfer, $itemQuantities, 'quantity_sent');
            }

            if ($newStatus === 'received' && $itemQuantities) {
                $this->updateItemQuantities($transfer, $itemQuantities, 'quantity_received');
            }

            $transfer->update(['status' => $newStatus]);

            activity()
                ->causedBy($actor)
                ->performedOn($transfer)
                ->withProperties(['from' => $transfer->status, 'to' => $newStatus])
                ->log("Status changed to {$newStatus}");
        });
    }

    public function completeTransfer(StockTransfer $transfer, User $actor): void
    {
        if ($transfer->status !== 'received') {
            throw new InvalidArgumentException('Transfer must be in received status to complete.');
        }

        DB::transaction(function () use ($transfer, $actor): void {
            $this->assertActiveEndpoints($transfer->from_store_id, $transfer->to_store_id);

            app(BusinessClock::class)->lock();
            $transfer->load('items');

            foreach ($transfer->items as $item) {
                $receivedQuantity = (int) $item->quantity_received;
                if ($receivedQuantity <= 0) {
                    continue;
                }

                $allocations = $this->batchService->deductFIFOForTransfer(
                    $item->product_variant_id,
                    $transfer->from_store_id,
                    $receivedQuantity,
                );

                foreach ($allocations as $allocation) {
                    Batch::create([
                        'product_variant_id' => $item->product_variant_id,
                        'reception_order_id' => null,
                        'store_id' => $transfer->to_store_id,
                        'source_batch_id' => $allocation['source_batch_id'],
                        'unit_cost' => $allocation['unit_cost'],
                        'cost_source' => 'transfer',
                        'batch_identifier' => $allocation['batch_identifier'],
                        'expiry_date' => $allocation['expiry_date'],
                        'initial_quantity' => $allocation['quantity'],
                        'remaining_quantity' => $allocation['quantity'],
                        'missing_quantity' => 0,
                        'sold_quantity' => 0,
                        'transferred_quantity' => 0,
                        'status' => 'active',
                    ]);
                }
            }

            $variantIds = $transfer->items->pluck('product_variant_id')->unique()->map(fn ($id) => (int) $id);
            foreach ($variantIds as $variantId) {
                $variant = ProductVariant::find($variantId);

                if ($variant === null) {
                    throw new InvalidArgumentException("Product variant ID {$variantId} not found.");
                }

                $variant->recalculateStock();
            }

            $transfer->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            activity()
                ->causedBy($actor)
                ->performedOn($transfer)
                ->log('completed');
        });
    }

    public function cancelTransfer(StockTransfer $transfer, ?string $reason, User $actor): void
    {
        if (in_array($transfer->status, ['completed', 'cancelled'], true)) {
            throw new InvalidArgumentException("Cannot cancel a transfer with status: {$transfer->status}.");
        }

        DB::transaction(function () use ($transfer, $reason, $actor): void {
            $transfer->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);

            activity()
                ->causedBy($actor)
                ->performedOn($transfer)
                ->withProperties(['reason' => $reason])
                ->log('cancelled');
        });
    }

    private function assertActiveEndpoints(int $fromStoreId, int $toStoreId): void
    {
        $storeIds = array_unique([$fromStoreId, $toStoreId]);

        if (Store::query()->whereKey($storeIds)->where('status', 'active')->count() !== count($storeIds)) {
            throw new InvalidArgumentException('The source and destination stores must be active.');
        }
    }

    private function validateTransition(string $from, string $to): void
    {
        $allowed = self::TRANSITION_MAP[$from] ?? [];

        if (! in_array($to, $allowed, true)) {
            throw new InvalidArgumentException("Invalid transition: {$from} → {$to}.");
        }
    }

    /**
     * @param  array<int, array{id: int, quantity_sent?: int, quantity_received?: int}>  $itemQuantities
     */
    private function updateItemQuantities(StockTransfer $transfer, array $itemQuantities, string $field): void
    {
        $items = $transfer->items()->lockForUpdate()->get()->keyBy('id');
        if ($items->count() !== count($itemQuantities)) {
            throw new InvalidArgumentException('Quantities must be provided for every transfer item.');
        }

        foreach ($itemQuantities as $itemData) {
            /** @var StockTransferItem|null $item */
            $item = $items->get($itemData['id']);
            if ($item === null) {
                throw new InvalidArgumentException('Transfer item does not belong to this transfer.');
            }

            $quantity = (int) ($itemData[$field] ?? 0);
            $maximumQuantity = $field === 'quantity_sent' ? $item->quantity_requested : $item->quantity_sent;
            if ($quantity > $maximumQuantity) {
                throw new InvalidArgumentException('Transfer quantity cannot exceed the preceding quantity.');
            }

            $item->update([$field => $quantity]);
        }
    }

    /** @param array<int, array{product_variant_id: int, quantity_requested: int}> $items */
    private function assertSourceAvailability(array $items, int $storeId): void
    {
        $requestedByVariant = [];
        foreach ($items as $item) {
            $variantId = $item['product_variant_id'];
            $requestedByVariant[$variantId] = ($requestedByVariant[$variantId] ?? 0) + $item['quantity_requested'];
        }

        foreach ($requestedByVariant as $variantId => $requestedQuantity) {
            $availableQuantity = Batch::query()
                ->where('product_variant_id', $variantId)
                ->fulfillableAt($storeId)
                ->lockForUpdate()
                ->sum('remaining_quantity');

            if ($requestedQuantity > $availableQuantity) {
                throw new InvalidArgumentException("Requested quantity exceeds the available stock ({$availableQuantity}).");
            }
        }
    }
}
