<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Models;

use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Support\TherapistTitledName;
use App\Domains\Users\Models\User;
use Database\Factories\TherapistProfileFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TherapistProfile extends Model
{
    /** @use HasFactory<TherapistProfileFactory> */
    use HasFactory;

    protected static function newFactory(): TherapistProfileFactory
    {
        return TherapistProfileFactory::new();
    }

    protected $fillable = [
        'user_id',
        'type',
        'license_nb',
        'clinic_address',
        'storage_used_bytes',
        'currency',
        'lbp_rate',
        'panel_theme',
        'reminder_display_name',
        'title',
        'reminder_mode',
        'reminder_time',
        'timezone',
        'subscription_ends_at',
        'plan_expiry_popup_acknowledged_at',
        'referral_gift_granted_at',
        'referral_gift_popup_acknowledged_at',
        'max_patients',
        'max_storage',
    ];

    protected function casts(): array
    {
        return [
            'type' => TherapistType::class,
            'reminder_mode' => ReminderMode::class,
            'subscription_ends_at' => 'datetime',
            'plan_expiry_popup_acknowledged_at' => 'datetime',
            'referral_gift_granted_at' => 'datetime',
            'referral_gift_popup_acknowledged_at' => 'datetime',
            'max_patients' => 'integer',
            'max_storage' => 'integer',
            'lbp_rate' => 'float',
            'can_edit_patient_identity' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<TherapistLocation, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(TherapistLocation::class);
    }

    /**
     * Reminder sender display name: override, else linked user name, else "Therapist".
     */
    public function reminderDisplayName(): string
    {
        $override = trim((string) ($this->reminder_display_name ?? ''));

        if ($override !== '') {
            return $override;
        }

        $name = trim($this->user?->fullName() ?? '');

        return $name !== '' ? TherapistTitledName::for($name) : 'Therapist';
    }

    public function getPhoneAttribute(): ?string
    {
        return $this->user?->phone;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithLinkedUser($query)
    {
        return $query->whereHas('user');
    }
}
