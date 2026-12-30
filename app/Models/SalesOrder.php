<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MonetaryAmount;
use App\Enums\DiscountType;
use App\Enums\SalesOrderOrigin;
use App\Enums\SalesOrderPaymentStatus;
use App\Enums\SalesOrderStatus;
use Brick\Math\BigDecimal;
use Database\Factories\SalesOrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use LogicException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class SalesOrder extends Model
{
    /** @use HasFactory<SalesOrderFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'customer_id',
        'user_id',
        'store_id',
        'cash_register_shift_id',
        'fulfilled_by',
        'status',
        'payment_status',
        'discount_type',
        'discount_value',
        'sub_total',
        'discount',
        'tax_amount',
        'total',
        'monetary_precision',
        'tax_rate_snapshot',
        'token',
        'notes',
        'validated_at',
        'fulfilled_at',
        'completed_at',
        'paid_at',
        'cancelled_at',
        'cancelled_by',
        'cancellation_cashier_status',
        'cancellation_reason',
    ];

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return BelongsTo<CashRegisterShift, $this> */
    public function cashRegisterShift(): BelongsTo
    {
        return $this->belongsTo(CashRegisterShift::class);
    }

    /** @return BelongsTo<User, $this> */
    public function fulfiller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fulfilled_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }

    /** @return HasMany<SalesOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    /** @return HasMany<SalesOrderPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SalesOrderPayment::class);
    }

    /** @return HasMany<SalesReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(SalesReceipt::class);
    }

    /** @return HasOne<SalesOrderCancellationReturn, $this> */
    public function cancellationReturn(): HasOne
    {
        return $this->hasOne(SalesOrderCancellationReturn::class);
    }

    /** @return HasMany<ReceiptReassignment, $this> */
    public function incomingReceiptReassignments(): HasMany
    {
        return $this->hasMany(ReceiptReassignment::class, 'target_sales_order_id');
    }

    /** @return HasMany<ReceiptReassignment, $this> */
    public function outgoingReceiptReassignments(): HasMany
    {
        return $this->hasMany(ReceiptReassignment::class, 'source_sales_order_id');
    }

    public function hasAnnulledPosPayment(): bool
    {
        return $this->origin === SalesOrderOrigin::POS && $this->payments()->whereHas('annulment')->exists();
    }

    public function exactAppliedAmount(): BigDecimal
    {
        $this->loadMissing(['payments.reassignment', 'payments.annulment', 'payments.supersededByReplacement', 'incomingReceiptReassignments.receipt']);

        $amount = BigDecimal::zero();
        foreach ($this->payments as $payment) {
            if ($payment->reassignment === null && $payment->annulment === null && $payment->supersededByReplacement === null) {
                $amount = $amount->plus($payment->amount ?? throw new LogicException('A payment is missing its applied amount.'));
            }
        }
        foreach ($this->incomingReceiptReassignments as $application) {
            $amount = $amount->plus($application->receipt->amount ?? throw new LogicException('An application is missing its receipt amount.'));
        }

        return $amount;
    }

    public function exactOutstandingBalance(?BigDecimal $appliedAmount = null): BigDecimal
    {
        $zero = BigDecimal::of('0.00');
        if ($this->status === SalesOrderStatus::CANCELLED) {
            return $zero;
        }

        $total = $this->total ?? throw new LogicException('An order total is required to calculate its balance.');
        $balance = BigDecimal::of($total)->minus($appliedAmount ?? $this->exactAppliedAmount());

        return $balance->isPositive() ? $balance : $zero;
    }

    /** @return HasMany<CustomerReceivableEntry, $this> */
    public function receivableEntries(): HasMany
    {
        return $this->hasMany(CustomerReceivableEntry::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeStatus(Builder $query, string $status): void
    {
        $query->where('status', $status);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->useLogName('sales_order')
            ->dontSubmitEmptyLogs();
    }

    protected static function booted(): void
    {
        self::creating(function (self $order): void {
            $order->token = (string) Str::uuid();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SalesOrderStatus::class,
            'origin' => SalesOrderOrigin::class,
            'payment_status' => SalesOrderPaymentStatus::class,
            'discount_type' => DiscountType::class,
            'discount_value' => MonetaryAmount::class,
            'sub_total' => MonetaryAmount::class,
            'discount' => MonetaryAmount::class,
            'tax_amount' => MonetaryAmount::class,
            'total' => MonetaryAmount::class,
            'monetary_precision' => 'integer',
            'tax_rate_snapshot' => 'string',
            'created_at' => 'datetime:Y-m-d H:i',
            'updated_at' => 'datetime:Y-m-d H:i',
            'validated_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'completed_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }
}
