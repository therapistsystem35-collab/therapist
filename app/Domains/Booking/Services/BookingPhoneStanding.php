<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Repositories\BlockedPhoneRepository;

/**
 * Whether online booking is closed to a phone with this therapist: the strike limit reached, or the
 * therapist put the number on their blocklist (v1.8). One answer for both, so a patient hears the
 * same generic blocked message either way and nothing says which one it was. Never read by a manual
 * booking: the therapist can always book anyone by hand.
 */
final class BookingPhoneStanding
{
    public function __construct(
        private readonly IStrikeRepository $strikes,
        private readonly BlockedPhoneRepository $blocked,
    ) {}

    public function refused(int $therapistId, string $phoneHash, int $strikeLimit): bool
    {
        return $this->blocked->isBlocked($therapistId, $phoneHash)
            || $this->strikes->countFor($therapistId, $phoneHash) >= $strikeLimit;
    }
}
