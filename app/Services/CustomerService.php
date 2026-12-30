<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Customer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class CustomerService
{
    /**
     * Whitelist of user-facing sort keys mapped to real DB columns.
     * Unknown keys fall back to a safe default column.
     */
    private const SORT_COLUMN_MAP = [
        'first_name' => 'first_name',
        'last_name' => 'last_name',
        'email' => 'email',
        'phone' => 'phone',
        'tax_id' => 'tax_id',
        'tax_id_name' => 'tax_id_name',
        'status' => 'status',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    /**
     * @return LengthAwarePaginator<int, Customer>
     */
    public function list(
        string $status = 'all',
        string $orderBy = 'tax_id_name',
        string $orderDirection = 'asc',
        int $perPage = 20,
        ?string $filter = null,
        bool $allowArchived = false,
    ): LengthAwarePaginator {
        $archived = $allowArchived && $status === 'archived';
        $sortColumn = self::SORT_COLUMN_MAP[$orderBy] ?? 'created_at';
        $direction = mb_strtolower($orderDirection) === 'desc' ? 'desc' : 'asc';

        return Customer::query()
            ->when(
                $filter !== null && $filter !== '',
                fn ($q) => $q->search((string) $filter)
            )
            ->when($archived, fn ($q) => $q->onlyTrashed())
            ->when(! $archived && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->withCount('salesOrders')
            ->orderBy($sortColumn, $direction)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Customer
    {
        return DB::transaction(function () use ($data): Customer {
            return Customer::create($data);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data): Customer {
            $lockedCustomer = $this->lockCustomer($customer);
            $lockedCustomer->update($data);

            return $lockedCustomer;
        });
    }

    public function delete(Customer $customer): void
    {
        DB::transaction(fn () => $this->lockCustomer($customer)->delete());
    }

    public function restore(Customer $customer): void
    {
        DB::transaction(function () use ($customer): void {
            $lockedCustomer = $this->lockCustomer($customer, withTrashed: true);
            if ($lockedCustomer->trashed()) {
                $lockedCustomer->restore();
            }
        });
    }

    /**
     * Search for POS: returns matching customers for a search term.
     *
     * @return LengthAwarePaginator<int, Customer>
     */
    public function search(string $term, int $perPage = 20): LengthAwarePaginator
    {
        return Customer::query()
            ->where('status', 'active')
            ->search($term)
            ->orderBy('first_name')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Find a customer by exact tax_id match.
     */
    public function findByTaxId(string $taxId): ?Customer
    {
        return Customer::query()
            ->where('tax_id', $taxId)
            ->first();
    }

    public function isTaxIdAvailable(string $taxId): bool
    {
        return ! Customer::withTrashed()->where('tax_id', $taxId)->exists();
    }

    private function lockCustomer(Customer $customer, bool $withTrashed = false): Customer
    {
        $lockedCustomer = Customer::withTrashed()->lockForUpdate()->findOrFail($customer->id);
        if (! $withTrashed && $lockedCustomer->trashed()) {
            throw (new ModelNotFoundException)->setModel(Customer::class, [$lockedCustomer->id]);
        }

        return $lockedCustomer;
    }
}
