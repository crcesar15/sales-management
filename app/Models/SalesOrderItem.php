<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MonetaryAmount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class SalesOrderItem extends Model
{
    /** @use HasFactory<\Database\Factories\SalesOrderItemFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'sales_order_id',
        'product_variant_id',
        'sale_unit_id',
        'quantity',
        'unit_price',
        'line_discount',
        'conversion_factor',
        'line_total',
        'net_sales_amount',
    ];

    /** @return BelongsTo<SalesOrder, $this> */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /** @return BelongsTo<ProductVariantUnit, $this> */
    public function saleUnit(): BelongsTo
    {
        return $this->belongsTo(ProductVariantUnit::class, 'sale_unit_id');
    }

    /** @return HasMany<SalesOrderStockAllocation, $this> */
    public function stockAllocations(): HasMany
    {
        return $this->hasMany(SalesOrderStockAllocation::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->useLogName('sales_order_item')
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price' => MonetaryAmount::class,
            'line_discount' => MonetaryAmount::class,
            'conversion_factor' => 'integer',
            'line_total' => MonetaryAmount::class,
            'net_sales_amount' => MonetaryAmount::class,
            'created_at' => 'datetime:Y-m-d H:i',
            'updated_at' => 'datetime:Y-m-d H:i',
        ];
    }
}
