<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Booking\Enums\ApprovalMode;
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
        'approval_mode',
        'response_window_hours',
        'cancel_cutoff_hours',
        'strike_limit',
        'max_upcoming_per_phone',
        'intake_enabled',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'intake_enabled' => 'boolean',
            'approval_mode' => ApprovalMode::class,
            'new_duration_min' => 'integer',
            'returning_duration_min' => 'integer',
            'buffer_min' => 'integer',
            'slot_step_min' => 'integer',
            'min_notice_hours' => 'integer',
            'horizon_days' => 'integer',
            'daily_cap' => 'integer',
            'response_window_hours' => 'integer',
            'cancel_cutoff_hours' => 'integer',
            'strike_limit' => 'integer',
            'max_upcoming_per_phone' => 'integer',
        ];
    }

    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    public function locationSettings(): HasMany
    {
        return $this->hasMany(BookingLocationSettings::class, 'therapist_id', 'therapist_id');
    }

    public function workingHours(): HasMany
    {
        return $this->hasMany(BookingWorkingHours::class, 'therapist_id', 'therapist_id');
    }

    /**
     * Slot step defaults to the session length when unset (spec 5.1).
     * Read-only derivation; no write path depends on it.
     */
    public function effectiveSlotStepMin(int $sessionLengthMin): int
    {
        $step = $this->slot_step_min;

        return $step !== null && $step > 0 ? $step : $sessionLengthMin;
    }
}
