<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\CancelBookingRequestByPatientAction;
use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Services\BookingManageLinkService;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingRateLimits;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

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

    public function show(Request $request, string $token): View|Response
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return response()->view('booking.manage-limited', [], 429);
        }

        $view = $this->links->viewFor($token);

        if ($view->state === ManageLinkView::GONE) {
            return response()->view('booking.manage-gone', [], 404);
        }

        return view('booking.manage', $this->data($view, $token));
    }

    /**
     * The confirm step before any cancel (spec 13.6).
     */
    public function confirm(Request $request, string $token, string $kind): View|Response|RedirectResponse
    {
        $view = $this->links->viewFor($token);

        if ($view->state === ManageLinkView::GONE) {
            return response()->view('booking.manage-gone', [], 404);
        }

        $allowed = $kind === 'request' ? $view->canCancelRequest : $view->canCancelAppointment;

        if (! $allowed) {
            return redirect()->route('booking.manage.show', ['token' => $token]);
        }

        return view('booking.manage-confirm', $this->data($view, $token) + ['kind' => $kind]);
    }

    public function cancel(Request $request, string $token, string $kind): View|Response|RedirectResponse
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return response()->view('booking.manage-limited', [], 429);
        }

        $result = $kind === 'request'
            ? $this->cancelRequest->execute($token)
            : $this->cancelAppointment->execute($token);

        if ($result->status === ManageCancelResult::GONE) {
            return response()->view('booking.manage-gone', [], 404);
        }

        return redirect()
            ->route('booking.manage.show', ['token' => $token])
            ->with('manage_notice', $result->cancelled() ? $kind : 'not_allowed');
    }

    /**
     * Add to calendar for a confirmed appointment: Google Calendar or an .ics file.
     */
    public function calendar(Request $request, string $token, string $kind): Response|RedirectResponse
    {
        if (! BookingRateLimits::attemptManage(BookingRateLimits::ipHash($request->ip()))) {
            return response()->view('booking.manage-limited', [], 429);
        }

        $view = $this->links->viewFor($token);

        if ($view->state === ManageLinkView::GONE) {
            return response()->view('booking.manage-gone', [], 404);
        }

        $event = $this->links->calendarEventFor($view);

        if ($event === null) {
            return redirect()->route('booking.manage.show', ['token' => $token]);
        }

        if ($kind === 'google') {
            return redirect()->away($event->googleUrl());
        }

        // Inline, not attachment: iOS Safari then opens its "Add to Calendar" sheet straight away, and Android
        // browsers, which cannot show a calendar, download the file and offer it to the calendar app.
        return response($event->ics(), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="appointment.ics"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(ManageLinkView $view, string $token): array
    {
        $appointment = $view->appointment;
        $request = $view->request;
        $date = $appointment?->date->toDateString() ?? $request?->date->toDateString();
        $time = substr((string) ($appointment?->time ?? $request?->start_time), 0, 5);
        $zone = (string) ($request?->timezone_snapshot ?: 'UTC');
        $zoneLabel = str_replace('_', ' ', (string) last(explode('/', $zone))).' time';

        $dateCarbon = $date !== null ? CarbonImmutable::parse($date) : null;
        $showDetails = $dateCarbon !== null && in_array($view->state, ['pending', 'confirmed', 'rejected', 'expired', 'voided', 'cancelled_by_patient', 'appointment_cancelled'], true);
        $directionsUrl = $view->location !== null ? $this->pages->directionsUrl($view->location) : null;

        return [
            'token' => $token,
            'view' => $view,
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
                'duration' => (int) ($appointment?->duration ?? $request?->duration_min ?? 0),
                'zone' => $zoneLabel,
                'zoneId' => $zone,
                'location' => $view->location,
                'directions' => $directionsUrl,
            ],
            'clinicPhone' => $view->therapist !== null ? $this->pages->clinicPhoneInternational($view->therapist, $view->location) : '',
            'bookUrl' => $this->links->bookUrlFor($view),
            'calendarUrls' => $this->links->calendarEventFor($view) !== null ? [
                'google' => route('booking.manage.calendar', ['token' => $token, 'kind' => 'google']),
                'ics' => route('booking.manage.calendar', ['token' => $token, 'kind' => 'ics']),
            ] : null,
            'notice' => session('manage_notice'),
        ];
    }
}
