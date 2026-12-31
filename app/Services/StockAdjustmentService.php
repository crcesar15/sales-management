<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AdjustmentReason;
use App\Enums\RolesEnum;
use App\Models\Batch;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class StockAdjustmentService
{
    /**
     * @param  array{store_id?: int|null, reason?: string|null, date_from?: string|null, date_to?: string|null}  $filters
     * @return LengthAwarePaginator<int, StockAdjustment>
     */
    public function list(array $filters, int $perPage, User $user): LengthAwarePaginator
    {
        $query = StockAdjustment::query()
            ->with([
                'productVariant.product.brand',
                'store' => fn ($store) => $store->withTrashed(),
                'user',
                'batch',
            ]);

        if (! $user->hasRole(RolesEnum::ADMIN->value)) {
            $query->where('user_id', $user->id);
        }

        $query->when($filters['store_id'] ?? null, fn ($q, $storeId) => $q->where('store_id', $storeId))
            ->when($filters['reason'] ?? null, fn ($q, $reason) => $q->where('reason', $reason))
            ->when($filters['date_from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', Carbon::parse($from, config('app.timezone'))->startOfDay()))
            ->when($filters['date_to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', Carbon::parse($to, config('app.timezone'))->endOfDay()))
            ->orderBy('created_at', 'desc');

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function apply(array $data, User $actor): StockAdjustment
    {
        return DB::transaction(function () use ($data, $actor): StockAdjustment {
            $variantId = (int) $data['product_variant_id'];
            $storeId = $data['store_id'];
            $delta = $data['quantity_change'];
            $reason = $data['reason'];

            $this->validateQuantityDirection($reason, $delta);

            if ($reason === AdjustmentReason::INITIAL_STOCK->value) {
                $store = $this->lockActiveStore($storeId);

                if ($store->opening_inventory_finalized_at !== null) {
                    throw new InvalidArgumentException('Opening inventory has already been finalized for this store.');
                }
            }

            $batch = $this->resolveBatch(
                batchId: $data['batch_id'] ?? null,
                variantId: $variantId,
                storeId: $storeId,
                delta: $delta,
                reason: $reason,
                expiryDate: $data['expiry_date'] ?? null,
                batchIdentifier: $data['batch_identifier'] ?? null,
                unitCost: isset($data['unit_cost']) ? (string) $data['unit_cost'] : null,
            );

            if ($delta < 0 && ($batch->remaining_quantity + $delta) < 0) {
                throw new InvalidArgumentException(
                    "Insufficient stock. Available: {$batch->remaining_quantity}, requested deduction: " . abs($delta) . '.'
                );
            }

            if (! $batch->wasRecentlyCreated) {
                $batch->increment('remaining_quantity', $delta);
            }

            $batch->refresh();
            if ($batch->remaining_quantity === 0) {
                $batch->update(['status' => 'closed']);
            }

            $adjustment = StockAdjustment::create([
                'product_variant_id' => $variantId,
                'store_id' => $storeId,
                'user_id' => $actor->id,
                'batch_id' => $batch->id,
                'quantity_change' => $delta,
                'reason' => $data['reason'],
                'notes' => $data['notes'] ?? null,
            ]);

            $variant = ProductVariant::find($variantId);

            if ($variant === null) {
                throw new InvalidArgumentException("Product variant ID {$variantId} not found.");
            }

            $variant->recalculateStock();

            activity()
                ->causedBy($actor)
                ->performedOn($adjustment)
                ->withProperties([
                    'reason' => $data['reason'],
                    'delta' => $delta,
                    'batch_id' => $batch->id,
                ])
                ->log('created');

            return $adjustment->load(['productVariant.product.brand', 'store', 'user', 'batch']);
        });
    }

    public function finalizeOpeningInventory(Store $store, User $actor): Store
    {
        return DB::transaction(function () use ($store, $actor): Store {
            $store = $this->lockActiveStore($store->id);

            if ($store->opening_inventory_finalized_at !== null) {
                throw new InvalidArgumentException('Opening inventory has already been finalized for this store.');
            }

            $finalizedAt = now();
            $store->forceFill(['opening_inventory_finalized_at' => $finalizedAt])->save();

            activity('store')
                ->performedOn($store)
                ->causedBy($actor)
                ->withProperties(['opening_inventory_finalized_at' => $finalizedAt->toISOString()])
                ->log('opening_inventory_finalized');

            return $store;
        });
    }

    public function getDetail(StockAdjustment $adjustment): StockAdjustment
    {
        return $adjustment->load([
            'productVariant.product.brand',
            'productVariant.values.option',
            'store',
            'user',
            'batch',
        ]);
    }

    private function lockActiveStore(int $storeId): Store
    {
        $store = Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail();

        if ($store->status !== 'active') {
            throw new InvalidArgumentException('The selected store must be active.');
        }

        return $store;
    }

    private function resolveBatch(
        ?int $batchId,
        int $variantId,
        int $storeId,
        int $delta,
        string $reason,
        ?string $expiryDate = null,
        ?string $batchIdentifier = null,
        ?string $unitCost = null,
    ): Batch {
        if ($reason === AdjustmentReason::INITIAL_STOCK->value) {
            if ($batchId !== null) {
                throw new InvalidArgumentException('Initial stock must create a new batch.');
            }

            return Batch::create([
                'product_variant_id' => $variantId,
                'reception_order_id' => null,
                'store_id' => $storeId,
                'unit_cost' => $unitCost,
                'cost_source' => 'opening_inventory',
                'expiry_date' => $expiryDate,
                'batch_identifier' => $batchIdentifier,
                'initial_quantity' => $delta,
                'remaining_quantity' => $delta,
                'missing_quantity' => 0,
                'sold_quantity' => 0,
                'transferred_quantity' => 0,
                'status' => 'active',
            ]);
        }

        if ($batchId === null) {
            throw new InvalidArgumentException('A batch must be explicitly selected.');
        }

        $batch = Batch::query()
            ->where('id', $batchId)
            ->where('product_variant_id', $variantId)
            ->where('store_id', $storeId)
            ->whereHas('store', fn ($store) => $store->where('status', 'active'))
            ->active()
            ->lockForUpdate()
            ->first();

        if ($batch === null) {
            throw new InvalidArgumentException('The selected batch is unavailable for this product and store.');
        }

        return $batch;
    }

    private function validateQuantityDirection(string $reason, int $delta): void
    {
        if ($reason === AdjustmentReason::INITIAL_STOCK->value && $delta <= 0) {
            throw new InvalidArgumentException('Initial stock quantity must be greater than zero.');
        }

        if (in_array($reason, [AdjustmentReason::ROBBERY->value, AdjustmentReason::EXPIRY->value, AdjustmentReason::DAMAGE->value], true) && $delta >= 0) {
            throw new InvalidArgumentException('Quantity must be negative for this adjustment reason.');
        }
    }
}
