<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MonetaryAmount;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class SalesReceipt extends Model
{
    use LogsActivity;

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'operation_id',
        'operation_fingerprint',
        'sales_order_id',
        'user_id',
        'cash_register_shift_id',
        'receiving_store_id',
        'sales_order_payment_id',
        'payment_method',
        'received_amount',
        'settlement_rounding',
        'excess_amount',
        'monetary_precision',
        'effective_business_date',
        'effective_at',
        'registered_at',
        'tendered_amount',
        'change_amount',
        'reference',
        'confirmed_at',
    ];

    protected $hidden = ['operation_fingerprint'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(['operation_fingerprint'])
            ->logOnlyDirty()
            ->useLogName('sales_receipt')
            ->dontSubmitEmptyLogs();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'received_amount' => MonetaryAmount::class,
            'settlement_rounding' => MonetaryAmount::class,
            'excess_amount' => MonetaryAmount::class,
            'tendered_amount' => MonetaryAmount::class,
            'change_amount' => MonetaryAmount::class,
            'monetary_precision' => 'integer',
            'effective_business_date' => 'string',
            'effective_at' => 'immutable_datetime',
            'registered_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
        ];
    }
}
