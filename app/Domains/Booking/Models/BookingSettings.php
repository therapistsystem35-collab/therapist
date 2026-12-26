<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Users\Models\User;
use Database\Factories\BookingSettingsFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One row per therapist holding their booking configuration (spec 16.1).
 */
class BookingSettings extends Model
{
    /** @use HasFactory<BookingSettingsFactory> */
    use HasFactory;

    protected static function newFactory(): BookingSettingsFactory
    {
        return BookingSettingsFactory::new();
    }

    protected $table = 'booking_settings';

    protected $fillable = [
        'therapist_id',
        'enabled',
        'slug',
        'new_duration_min',
        'returning_duration_min',
        'buffer_min',
        'slot_step_min',
        'min_notice_hours',
        'horizon_days',
        'daily_cap',
        'response_window_hours',
        'cancel_cutoff_hours',
        'max_upcoming_per_phone',
        'notify_email',
        'max_patient_changes',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'notify_email' => 'boolean',
            'max_patient_changes' => 'integer',
            'new_duration_min' => 'integer',
            'returning_duration_min' => 'integer',
            'buffer_min' => 'integer',
            'slot_step_min' => 'integer',
            'min_notice_hours' => 'integer',
            'horizon_days' => 'integer',
            'daily_cap' => 'integer',
            'response_window_hours' => 'integer',
            'cancel_cutoff_hours' => 'integer',
            'max_upcoming_per_phone' => 'integer',
        ];
    }

    /**
     * The settings as they apply at one location: its own session lengths, notice and daily limit where
     * it has them. A copy for reading; it is never saved.
     */
    public function at(?BookingLocationSettings $location): self
    {
        $own = $location === null ? [] : array_filter(
            $location->only(BookingLocationSettings::OVERRIDES),
            static fn (mixed $value): bool => $value !== null,
        );

        return $own === [] ? $this : (clone $this)->forceFill($own);
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /** @return HasMany<BookingLocationSettings, $this> */
    public function locationSettings(): HasMany
    {
        return $this->hasMany(BookingLocationSettings::class, 'therapist_id', 'therapist_id');
    }

    /** @return HasMany<BookingWorkingHours, $this> */
    public function workingHours(): HasMany
    {
        return $this->hasMany(BookingWorkingHours::class, 'therapist_id', 'therapist_id');
    }

    /** Automatic start time spacing (spec 5.1): every 30 minutes, every 15 for sessions under 30 minutes. */
    public const int AUTO_STEP_MIN = 30;

    public const int AUTO_STEP_SHORT_MIN = 15;

    /**
     * How often a new start time is offered. A chosen step (15 or 30) wins; unset is automatic: 30
     * minutes, or 15 when the session is under 30 minutes, so a 45 minute session offers 9:00, 9:30,
     * 10:00 and not 9:00, 9:45, 10:30. Read-only derivation; no write path depends on it.
     */
    public function effectiveSlotStepMin(int $sessionLengthMin): int
    {
        $step = $this->slot_step_min;

        if ($step !== null && $step > 0) {
            return $step;
        }

        return $sessionLengthMin < self::AUTO_STEP_MIN ? self::AUTO_STEP_SHORT_MIN : self::AUTO_STEP_MIN;
    }
}
