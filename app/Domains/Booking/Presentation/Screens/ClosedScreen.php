<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Users\Models\User;

/**
 * A real link whose therapist is not taking online bookings right now: the clinic phone only.
 */
final class ClosedScreen
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly BookingHeaderData $headers,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(User $therapist): array
    {
        $clinicPhone = $this->pages->clinicPhoneInternational($therapist);

        return [
            'therapist' => BookingScreenParts::displayTherapist($therapist),
            'clinicPhone' => $clinicPhone,
            ...BookingScreenParts::closing($therapist, $this->headers->auto($therapist), $clinicPhone),
        ];
    }
}
