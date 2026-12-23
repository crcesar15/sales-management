<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\BusinessClock;
use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** @property string|null $unit_cost */
final class Batch extends Model
{
    /** @use HasFactory<BatchFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'product_variant_id',
        'reception_order_id',
        'reception_order_batch_allocation_id',
        'store_id',
        'unit_cost',
        'cost_source',
        'source_batch_id',
        'expiry_date',
        'batch_identifier',
        'initial_quantity',
        'remaining_quantity',
        'missing_quantity',
        'sold_quantity',
        'transferred_quantity',
        'status',
    ];

    protected $appends = ['expiry_status'];

    protected $hidden = ['unit_cost'];

    /** @return BelongsTo<self, $this> */
    public function sourceBatch(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_batch_id');
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /** @return BelongsTo<ReceptionOrder, $this> */
    public function receptionOrder(): BelongsTo
    {
        return $this->belongsTo(ReceptionOrder::class);
    }

    /** @return BelongsTo<ReceptionOrderBatchAllocation, $this> */
    public function receptionOrderBatchAllocation(): BelongsTo
    {
        return $this->belongsTo(ReceptionOrderBatchAllocation::class);
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return HasMany<StockAdjustment, $this> */
    public function stockAdjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class);
    }

    // ─── Scopes ──────────────────────────────────────────────────────────────────

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active');
    }

    /** @param  Builder<self>  $query */
    public function scopeFulfillableAt(Builder $query, int $storeId): void
    {
        $query->where('store_id', $storeId)
            ->active()
            ->where('remaining_quantity', '>', 0)
            ->withinExpiry();
    }

    /** @param Builder<self> $query */
    public function scopeWithinExpiry(Builder $query, ?string $date = null): void
    {
        $date ??= app(BusinessClock::class)->localNow()->toDateString();
        $query->whereNull('expiry_transition_version')
            ->where(fn (Builder $query) => $query->whereNull('expiry_date')->orWhere('expiry_date', '>=', $date));
    }

    /** @param Builder<self> $query */
    public function scopeExpiredOn(Builder $query, string $date): void
    {
        $query->where(fn (Builder $query) => $query->whereNotNull('expiry_transition_version')->orWhere('expiry_date', '<', $date));
    }

    public function isExpiredOn(string $date): bool
    {
        return $this->expiry_transition_version !== null || ($this->expiry_date !== null && $this->expiry_date->toDateString() < $date);
    }

    /** @param  Builder<self>  $query */
    public function scopeFefo(Builder $query): void
    {
        $query->orderByRaw('expiry_date IS NULL')
            ->orderBy('expiry_date')
            ->orderBy('created_at');
    }

    /**
     * Batches available for FEFO consumption.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAvailable(Builder $query, int $variantId, int $storeId): Builder
    {
        return $query->where('product_variant_id', $variantId)
            ->fulfillableAt($storeId)
            ->fefo();
    }

    /**
     * Batches expiring within the given number of days.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeExpiringSoon(Builder $query, int $days): Builder
    {
        $today = app(BusinessClock::class)->localNow();

        return $query->where(fn (Builder $query) => $query->expiredOn($today->toDateString())
            ->orWhere('expiry_date', '<', $today->addDays($days + 1)->toDateString()))->active();
    }

    // ─── Activity Log ────────────────────────────────────────────────────────────

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnly(['expiry_transition_version'])
            ->logExcept(['unit_cost'])
            ->logOnlyDirty()
            ->useLogName('batch')
            ->dontSubmitEmptyLogs();
    }

    protected static function booted(): void
    {
        self::updating(function (self $batch): void {
            if ($batch->isDirty('expiry_date')) {
                // A recorded correction replaces the date on which the rollback evidence was based.
                $batch->expiry_transition_version = null;
            }
        });
    }

    // ─── Accessors ───────────────────────────────────────────────────────────────

    /**
     * Returns 'ok', 'expiring_soon', 'expired', or null (no expiry date).
     *
     * @return Attribute<string|null, void>
     */
    protected function expiryStatus(): Attribute
    {
        return Attribute::get(function (): ?string {
            $today = app(BusinessClock::class)->localNow();
            if ($this->isExpiredOn($today->toDateString())) {
                return 'expired';
            }

            $date = $this->expiry_date;

            if ($date === null) {
                return null;
            }

            $threshold = (int) Setting::get('expiry_alert_days', 30);

            if ($date->toDateString() <= $today->addDays($threshold)->toDateString()) {
                return 'expiring_soon';
            }

            return 'ok';
        });
    }

    // ─── Casts ───────────────────────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_cost' => 'decimal:12',
            'expiry_date' => 'date',
            'expiry_transition_version' => 'integer',
            'created_at' => 'datetime:Y-m-d H:i',
            'updated_at' => 'datetime:Y-m-d H:i',
        ];
    }
}
