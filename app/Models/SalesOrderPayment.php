<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MonetaryAmount;
use App\Enums\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class SalesOrderPayment extends Model
{
    /** @use HasFactory<\Database\Factories\SalesOrderPaymentFactory> */
    use HasFactory;

    use LogsActivity;

    public const array COLLECTION_METHODS = [PaymentMethod::CASH->value, PaymentMethod::QR->value];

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
        'effective_at',
        'effective_business_date',
        'receiving_store_id',
    ];

    /** @return BelongsTo<SalesOrder, $this> */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<Store, $this> */
    public function receivingStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'receiving_store_id')->withTrashed();
    }

    /** @return BelongsTo<CashRegisterShift, $this> */
    public function cashRegisterShift(): BelongsTo
    {
        return $this->belongsTo(CashRegisterShift::class);
    }

    /** @return HasOne<SalesReceipt, $this> */
    public function collectionReceipt(): HasOne
    {
        return $this->hasOne(SalesReceipt::class);
    }

    /** @return HasOne<ReceiptReassignment, $this> */
    public function reassignment(): HasOne
    {
        return $this->hasOne(ReceiptReassignment::class, 'receipt_id');
    }

    /** @return HasOne<SalesPaymentAnnulment, $this> */
    public function annulment(): HasOne
    {
        return $this->hasOne(SalesPaymentAnnulment::class);
    }

    /** @return HasOne<SalesPaymentReplacement, $this> */
    public function supersededByReplacement(): HasOne
    {
        return $this->hasOne(SalesPaymentReplacement::class, 'predecessor_payment_id');
    }

    /** @return HasOne<SalesPaymentReplacement, $this> */
    public function introducedByReplacement(): HasOne
    {
        return $this->hasOne(SalesPaymentReplacement::class, 'replacement_payment_id');
    }

    /** @return HasOne<SalesPaymentReplacement, $this> */
    public function latestAmountReplacement(): HasOne
    {
        return $this->hasOne(SalesPaymentReplacement::class, 'root_payment_id')->ofMany('version', 'max');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->useLogName('sales_order_payment')
            ->dontSubmitEmptyLogs();
    }

    /** @return Attribute<CarbonImmutable|null, mixed> */
    protected function effectiveAt(): Attribute
    {
        return Attribute::make(set: fn (mixed $value): ?string => $value === null
            ? null
            : $this->asDateTime($value)->setTimezone((string) config('app.timezone', 'UTC'))->format('Y-m-d H:i:s.u'));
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
            'effective_at' => 'immutable_datetime',
            'effective_business_date' => 'string',
            'created_at' => 'datetime:Y-m-d H:i',
            'updated_at' => 'datetime:Y-m-d H:i',
        ];
    }
}
