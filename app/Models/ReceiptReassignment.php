<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Contracts\Activity;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class ReceiptReassignment extends Model
{
    use LogsActivity;

    public const UPDATED_AT = null;

    protected $fillable = ['receipt_id', 'source_sales_order_id', 'target_sales_order_id', 'actor_id', 'reason'];

    /** @return BelongsTo<SalesOrderPayment, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(SalesOrderPayment::class, 'receipt_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()
            ->useLogName('sales_receipt_correction')->setDescriptionForEvent(fn (string $event): string => $event === 'created' ? 'Sales receipt reassigned' : $event)
            ->dontSubmitEmptyLogs();
    }

    public function tapActivity(Activity $activity): void
    {
        $activity->causer()->associate(User::withTrashed()->findOrFail($this->actor_id));
    }
}
