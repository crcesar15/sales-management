<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MonetaryAmount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class SalesOrderCancellationReturn extends Model
{
    use LogsActivity;

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'operation_id',
        'user_id',
        'store_id',
        'cash_register_shift_id',
        'cash_amount',
        'qr_amount',
        'reason',
        'recorded_at',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()
            ->useLogName('sales_order_cancellation_return')->dontSubmitEmptyLogs();
    }

    protected static function booted(): void
    {
        $rejectMutation = static function (): never {
            throw new LogicException('Cancellation return evidence is immutable.');
        };
        self::updating($rejectMutation);
        self::deleting($rejectMutation);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cash_amount' => MonetaryAmount::class,
            'qr_amount' => MonetaryAmount::class,
            'recorded_at' => 'immutable_datetime',
        ];
    }
}
