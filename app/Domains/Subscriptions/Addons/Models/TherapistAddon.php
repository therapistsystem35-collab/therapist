<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Models;

use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(AddonCatalog::class, 'addon_catalog_id');
    }

    public function activatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(AddonPayment::class, 'therapist_addon_id');
    }
}
