<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Catalog;
use App\Models\ReplacementCostEvent;
use App\Models\Vendor;
use App\Support\VendorNameKey;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class VendorService
{
    /**
     * Whitelist of user-facing sort keys mapped to real DB columns.
     * Unknown keys fall back to a safe default column.
     */
    private const SORT_COLUMN_MAP = [
        'fullname' => 'fullname',
        'email' => 'email',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    /**
     * @return LengthAwarePaginator<int, Vendor>
     */
    public function list(
        string $status = 'all',
        string $orderBy = 'fullname',
        string $orderDirection = 'asc',
        int $perPage = 20,
        ?string $filter = null,
    ): LengthAwarePaginator {
        $sortColumn = self::SORT_COLUMN_MAP[$orderBy] ?? 'created_at';
        $direction = mb_strtolower($orderDirection) === 'desc' ? 'desc' : 'asc';

        return Vendor::query()
            ->when(
                $filter !== null && $filter !== '',
                fn ($q) => $q->where(function ($q) use ($filter): void {
                    $q->where('fullname', 'like', "%{$filter}%")
                        ->orWhere('email', 'like', "%{$filter}%");
                })
            )
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->withCount(['variants', 'purchaseOrders'])
            ->orderBy($sortColumn, $direction)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Vendor
    {
        return $this->save($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Vendor $vendor, array $data): Vendor
    {
        return $this->save($data, $vendor);
    }

    public function delete(Vendor $vendor): void
    {
        DB::transaction(function () use ($vendor): void {
            if ($vendor->hasPurchaseOrders()) {
                throw new InvalidArgumentException('Cannot delete vendor: it has associated purchase orders.');
            }
            if ($vendor->receptionOrders()->exists()) {
                throw new InvalidArgumentException('Cannot delete vendor: it has associated reception orders.');
            }
            if (Catalog::query()->whereBelongsTo($vendor)->exists()) {
                throw new InvalidArgumentException('Cannot delete vendor: it has associated catalog entries.');
            }
            if (ReplacementCostEvent::query()->where('vendor_id', $vendor->id)
                ->where(fn ($query) => $query->whereNotNull('purchase_order_id')->orWhereNotNull('purchase_order_item_id'))
                ->exists()
            ) {
                throw new InvalidArgumentException('Cannot delete vendor: it has associated purchase history.');
            }

            $vendor->delete();
        });
    }

    /** @param array<string, mixed> $data */
    private function save(array $data, ?Vendor $existing = null): Vendor
    {
        try {
            $key = VendorNameKey::fromName((string) $data['fullname']);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['fullname' => __('The supplier name must be valid UTF-8.')]);
        }

        $this->ensureFullnameAvailable($key, $existing);

        try {
            return DB::transaction(function () use ($data, $key, $existing): Vendor {
                // Read the latest attributes so Eloquent computes both dirty fields against the same row.
                $vendor = $existing === null
                    ? new Vendor
                    : Vendor::query()->lockForUpdate()->findOrFail($existing->id);
                $vendor->fill($data)->setAttribute('fullname_key', $key)->save();

                return $vendor;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if ($exception->index === 'vendors_fullname_key_unique'
                || ($exception->errorInfo[2] ?? null) === 'UNIQUE constraint failed: vendors.fullname_key') {
                throw $this->duplicateFullname();
            }

            throw $exception;
        }
    }

    private function ensureFullnameAvailable(string $key, ?Vendor $existing): void
    {
        $vendors = Vendor::query()->when($existing !== null, fn ($query) => $query->whereKeyNot($existing));

        if ((clone $vendors)->where('fullname_key', $key)->exists()) {
            throw $this->duplicateFullname();
        }

        // Legacy rows reserve their names without a backfill or a choice of a duplicate winner.
        foreach ($vendors->whereNull('fullname_key')->select(['id', 'fullname'])->lazyById() as $vendor) {
            if (VendorNameKey::fromName($vendor->fullname) === $key) {
                throw $this->duplicateFullname();
            }
        }
    }

    private function duplicateFullname(): ValidationException
    {
        return ValidationException::withMessages(['fullname' => __('This supplier name is already reserved.')]);
    }
}
