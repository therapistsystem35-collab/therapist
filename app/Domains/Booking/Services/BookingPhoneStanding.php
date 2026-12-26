<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Repositories\BlockedPhoneRepository;

/**
 * Whether online booking is closed to a phone with this therapist: the platform admin blocked it, for
 * this therapist or for all. Missed appointments never block; they are only counted for the therapist
 * to see. Never read by a manual booking: the therapist can always book anyone by hand.
 */
final class BookingPhoneStanding
{
    public function __construct(private readonly BlockedPhoneRepository $blocked) {}

    public function refused(int $therapistId, string $phoneHash): bool
    {
        return $this->blocked->isBlocked($therapistId, $phoneHash);
    }
}
