<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\CatalogFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class Catalog extends Model
{
    /** @use HasFactory<CatalogFactory> */
    use HasFactory;

    use LogsActivity;

    protected $table = 'catalog';

    protected $fillable = [
        'vendor_id',
        'product_variant_id',
        'unit_id',
        'price',
        'is_outdated',
        'payment_terms',
        'details',
        'status',
        'minimum_order_quantity',
        'lead_time_days',
    ];

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /** @return BelongsTo<ProductVariantUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductVariantUnit::class, 'unit_id');
    }

    /** @return BelongsTo<ProductVariantUnit, $this> */
    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(ProductVariantUnit::class, 'unit_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function renewPrice(CarbonImmutable $confirmed): void
    {
        $this->forceFill([
            'is_outdated' => false,
            'price_confirmed_at' => $confirmed->utc(),
            'price_expires_at' => $confirmed->startOfDay()->addDays(60)->startOfDay()->utc(),
        ]);
    }

    /** @return 'current'|'unverified'|'outdated' */
    public function priceValidity(): string
    {
        if ($this->is_outdated || ($this->price_expires_at !== null && $this->price_expires_at->lte(now()))) {
            return 'outdated';
        }

        return $this->price_confirmed_at === null || $this->price_expires_at === null ? 'unverified' : 'current';
    }

    public function canSupplyCurrentPrice(): bool
    {
        return $this->priceValidity() === 'current' && $this->status === 'active' && $this->vendor?->status === 'active'
            && ($this->unit_id === null || ($this->unit?->type === 'purchase' && $this->unit->status === 'active'));
    }

    /** @param Builder<self> $query */
    public function scopeWithoutCurrentPrice(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->where('is_outdated', true)
            ->orWhereNull('price_confirmed_at')->orWhereNull('price_expires_at')->orWhere('price_expires_at', '<=', now()->utc()));
    }

    /** @return array{validity_status: 'current'|'unverified'|'outdated', is_outdated: bool, price_confirmed_at: string|null, price_expires_at: string|null} */
    public function priceValidityDetails(): array
    {
        $validity = $this->priceValidity();

        return [
            'validity_status' => $validity,
            'is_outdated' => $validity === 'outdated',
            'price_confirmed_at' => $this->price_confirmed_at?->toISOString(),
            'price_expires_at' => $this->price_expires_at?->toISOString(),
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnly(['price_confirmed_at', 'price_expires_at'])
            ->logOnlyDirty()
            ->useLogName('catalog')
            ->dontSubmitEmptyLogs();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_outdated' => 'boolean',
            'price' => 'decimal:2',
            'price_confirmed_at' => 'immutable_datetime',
            'price_expires_at' => 'immutable_datetime',
            'minimum_order_quantity' => 'integer',
            'lead_time_days' => 'integer',
        ];
    }
}
