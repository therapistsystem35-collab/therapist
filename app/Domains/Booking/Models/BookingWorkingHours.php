<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Database\Factories\BookingWorkingHoursFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One weekly recurring window for one location (spec 16.3).
 *
 * `start_time` / `end_time` are practice-local wall clocks and are intentionally
 * left as plain strings, exactly like `appointment_schedules.time`: casting them
 * to datetime would attach a meaningless date and invite instant math that
 * bypasses AppointmentClock.
 */
class BookingWorkingHours extends Model
{
    /** @use HasFactory<BookingWorkingHoursFactory> */
    use HasFactory;

    protected static function newFactory(): BookingWorkingHoursFactory
    {
        return BookingWorkingHoursFactory::new();
    }

    protected $table = 'booking_working_hours';

    /** 0 = Sunday, matching spec 16.3. */
    public const int WEEKDAY_MIN = 0;

    public const int WEEKDAY_MAX = 6;

    protected $fillable = [
        'therapist_id',
        'therapist_location_id',
        'weekday',
        'start_time',
        'end_time',
    ];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /** @return BelongsTo<TherapistLocation, $this> */
    public function therapistLocation(): BelongsTo
    {
        return $this->belongsTo(TherapistLocation::class, 'therapist_location_id')->withTrashed();
    }
}
