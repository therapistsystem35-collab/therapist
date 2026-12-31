<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Models;

use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Support\TherapistTitledName;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Database\Factories\TherapistProfileFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int<0, max> $id
 * @property int $user_id
 * @property TherapistType $type
 * @property string|null $license_nb
 * @property string|null $clinic_address
 * @property int $storage_used_bytes
 * @property string $currency
 * @property float $lbp_rate
 * @property Carbon|null $subscription_ends_at
 * @property int|null $max_patients
 * @property int|null $max_storage
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $plan_expiry_popup_acknowledged_at
 * @property Carbon|null $referral_gift_granted_at
 * @property Carbon|null $referral_gift_popup_acknowledged_at
 * @property string $panel_theme
 * @property string|null $reminder_display_name
 * @property ReminderMode $reminder_mode
 * @property string|null $reminder_time
 * @property string $timezone
 * @property bool $default_library_enabled
 * @property string|null $title
 * @property bool $can_edit_patient_identity
 * @property array<string, mixed>|null $ui_preferences
 */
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
        'ui_preferences',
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
            'ui_preferences' => 'array',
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
