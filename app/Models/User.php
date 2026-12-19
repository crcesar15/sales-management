<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserLocale;
use App\Enums\UserTheme;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

final class User extends Authenticatable
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory>*/
    use HasFactory;

    use HasRoles;
    use LogsActivity {
        attributeValuesToBeLogged as private activityAttributeValues;
    }
    use Notifiable;
    use SoftDeletes;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'username',
        'phone',
        'status',
        'date_of_birth',
        'additional_properties',
        'locale',
        'theme',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'admin_password_generation',
        'must_change_password',
    ];

    // additional properties
    protected $appends = ['full_name'];

    /** @return HasMany<PurchaseOrder, $this>*/
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'first_name',
                'last_name',
                'email',
                'username',
                'phone',
                'status',
                'date_of_birth',
                'locale',
                'theme',
            ])
            ->logOnlyDirty()
            ->logExcept(['password', 'remember_token', 'additional_properties'])
            ->useLogName('user')
            ->dontSubmitEmptyLogs();
    }

    /** @return array<string, mixed> */
    public function attributeValuesToBeLogged(string $processingEvent): array
    {
        $changes = $this->activityAttributeValues($processingEvent);

        if ($processingEvent === 'updated' && $this->wasChanged('password')) {
            $changes['attributes']['password_changed'] = true;
        }

        return $changes;
    }

    /** @return BelongsToMany<Store, $this>*/
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class)
            ->withTimestamps();
    }

    /** @return HasMany<StockTransfer, $this> */
    public function requestedTransfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class, 'requested_by');
    }

    /** @return HasMany<CashRegisterShift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(CashRegisterShift::class);
    }

    protected static function boot(): void
    {
        parent::boot();
        Route::bind('user', fn ($value) => User::withTrashed()->findOrFail($value));
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'locale' => UserLocale::class,
            'theme' => UserTheme::class,
            'created_at' => 'datetime:Y-m-d H:i',
            'updated_at' => 'datetime:Y-m-d H:i',
        ];
    }

    /** @return Attribute<string, void> */
    protected function fullName(): Attribute
    {
        return Attribute::make(get: fn (): string => $this->first_name . ' ' . $this->last_name);
    }
}
