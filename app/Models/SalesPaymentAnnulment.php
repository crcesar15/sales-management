<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class SalesPaymentAnnulment extends Model
{
    use LogsActivity;

    public const UPDATED_AT = null;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['sales_order_payment_id', 'cash_register_shift_id', 'actor_id', 'operation_id', 'mode', 'expected_version', 'reason'];

    /** @return BelongsTo<SalesOrderPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(SalesOrderPayment::class, 'sales_order_payment_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Scope-sensitive reason and receiving coordinates are shown through the guarded history, not the generic activity feed.
        return LogOptions::defaults()->logOnly(['sales_order_payment_id'])->logOnlyDirty()
            ->useLogName('sales_payment_annulment')->dontSubmitEmptyLogs();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expected_version' => 'integer'];
    }
}
