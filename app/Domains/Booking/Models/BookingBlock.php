<?php

declare(strict_types=1);

namespace App\Domains\Booking\Models;

use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Database\Factories\BookingBlockFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A date range, or part of a day, closed to online booking (spec 16.4, 5.2).
 */
class BookingBlock extends Model
{
    /** @use HasFactory<BookingBlockFactory> */
    use HasFactory;

    protected static function newFactory(): BookingBlockFactory
    {
        return BookingBlockFactory::new();
    }

    protected $table = 'booking_blocks';

    protected $fillable = [
        'therapist_id',
        'therapist_location_id',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'label',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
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

    /**
     * A full-day block has no times; a partial-day block has both (DB CHECK).
     */
    public function isFullDay(): bool
    {
        return $this->start_time === null;
    }

    /**
     * Null `therapist_location_id` means every location (spec 16.4).
     */
    public function appliesToAllLocations(): bool
    {
        return $this->therapist_location_id === null;
    }
}
