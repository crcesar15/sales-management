<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MonetaryAmount;
use App\Enums\CashRegisterShiftStatus;
use App\Support\QrClosureReview;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @phpstan-import-type QrAttestation from QrClosureReview
 *
 * @phpstan-type ClosureTiming 'on_time'|'late'|'unknown'
 * @phpstan-type ConfirmedQrReceipt array{
 *     receipt_id: int, sales_order_payment_id: int|null,
 *     received_amount: string, applied_amount: string|null, settlement_rounding: string, excess_amount: string,
 *     monetary_precision: int, confirmed_at: string
 * }
 * @phpstan-type ClosingSnapshot array{
 *     cash_sales_count: int, has_missing_receipt_evidence: bool, closure_timing?: ClosureTiming,
 *     exact: array{opening_balance: string, cash_sales: string, cash_in: string, cash_out: string, expected_closing: string},
 *     confirmed_qr_receipts?: list<ConfirmedQrReceipt>, qr_review?: QrAttestation
 * }
 *
 * @property ClosingSnapshot|null $closing_snapshot
 */
final class CashRegisterShift extends Model
{
    /** @use HasFactory<\Database\Factories\CashRegisterShiftFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'cash_register_id',
        'user_id',
        'status',
        'opening_balance',
        'opening_precision',
        'closing_balance',
        'expected_closing',
        'difference',
        'opened_at',
        'business_date',
        'business_timezone',
        'closed_at',
        'closed_by',
        'opening_notes',
        'closing_notes',
        'discrepancy_reason',
        'closing_snapshot',
    ];

    protected $hidden = ['closing_snapshot'];

    /** @return BelongsTo<CashRegister, $this> */
    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id');
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by')->withTrashed();
    }

    /** @return HasMany<CashRegisterMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(CashRegisterMovement::class, 'cash_register_shift_id');
    }

    /** @return HasMany<CashRegisterCorrection, $this> */
    public function corrections(): HasMany
    {
        return $this->hasMany(CashRegisterCorrection::class);
    }

    /** @return HasMany<SalesOrder, $this> */
    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    /** @return HasMany<SalesOrderPayment, $this> */
    public function salesOrderPayments(): HasMany
    {
        return $this->hasMany(SalesOrderPayment::class);
    }

    /** @return HasMany<SalesOrderCancellationReturn, $this> */
    public function cancellationReturns(): HasMany
    {
        return $this->hasMany(SalesOrderCancellationReturn::class);
    }

    /** @return array{business_date: string|null, business_timezone: string|null} */
    public function openingBusinessContext(): array
    {
        return [
            'business_date' => $this->business_date,
            'business_timezone' => $this->business_timezone,
        ];
    }

    /** @return ClosureTiming */
    public function committedClosureTiming(): string
    {
        return $this->closing_snapshot['closure_timing'] ?? 'unknown';
    }

    /** @return array{qr_review?: QrAttestation} */
    public function committedQrReview(): array
    {
        $review = $this->closing_snapshot['qr_review'] ?? null;

        return $review === null ? [] : ['qr_review' => $review];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(['closing_snapshot'])
            ->logOnlyDirty()
            ->useLogName('cash_register_shift')
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CashRegisterShiftStatus::class,
            'opening_balance' => MonetaryAmount::class,
            'opening_precision' => 'integer',
            'closing_snapshot' => 'array',
            'closing_balance' => MonetaryAmount::class,
            'expected_closing' => MonetaryAmount::class,
            'difference' => MonetaryAmount::class,
            'opened_at' => 'datetime',
            'business_date' => 'string',
            'closed_at' => 'datetime',
            'created_at' => 'datetime:Y-m-d H:i',
            'updated_at' => 'datetime:Y-m-d H:i',
        ];
    }
}
