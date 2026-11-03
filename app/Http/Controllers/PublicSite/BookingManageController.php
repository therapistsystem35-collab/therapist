<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\CancelBookingRequestByPatientAction;
use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Enums\BookingScreen;
use App\Domains\Booking\Services\BookingManageLinkService;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingContactLinks;
use App\Domains\Booking\Support\BookingPageResponse;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Booking\Support\BookingZoneLabel;
use App\Domains\Booking\Support\ManageLinkScreen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The patient's private page for one booking (spec 13). No login: the token in the URL is the
 * credential. An unknown, malformed or expired token gets one identical page. The page never shows
 * any other patient, and carries no tracking scripts. No referrer leaves it (BookingPublicPage
 * middleware). TheraLink sends no booking messages, so this page is where the patient reads the answer.
 */
final class BookingManageController
{
    public function __construct(
        private readonly BookingManageLinkService $links,
        private readonly BookingPublicPageService $pages,
        private readonly CancelBookingRequestByPatientAction $cancelRequest,
        private readonly CancelAppointmentByPatientAction $cancelAppointment,
    ) {}

    public function show(Request $request, string $token): Response|JsonResponse
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return $this->page(BookingScreen::ManageLimited, [], 429);
        }

        $view = $this->links->viewFor($token);

        if ($view->state === ManageLinkView::GONE) {
            return $this->page(BookingScreen::ManageGone, [], 404);
        }

        return $this->page(BookingScreen::Manage, $this->data($view, $token));
    }

    /**
     * The confirm step before any cancel (spec 13.6).
     */
    public function confirm(Request $request, string $token, string $kind): Response|JsonResponse|RedirectResponse
    {
        // The same budget as the page itself: every route that looks a token up counts.
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return $this->page(BookingScreen::ManageLimited, [], 429);
        }

        $view = $this->links->viewFor($token);

        if ($view->state === ManageLinkView::GONE) {
            return $this->page(BookingScreen::ManageGone, [], 404);
        }

        $allowed = $kind === 'request' ? $view->canCancelRequest : $view->canCancelAppointment;

        if (! $allowed) {
            return redirect()->route('booking.manage.show', ['token' => $token]);
        }

        return $this->page(BookingScreen::ManageConfirm, $this->data($view, $token) + ['kind' => $kind]);
    }

    public function cancel(Request $request, string $token, string $kind): Response|JsonResponse|RedirectResponse
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return $this->page(BookingScreen::ManageLimited, [], 429);
        }

        $result = $kind === 'request'
            ? $this->cancelRequest->execute($token)
            : $this->cancelAppointment->execute($token);

        if ($result->status === ManageCancelResult::GONE) {
            return $this->page(BookingScreen::ManageGone, [], 404);
        }

        $show = redirect()->route('booking.manage.show', ['token' => $token]);

        // The page itself now shows the expired state: there is nothing else to say.
        if ($result->status === ManageCancelResult::EXPIRED) {
            return $show;
        }

        return $show->with('manage_notice', $this->cancelNotice($result, $kind));
    }

    /**
     * The answer to a cancel. "The clinic has been told" only when this cancel told it: a second post says the
     * appointment is already cancelled, and one after the clinic cancelled says the clinic did.
     */
    private function cancelNotice(ManageCancelResult $result, string $kind): string
    {
        return match (true) {
            ! $result->cancelled() => 'not_allowed',
            $kind !== 'appointment' => 'request',
            $result->cancelledBy === ManageCancelResult::BY_CLINIC => 'clinic_cancelled',
            $result->wasAlreadyCancelled => 'appointment_already',
            default => 'appointment',
        };
    }

    /**
     * Add to Google Calendar for a confirmed appointment.
     */
    public function calendar(Request $request, string $token): Response|JsonResponse|RedirectResponse
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return $this->page(BookingScreen::ManageLimited, [], 429);
        }

        $view = $this->links->viewFor($token);

        if ($view->state === ManageLinkView::GONE) {
            return $this->page(BookingScreen::ManageGone, [], 404);
        }

        $event = $this->links->calendarEventFor($view);

        if ($event === null) {
            return redirect()->route('booking.manage.show', ['token' => $token]);
        }

        return redirect()->away($event->googleUrl());
    }

    /**
     * @return array<string, mixed>
     */
    private function data(ManageLinkView $view, string $token): array
    {
        // Date, time, length, zone and place come from the view: the appointment's once one exists.
        $dateCarbon = $view->date;
        $time = (string) $view->time;
        $zoneLabel = BookingZoneLabel::for($view->zone);

        // What this state offers (ManageLinkScreen): the page only draws it.
        $screen = ManageLinkScreen::for($view);
        $showDetails = $screen->showDetails;
        $directionsUrl = $view->location !== null ? $this->pages->directionsUrl($view->location) : null;

        return [
            'token' => $token,
            'view' => $view,
            'screen' => $screen,
            'therapist' => $view->therapist,
            // The summary names the location when it is shown; otherwise the header does.
            'headerMode' => $showDetails && $view->location !== null ? 'none' : 'chosen',
            'headerLocation' => $view->location,
            'showDetails' => $showDetails,
            'dateCarbon' => $dateCarbon,
            'summary' => [
                'therapist' => $view->therapist !== null ? \App\Domains\Booking\Support\BookingTherapistName::for($view->therapist) : null,
                'date' => $dateCarbon,
                'time' => $time !== '' ? $time : null,
                'timeLabel' => $time !== '' ? BookingPatientDate::time($time) : null,
                'duration' => $view->durationMin,
                'zone' => $zoneLabel,
                'location' => $view->location,
                'directions' => $directionsUrl,
            ],
            'clinicPhone' => $clinicPhone = $view->therapist !== null ? $this->pages->clinicPhoneInternational($view->therapist, $view->location) : '',
            'callUrl' => BookingContactLinks::tel($clinicPhone),
            'whatsAppUrl' => BookingContactLinks::whatsApp($clinicPhone),
            'manageUrl' => route('booking.manage.show', ['token' => $token]),
            'bookUrl' => $this->links->bookUrlFor($view),
            'calendarUrls' => $screen->addToCalendar && $this->links->calendarEventFor($view) !== null ? [
                'google' => route('booking.manage.calendar', ['token' => $token]),
            ] : null,
            'notice' => session('manage_notice'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function page(BookingScreen $screen, array $data, int $status = 200): Response|JsonResponse
    {
        return BookingPageResponse::make($screen, $data, $status);
    }
}
