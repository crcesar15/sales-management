<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Contracts\Activity;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity as ActivityModel;
use Spatie\Activitylog\Traits\LogsActivity;

final class ReceiptReassignment extends Model
{
    use LogsActivity;

    public const UPDATED_AT = null;

    protected $fillable = ['receipt_id', 'source_sales_order_id', 'target_sales_order_id', 'actor_id', 'reason'];

    /** @var array<string, int|string> */
    private array $openContext = [];

    /** @param array<string, int|string> $context */
    public function recordOpenContext(array $context): void
    {
        $this->openContext = $context;
    }

    public function hasOpenMarker(int $shiftId, int $physicalReceiptId): bool
    {
        $activities = $this->activities()->where('log_name', 'sales_receipt_correction')->where('event', 'created')->limit(2)->get();
        $activity = $activities->count() === 1 ? $activities->first() : null;

        return $activity instanceof ActivityModel && $activity->properties !== null
            && $activity->getExtraProperty('mode') === 'open'
            && $activity->getExtraProperty('cash_register_shift_id') === $shiftId
            && $activity->getExtraProperty('sales_receipt_id') === $physicalReceiptId;
    }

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
        if ($this->openContext !== [] && $activity instanceof ActivityModel) {
            $activity->properties = ($activity->properties ?? collect([]))->merge(['mode' => 'open', ...$this->openContext]);
        }
    }
}
