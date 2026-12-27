<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Models;

use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $therapist_id
 * @property int $addon_catalog_id
 * @property AddonStatus $status
 * @property bool $auto_renew
 * @property Carbon $started_at
 * @property Carbon $current_period_ends_at
 * @property Carbon|null $cancelled_at
 * @property int|null $activated_by
 * @property Carbon|null $expiry_popup_acknowledged_at
 * @property int|null $last_renewal_payment_id the paid renewal payment that paid for the current period
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TherapistAddon extends Model
{
    protected $fillable = [
        'therapist_id',
        'addon_catalog_id',
        'status',
        'auto_renew',
        'started_at',
        'current_period_ends_at',
        'cancelled_at',
        'activated_by',
        'expiry_popup_acknowledged_at',
        'last_renewal_payment_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => AddonStatus::class,
            'auto_renew' => 'boolean',
            'started_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expiry_popup_acknowledged_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /** @return BelongsTo<AddonCatalog, $this> */
    public function catalog(): BelongsTo
    {
        return $this->belongsTo(AddonCatalog::class, 'addon_catalog_id');
    }

    /** @return BelongsTo<User, $this> */
    public function activatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    /** @return HasMany<AddonPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(AddonPayment::class, 'therapist_addon_id');
    }
}
