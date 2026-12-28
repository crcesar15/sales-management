<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MonetaryAmount;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class SalesReceipt extends Model implements HasMedia
{
    use InteractsWithMedia;
    use LogsActivity;

    public const string PROOF_COLLECTION = 'proof';

    public const string PROOF_DISK = 'local';

    public const array PROOF_MIME_TYPES = ['image/jpeg', 'image/png', 'application/pdf'];

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = [
        'operation_id',
        'operation_fingerprint',
        'sales_order_id',
        'user_id',
        'cash_register_shift_id',
        'receiving_store_id',
        'sales_order_payment_id',
        'payment_method',
        'received_amount',
        'settlement_rounding',
        'excess_amount',
        'monetary_precision',
        'effective_business_date',
        'effective_at',
        'registered_at',
        'tendered_amount',
        'change_amount',
        'reference',
        'confirmed_at',
    ];

    protected $hidden = ['operation_fingerprint'];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PROOF_COLLECTION)
            ->useDisk(self::PROOF_DISK)
            ->storeConversionsOnDisk(self::PROOF_DISK)
            ->acceptsMimeTypes(self::PROOF_MIME_TYPES)
            ->singleFile();
    }

    public function proof(): ?Media
    {
        return $this->getMedia(self::PROOF_COLLECTION)->first(fn (Media $media): bool => $media->disk === self::PROOF_DISK);
    }

    /** @return BelongsTo<SalesOrderPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(SalesOrderPayment::class, 'sales_order_payment_id');
    }

    /** @return HasMany<SalesReceiptDocumentCorrection, $this> */
    public function documentCorrections(): HasMany
    {
        return $this->hasMany(SalesReceiptDocumentCorrection::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(['operation_fingerprint'])
            ->logOnlyDirty()
            ->useLogName('sales_receipt')
            ->dontSubmitEmptyLogs();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'received_amount' => MonetaryAmount::class,
            'settlement_rounding' => MonetaryAmount::class,
            'excess_amount' => MonetaryAmount::class,
            'tendered_amount' => MonetaryAmount::class,
            'change_amount' => MonetaryAmount::class,
            'monetary_precision' => 'integer',
            'effective_business_date' => 'string',
            'effective_at' => 'immutable_datetime',
            'registered_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
        ];
    }
}
