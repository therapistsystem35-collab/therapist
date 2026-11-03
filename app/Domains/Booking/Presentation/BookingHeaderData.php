<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Services\TherapistPhotoService;
use App\Domains\Users\Models\User;

/**
 * The header of every public booking screen: the therapist's photo (or initials) and where.
 * A screen sets `headerMode` in its data:
 *
 *   auto    (default) the landing and location steps: one offered location as a card with directions,
 *           or "Available at N locations".
 *   chosen  the steps after the patient picked a location: that location on one plain line under the
 *           name (`headerLocation`), with a "Change" link when the screen passes `headerChangeUrl`.
 *   none    screens whose summary already shows the location (done, manage): the name only.
 */
final class BookingHeaderData
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly TherapistPhotoService $photos,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{mode: string, photoUrl: string|null, location: TherapistLocation|null, locationCount: int, directions: string|null, changeUrl: mixed}
     */
    public function for(array $data): array
    {
        $therapist = $data['therapist'] ?? null;
        $mode = (string) ($data['headerMode'] ?? 'auto');
        $photo = $therapist instanceof User ? $this->photos->urlFor((int) $therapist->id, 512) : null;

        if ($mode !== 'auto') {
            $chosen = $mode === 'chosen' && ($data['headerLocation'] ?? null) instanceof TherapistLocation ? $data['headerLocation'] : null;

            return [
                'mode' => $chosen !== null ? 'chosen' : 'none',
                'photoUrl' => $photo,
                'location' => $chosen,
                'locationCount' => 0,
                'directions' => null,
                'changeUrl' => $data['headerChangeUrl'] ?? null,
            ];
        }

        $location = null;
        $count = 0;

        if ($therapist instanceof User) {
            $offered = $this->pages->offeredLocationsList((int) $therapist->id);
            $count = count($offered);
            $location = $count === 1 ? $offered[0] : null;
        }

        $location = $location instanceof TherapistLocation ? $location : null;

        return [
            'mode' => 'auto',
            'photoUrl' => $photo,
            'location' => $location,
            'locationCount' => $count,
            'directions' => $location !== null ? $this->pages->directionsUrl($location) : null,
            'changeUrl' => null,
        ];
    }
}
