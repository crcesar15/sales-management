<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MonetaryAmount;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class SalesOrderPayment extends Model
{
    /** @use HasFactory<\Database\Factories\SalesOrderPaymentFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'sales_order_id',
        'user_id',
        'cash_register_shift_id',
        'payment_method',
        'amount',
        'tendered_amount',
        'change_amount',
        'monetary_precision',
        'received_amount',
        'settlement_rounding',
        'excess_amount',
        'reference',
    ];

    /** @return BelongsTo<SalesOrder, $this> */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<CashRegisterShift, $this> */
    public function cashRegisterShift(): BelongsTo
    {
        return $this->belongsTo(CashRegisterShift::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->useLogName('sales_order_payment')
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'amount' => MonetaryAmount::class,
            'tendered_amount' => MonetaryAmount::class,
            'change_amount' => MonetaryAmount::class,
            'monetary_precision' => 'integer',
            'received_amount' => MonetaryAmount::class,
            'settlement_rounding' => MonetaryAmount::class,
            'excess_amount' => MonetaryAmount::class,
            'created_at' => 'datetime:Y-m-d H:i',
            'updated_at' => 'datetime:Y-m-d H:i',
        ];
    }
}
