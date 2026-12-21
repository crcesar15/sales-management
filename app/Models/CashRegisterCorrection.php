<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MonetaryAmount;
use App\Enums\CashMovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class CashRegisterCorrection extends Model
{
    use LogsActivity;

    protected $fillable = [
        'movement_id',
        'previous_id',
        'actor_id',
        'request_id',
        'request_hash',
        'mode',
        'action',
        'type',
        'amount',
        'reason',
        'original_precision',
        'precision_evidence',
    ];

    protected $hidden = ['request_id', 'request_hash'];

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(['request_id', 'request_hash'])
            ->logOnlyDirty()
            ->useLogName('cash_register_correction')
            ->dontSubmitEmptyLogs();
    }

    protected static function booted(): void
    {
        self::updating(self::rejectMutation(...));
        self::deleting(self::rejectMutation(...));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => MonetaryAmount::class,
            'type' => CashMovementType::class,
            'original_precision' => 'integer',
        ];
    }

    private static function rejectMutation(): never
    {
        throw new LogicException('Cash register corrections are append-only.');
    }
}
