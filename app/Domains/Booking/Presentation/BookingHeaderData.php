<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Services\TherapistPhotoService;
use App\Domains\Users\Models\User;

/**
 * The header of every public booking screen: the therapist's photo (or initials) and where.
 *
 *   auto    the landing and location steps: one offered location as a card with directions,
 *           or "Available at N locations".
 *   chosen  the steps after the patient picked a location: that location on one plain line under the
 *           name, with a "Change" link when the screen has one. Without a location it is `none`.
 *   none    screens whose summary already shows the location (done, manage): the name only.
 */
final class BookingHeaderData
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly TherapistPhotoService $photos,
    ) {}

    /**
     * @return array{mode: string, photoUrl: string|null, location: array<string, mixed>|null, locationCount: int, directions: string|null, changeUrl: string|null}
     */
    public function auto(?User $therapist): array
    {
        $offered = $therapist !== null ? $this->pages->offeredLocationsList((int) $therapist->id) : [];
        $location = count($offered) === 1 ? $offered[0] : null;

        return [
            'mode' => 'auto',
            'photoUrl' => $this->photo($therapist),
            'location' => BookingScreenParts::place($location),
            'locationCount' => count($offered),
            'directions' => $location !== null ? $this->pages->directionsUrl($location) : null,
            'changeUrl' => null,
        ];
    }

    /**
     * @return array{mode: string, photoUrl: string|null, location: array<string, mixed>|null, locationCount: int, directions: string|null, changeUrl: string|null}
     */
    public function chosen(?User $therapist, ?TherapistLocation $location, ?string $changeUrl = null): array
    {
        return [
            'mode' => $location !== null ? 'chosen' : 'none',
            'photoUrl' => $this->photo($therapist),
            'location' => BookingScreenParts::place($location),
            'locationCount' => 0,
            'directions' => null,
            'changeUrl' => $changeUrl,
        ];
    }

    /**
     * @return array{mode: string, photoUrl: string|null, location: array<string, mixed>|null, locationCount: int, directions: string|null, changeUrl: string|null}
     */
    public function none(?User $therapist): array
    {
        return $this->chosen($therapist, null);
    }

    private function photo(?User $therapist): ?string
    {
        return $therapist !== null ? $this->photos->urlFor((int) $therapist->id, 512) : null;
    }
}
