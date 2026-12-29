<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Database\Factories\BookingLocationSettingsFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whether a location is offered online, and its slot capacity (spec 16.2b).
 */
class BookingLocationSettings extends Model
{
    /** @use HasFactory<BookingLocationSettingsFactory> */
    use HasFactory;

    protected static function newFactory(): BookingLocationSettingsFactory
    {
        return BookingLocationSettingsFactory::new();
    }

    protected $table = 'booking_location_settings';

    public const int MIN_CAPACITY = 1;

    public const int MAX_CAPACITY = 10;

    /** A location's own values. Null: the clinic-wide setting applies. */
    public const array OVERRIDES = ['new_duration_min', 'returning_duration_min', 'min_notice_hours', 'daily_cap'];

    protected $fillable = [
        'therapist_id',
        'therapist_location_id',
        'offered',
        'capacity',
        'new_duration_min',
        'returning_duration_min',
        'min_notice_hours',
        'daily_cap',
    ];

    protected function casts(): array
    {
        return [
            'offered' => 'boolean',
            'capacity' => 'integer',
            'new_duration_min' => 'integer',
            'returning_duration_min' => 'integer',
            'min_notice_hours' => 'integer',
            'daily_cap' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    /**
     * withTrashed: a soft-deleted location means "inactive" (decision 9), and its
     * settings row must still be readable so the pending sheet can explain why a
     * request is conflicted rather than rendering a blank location.
     *
     * @return BelongsTo<TherapistLocation, $this>
     */
    public function therapistLocation(): BelongsTo
    {
        return $this->belongsTo(TherapistLocation::class, 'therapist_location_id')->withTrashed();
    }

    /**
     * Offered online right now: flagged as offered AND the location still active
     * (not soft-deleted).
     */
    public function isBookable(): bool
    {
        return $this->offered && $this->therapistLocation !== null
            && $this->therapistLocation->deleted_at === null;
    }
}
