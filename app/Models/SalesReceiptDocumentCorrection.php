<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

final class SalesReceiptDocumentCorrection extends Model
{
    use LogsActivity;

    public const UPDATED_AT = null;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'sales_receipt_id',
        'cash_register_shift_id',
        'actor_id',
        'version',
        'operation_id',
        'operation_fingerprint',
        'reference',
        'reason',
        'proof_mime',
        'proof_data',
    ];

    protected $hidden = ['operation_id', 'operation_fingerprint', 'proof_mime', 'proof_data'];

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['sales_receipt_id', 'cash_register_shift_id', 'actor_id', 'version'])
            ->logOnlyDirty()
            ->useLogName('sales_receipt_document_correction')
            ->dontSubmitEmptyLogs();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'created_at' => 'immutable_datetime',
            'proof_data' => 'encrypted',
        ];
    }
}
