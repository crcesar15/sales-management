<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property-read Pivots\CatalogPivot $pivot
 */
final class Vendor extends Model
{
    /** @use HasFactory<VendorFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'fullname',
        'email',
        'phone',
        'address',
        'details',
        'status',
        'additional_contacts',
        'meta',
    ];

    protected $hidden = ['fullname_key'];

    /** @return BelongsToMany<ProductVariant, $this, Pivot>*/
    public function variants(): BelongsToMany
    {
        return $this->belongsToMany(ProductVariant::class, 'catalog', 'vendor_id', 'product_variant_id')
            ->withTimestamps()
            ->withPivot('price', 'payment_terms', 'details', 'status', 'unit_id', 'minimum_order_quantity', 'lead_time_days');
    }

    /** @return HasMany<PurchaseOrder, $this>*/
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /** @return HasMany<ReceptionOrder, $this>*/
    public function receptionOrders(): HasMany
    {
        return $this->hasMany(ReceptionOrder::class);
    }

    public function hasPurchaseOrders(): bool
    {
        return $this->purchaseOrders()->exists();
    }

    public function hasCatalogEntries(): bool
    {
        return $this->variants()->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->useLogName('vendor')
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'additional_contacts' => 'array',
            'meta' => 'array',
            'created_at' => 'datetime:Y-m-d H:i',
            'updated_at' => 'datetime:Y-m-d H:i',
        ];
    }
}
