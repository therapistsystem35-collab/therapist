<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Users\Models\User;
use Database\Factories\BookingStrikeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recorded no-show for a phone with a therapist (spec 16.6, 14).
 *
 * Keyed on the appointment, uniquely, so the strike count is derived from facts
 * rather than incremented: marking an appointment Missed twice cannot double it,
 * and reverting the status removes exactly one.
 */
class BookingStrike extends Model
{
    /** @use HasFactory<BookingStrikeFactory> */
    use HasFactory;

    protected static function newFactory(): BookingStrikeFactory
    {
        return BookingStrikeFactory::new();
    }

    protected $table = 'booking_strikes';

    public $timestamps = false;

    protected $fillable = [
        'therapist_id',
        'phone_hash',
        'appointment_schedule_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /** @return BelongsTo<AppointmentSchedule, $this> */
    public function appointmentSchedule(): BelongsTo
    {
        return $this->belongsTo(AppointmentSchedule::class, 'appointment_schedule_id');
    }
}
