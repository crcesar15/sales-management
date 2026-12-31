<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SalesOrderStatus;
use App\Models\StockTransfer;
use App\Models\Store;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

final class StoreRetirementGuard
{
    public function ensureCanRetire(Store $store): void
    {
        if ($store->batches()->where('remaining_quantity', '>', 0)->exists()) {
            throw new InvalidArgumentException('The store still has registered stock.');
        }

        if ($store->receptionOrders()->where('status', 'pending')->exists()) {
            throw new InvalidArgumentException('The store still has pending receptions.');
        }

        if ($this->hasUnresolvedTransfer($store)) {
            throw new InvalidArgumentException('The store still has unresolved stock transfers.');
        }

        if ($store->cashRegisters()->has('currentShift')->exists()) {
            throw new InvalidArgumentException('The store still has open cash register shifts.');
        }

        if ($store->salesOrders()->whereIn('status', [SalesOrderStatus::DRAFT, SalesOrderStatus::VALIDATED])->exists()) {
            throw new InvalidArgumentException('The store still has unfinished sales or quotations.');
        }
    }

    private function hasUnresolvedTransfer(Store $store): bool
    {
        return StockTransfer::query()
            ->where(fn (Builder $query) => $query->where('from_store_id', $store->id)->orWhere('to_store_id', $store->id))
            ->where(function (Builder $query): void {
                // A received transfer has not yet posted stock. Legacy completion posts only the received quantity.
                $query->whereNotIn('status', ['completed', 'cancelled'])
                    ->orWhere(fn (Builder $query) => $query->where('status', 'completed')
                        ->whereHas('items', fn (Builder $items) => $items->whereColumn('quantity_sent', '>', 'quantity_received')));
            })
            ->exists();
    }
}
