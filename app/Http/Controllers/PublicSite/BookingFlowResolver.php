<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Actions\ResolveBookingLinkAction;
use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\DTO\BookingLinkResolution;
use App\Domains\Booking\Enums\BookingScreen;
use App\Domains\Booking\Presentation\Screens\BareScreen;
use App\Domains\Booking\Presentation\Screens\ClosedScreen;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Booking\Services\BookingPageStatusService;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingFlowState;
use App\Http\Responses\BookingPageResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the public booking link of a request once, before any step runs. A link that is not active
 * ends the request here with its own answer, so a step only ever sees an active link.
 */
final class BookingFlowResolver
{
    public function __construct(
        private readonly ResolveBookingLinkAction $links,
        private readonly BookingPublicPageService $pages,
        private readonly AppointmentClock $clock,
        private readonly BookingPageStatusService $status,
        private readonly ClosedScreen $closed,
        private readonly BareScreen $bare,
        private readonly LocationSettingsRepository $locations,
    ) {}

    /**
     * @throws HttpResponseException when the link moved, is closed, or is not a link
     */
    public function resolve(Request $request, string $slug): BookingFlowContext
    {
        $link = $this->links->execute($slug);

        if ($link->status !== BookingLinkResolution::ACTIVE || $link->settings === null || $link->therapist === null) {
            throw new HttpResponseException($this->notActive($request, $link, $slug));
        }

        // Enabled but nothing to offer (no location, no hours): the same page as switched off, never a broken step.
        $unavailable = $this->status->closedKind($link->therapist);

        if ($unavailable !== null) {
            throw new HttpResponseException(BookingPageResponse::make(BookingScreen::Closed, $this->closed->present($link->therapist, $unavailable)));
        }

        $therapistId = (int) $link->settings->therapist_id;
        $state = BookingFlowState::for($therapistId);

        // UTM from whichever page a visit opens on, not only the landing page (spec 7.2 steps 1 to 3.3).
        if ($request->isMethod('GET')) {
            $state->captureUtm($request->query());
            $state->captureSrc($request);
        }

        $location = $this->pages->offeredLocation($therapistId, $state->locationId());

        return new BookingFlowContext(
            slug: $slug,
            therapistId: $therapistId,
            therapist: $link->therapist,
            // The chosen location's own session lengths, notice and daily limit, where it has them.
            settings: $location === null ? $link->settings : $link->settings->at($this->locations->settingsByLocation($therapistId)->get($location->id)),
            state: $state,
            location: $location,
            zone: $this->clock->practiceZone($therapistId),
        );
    }

    private function notActive(Request $request, BookingLinkResolution $link, string $slug): Response
    {
        // Old name based link after it moved to a code (edge 25). The rest of the path is kept. Only a GET or
        // HEAD moves: a form posted to the old path would lose its fields in a redirect, so it gets the page
        // of an unknown link below.
        if ($link->status === BookingLinkResolution::REDIRECT && in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            $path = substr($request->getPathInfo(), strlen('/book/'.$slug));
            $query = $request->getQueryString();

            return redirect('/book/'.$link->currentSlug.$path.($query !== null ? '?'.$query : ''), 301);
        }

        if ($link->status === BookingLinkResolution::CLOSED && $link->therapist !== null) {
            return BookingPageResponse::make(BookingScreen::Closed, $this->closed->present($link->therapist, $this->status->closedKind($link->therapist) ?? 'off'));
        }

        // Reset link, unknown slug and a post to an old name based link: the same page (edge 26).
        return BookingPageResponse::make(BookingScreen::Inactive, $this->bare->present(), 404);
    }
}
