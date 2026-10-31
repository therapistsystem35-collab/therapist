<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Services\TherapistPhotoService;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\View\View;

/**
 * Feeds the header of every public booking page (booking.layout): the therapist's photo (or initials)
 * and where. A page sets `headerMode`:
 *
 *   auto    (default) the landing and location steps: one offered location as a card with directions,
 *           or "Available at N locations".
 *   chosen  the steps after the patient picked a location: that location on one plain line under the
 *           name (`headerLocation`), with a "Change" link when the page passes `headerChangeUrl`.
 *   none    pages whose summary already shows the location (done, manage): the name only.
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
        $mode = (string) ($data['headerMode'] ?? 'auto');
        $photo = $therapist instanceof User ? $this->photos->urlFor((int) $therapist->id, 512) : null;

        if ($mode !== 'auto') {
            $chosen = $mode === 'chosen' && ($data['headerLocation'] ?? null) instanceof TherapistLocation ? $data['headerLocation'] : null;

            $view->with([
                'headerMode' => $chosen !== null ? 'chosen' : 'none',
                'headerLocation' => $chosen,
                'headerLocationCount' => 0,
                'headerDirections' => null,
                'headerChangeUrl' => $data['headerChangeUrl'] ?? null,
                'headerPhotoUrl' => $photo,
            ]);

            return;
        }

        $location = null;
        $count = 0;

        if ($therapist instanceof User) {
            $offered = $this->pages->offeredLocationsList((int) $therapist->id);
            $count = count($offered);
            $location = $count === 1 ? $offered[0] : null;
        }

        $view->with([
            'headerMode' => 'auto',
            'headerLocation' => $location instanceof TherapistLocation ? $location : null,
            'headerLocationCount' => $count,
            'headerDirections' => $location instanceof TherapistLocation ? $this->pages->directionsUrl($location) : null,
            'headerChangeUrl' => null,
            'headerPhotoUrl' => $photo,
        ]);
    }
}
