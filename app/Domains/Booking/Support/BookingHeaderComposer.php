<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Services\TherapistPhotoService;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\View\View;

/**
 * Feeds the header of every public booking page (booking.layout): the therapist's photo (or initials),
 * and the clinic card, a single location with directions or "Available at N locations". A page that
 * already knows its location passes `headerLocation` and that one wins (the manage page shows the
 * booked location).
 */
final class BookingHeaderComposer
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly TherapistPhotoService $photos,
    ) {}

    public function compose(View $view): void
    {
        $data = $view->getData();
        $therapist = $data['therapist'] ?? null;

        $location = $data['headerLocation'] ?? null;
        $count = $location instanceof TherapistLocation ? 1 : 0;

        if ($count === 0 && $therapist instanceof User) {
            $offered = $this->pages->offeredLocationsList((int) $therapist->id);
            $count = count($offered);
            $location = $count === 1 ? $offered[0] : null;
        }

        $view->with([
            'headerLocation' => $location instanceof TherapistLocation ? $location : null,
            'headerLocationCount' => $count,
            'headerDirections' => $location instanceof TherapistLocation ? $this->pages->directionsUrl($location) : null,
            'headerPhotoUrl' => $therapist instanceof User ? $this->photos->urlFor((int) $therapist->id, 512) : null,
        ]);
    }
}
