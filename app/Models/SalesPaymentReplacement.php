<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class SalesPaymentReplacement extends Model
{
    use LogsActivity;

    public const UPDATED_AT = null;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'root_payment_id', 'predecessor_payment_id', 'replacement_payment_id', 'sales_receipt_id',
        'cash_register_shift_id', 'actor_id', 'operation_id', 'version', 'mode', 'reason', 'evidence',
    ];

    protected $hidden = ['reason', 'evidence'];

    /** @return BelongsTo<SalesOrderPayment, $this> */
    public function rootPayment(): BelongsTo
    {
        return $this->belongsTo(SalesOrderPayment::class, 'root_payment_id');
    }

    /** @return BelongsTo<SalesOrderPayment, $this> */
    public function predecessorPayment(): BelongsTo
    {
        return $this->belongsTo(SalesOrderPayment::class, 'predecessor_payment_id');
    }

    /** @return BelongsTo<SalesReceipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(SalesReceipt::class, 'sales_receipt_id');
    }

    /** @return BelongsTo<SalesOrderPayment, $this> */
    public function replacementPayment(): BelongsTo
    {
        return $this->belongsTo(SalesOrderPayment::class, 'replacement_payment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['root_payment_id', 'version'])->logOnlyDirty()
            ->useLogName('sales_payment_replacement')->dontSubmitEmptyLogs();
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Payment replacement history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Payment replacement history is immutable.'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer', 'evidence' => 'encrypted'];
    }
}
