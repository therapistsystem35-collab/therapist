<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Actions\ChangeAppointmentByPatientAction;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingManageLinkService;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingContactLinks;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Booking\Support\BookingZoneLabel;
use App\Domains\Booking\Support\ManageLinkScreen;
use Carbon\CarbonImmutable;

/**
 * The patient's private page for one booking (spec 13), and the confirm step before a cancel. What the
 * state offers comes from ManageLinkScreen: the page only draws it.
 */
final class ManageScreen
{
    public function __construct(
        private readonly BookingManageLinkService $links,
        private readonly BookingPublicPageService $pages,
        private readonly BookingHeaderData $headers,
        private readonly ChangeAppointmentByPatientAction $change,
        private readonly IAvailabilityService $availability,
        private readonly AppointmentClock $clock,
    ) {}

    /**
     * @param  string|null  $kind  'request' or 'appointment' on the cancel confirm step
     * @param  string|null  $highlight  'accept' or 'reject' when the patient came from that button; only while a proposal is open
     * @return array<string, mixed>
     */
    public function present(ManageLinkView $view, string $token, ?string $notice, ?string $kind = null, ?string $highlight = null): array
    {
        // Date, time, length, zone and place come from the view: the appointment's once one exists.
        $time = (string) $view->time;
        $screen = ManageLinkScreen::for($view);
        $therapist = $view->therapist;
        $location = $view->location;
        // The summary names the location when it is shown; otherwise the header does.
        $headerMode = $screen->showDetails && $location !== null ? 'none' : 'chosen';
        $clinicPhone = $therapist !== null ? $this->pages->clinicPhoneInternational($therapist, $location) : '';

        return [
            'token' => $token,
            'view' => [
                'state' => $view->state,
                'therapist' => $therapist !== null ? BookingScreenParts::therapist($therapist) : null,
                'location' => BookingScreenParts::place($location),
                'canCancelRequest' => $view->canCancelRequest,
                'canCancelAppointment' => $view->canCancelAppointment,
                'insideCutoff' => $view->insideCutoff,
                'cutoffHours' => $view->cutoffHours,
                'date' => BookingScreenParts::day($view->date),
                'time' => $view->time,
                'durationMin' => $view->durationMin,
                'zone' => $view->zone,
            ],
            'screen' => [
                'tone' => $screen->tone,
                'showDetails' => $screen->showDetails,
                'keepLink' => $screen->keepLink,
                'cancelRequest' => $screen->cancelRequest,
                'cancelAppointment' => $screen->cancelAppointment,
                'insideCutoff' => $screen->insideCutoff,
                'bookAgain' => $screen->bookAgain,
                'addToCalendar' => $screen->addToCalendar,
                'answerProposal' => $screen->answerProposal,
                'change' => $this->change->allowed($view),
                'changeLimit' => $this->change->limitReached($view),
            ],
            'therapist' => $therapist !== null ? BookingScreenParts::displayTherapist($therapist) : null,
            'headerMode' => $headerMode,
            'headerLocation' => BookingScreenParts::place($location),
            'showDetails' => $screen->showDetails,
            'dateCarbon' => BookingScreenParts::day($view->date),
            'summary' => [
                'therapist' => $therapist !== null ? BookingTherapistName::for($therapist) : null,
                'date' => BookingScreenParts::day($view->date),
                'time' => $time !== '' ? $time : null,
                'timeLabel' => $time !== '' ? BookingPatientDate::time($time) : null,
                'duration' => $view->durationMin,
                'zone' => BookingZoneLabel::for($view->zone),
                'location' => BookingScreenParts::place($location),
                'directions' => $location !== null ? $this->pages->directionsUrl($location) : null,
            ],
            'clinicPhone' => $clinicPhone,
            'callUrl' => BookingContactLinks::tel($clinicPhone),
            'whatsAppUrl' => BookingContactLinks::whatsApp($clinicPhone),
            'manageUrl' => route('booking.manage.show', ['token' => $token]),
            'bookUrl' => $this->bookPath($this->links->bookUrlFor($view)),
            'calendarUrls' => $screen->addToCalendar && $this->links->calendarEventFor($view) !== null ? [
                'google' => route('booking.manage.calendar', ['token' => $token]),
            ] : null,
            'notice' => $notice ?? ($view->proposalWithdrawn ? 'proposal_withdrawn' : null),
            'proposal' => $screen->answerProposal ? $this->proposal($view) : null,
            'highlight' => $screen->answerProposal ? $highlight : null,
            ...($kind !== null ? ['kind' => $kind] : []),
            ...BookingScreenParts::closing(
                $therapist,
                $headerMode === 'none' ? $this->headers->none($therapist) : $this->headers->chosen($therapist, $location),
                $clinicPhone,
            ),
        ];
    }

    /**
     * The time it replaces, until when the answer counts, and whether the offered slot can still be booked.
     *
     * @return array{previousDate: mixed, previousTimeLabel: string, expiresDate: mixed, expiresTimeLabel: string, slotGone: bool, version: int}
     */
    private function proposal(ManageLinkView $view): array
    {
        $request = $view->request;
        $therapistId = (int) $request?->therapist_id;
        $expires = CarbonImmutable::instance($request->expires_at)->setTimezone($this->clock->practiceZone($therapistId));
        $slot = new SlotQueryData(
            $therapistId,
            (int) $request->therapist_location_id,
            $request->heldDate(),
            $request->patient_type,
            excludeBookingRequestId: (int) $request->id,
            isRecheck: true,
            durationMin: (int) $request->duration_min,
        );

        return [
            'previousDate' => BookingScreenParts::day($view->previousDate),
            'previousTimeLabel' => BookingPatientDate::time((string) $view->previousTime),
            'expiresDate' => BookingScreenParts::day($expires->startOfDay()),
            'expiresTimeLabel' => BookingPatientDate::time($expires->format('H:i')),
            'version' => $view->proposalVersion,
            'slotGone' => ! $this->availability->isSlotAvailable($slot, $request->heldTime()),
        ];
    }

    /**
     * "Book another time" opens the booking flow in place: its path, not the full URL.
     */
    private function bookPath(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) ? $path : $url;
    }
}
