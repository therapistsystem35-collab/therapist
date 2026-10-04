<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\IBookingSettingsRepository;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingCalendarEvent;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;

/**
 * What a manage token means right now (spec 13.2 to 13.5, edges 23, 24, 39, 54). This page is how the
 * patient learns the answer: TheraLink sends no booking messages.
 *
 * Validity: until the appointment ends, or 7 days after a final status that is not an accepted
 * appointment. An unknown token, and one past its 7 days, both answer GONE, so the two cannot be
 * told apart. The token is only ever compared as a sha256 hash.
 */
final class BookingManageLinkService
{
    public const int FINAL_VALID_DAYS = 7;

    public function __construct(
        private readonly IBookingRequestRepository $requests,
        private readonly IBookingSettingsRepository $settings,
        private readonly BookingTokenService $tokens,
        private readonly IAppointmentClock $clock,
    ) {}

    public function viewFor(string $token): ManageLinkView
    {
        if (preg_match('/^[A-Za-z0-9_-]{40,128}$/', $token) !== 1) {
            return new ManageLinkView(ManageLinkView::GONE);
        }

        $request = $this->requests->findByTokenHash($this->tokens->hash($token));

        return $request === null ? new ManageLinkView(ManageLinkView::GONE) : $this->viewForRequest($request);
    }

    public function viewForRequest(BookingRequest $request): ManageLinkView
    {
        $therapistId = (int) $request->therapist_id;
        $therapist = User::query()->find($therapistId);
        $location = $request->therapist_location_id !== null
            ? TherapistLocation::withTrashed()->find($request->therapist_location_id)
            : null;
        $cutoff = (int) ($this->settings->findForTherapist($therapistId)?->cancel_cutoff_hours ?? 0);
        $now = CarbonImmutable::now();

        $make = fn (string $state, array $extra = []): ManageLinkView => new ManageLinkView(
            $state, $request, $extra['appointment'] ?? null, $therapist, $location,
            canCancelRequest: $extra['canCancelRequest'] ?? false,
            canCancelAppointment: $extra['canCancelAppointment'] ?? false,
            insideCutoff: $extra['insideCutoff'] ?? false,
            cutoffHours: $cutoff,
        );

        if ($therapist === null) {
            return new ManageLinkView(ManageLinkView::GONE);
        }

        // Final, not accepted: 7 days from when it closed.
        if ($request->status->isFinal() && $request->status !== BookingRequestStatus::Accepted) {
            $closedAt = CarbonImmutable::instance($request->decided_at ?? $request->updated_at);

            if ($closedAt->addDays(self::FINAL_VALID_DAYS)->lte($now)) {
                return new ManageLinkView(ManageLinkView::GONE);
            }

            return match ($request->status) {
                // The reject reason stays with the therapist (decision 7).
                BookingRequestStatus::Rejected => $make(ManageLinkView::REJECTED),
                BookingRequestStatus::Expired => $make(ManageLinkView::EXPIRED),
                BookingRequestStatus::CancelledByPatient => $make(ManageLinkView::CANCELLED_BY_PATIENT),
                BookingRequestStatus::Void => $make(ManageLinkView::VOIDED),
                default => $make(ManageLinkView::CLOSED),
            };
        }

        if ($request->status === BookingRequestStatus::Pending) {
            // Past its expiry and waiting for the expiry job: the patient sees the expired state already.
            if ($request->expires_at !== null && CarbonImmutable::instance($request->expires_at)->lte($now)) {
                return $make(ManageLinkView::EXPIRED);
            }

            return $make(ManageLinkView::PENDING, ['canCancelRequest' => true]);
        }

        // Accepted. The appointment may have been hard deleted (edge 39).
        $appointment = $request->appointment_schedule_id !== null ? AppointmentSchedule::query()->find($request->appointment_schedule_id) : null;

        if ($appointment === null) {
            return $make(ManageLinkView::CLOSED);
        }

        if ($appointment->status === AppointmentStatus::Cancelled) {
            $since = CarbonImmutable::instance($appointment->updated_at ?? $now);

            return $since->addDays(self::FINAL_VALID_DAYS)->lte($now)
                ? new ManageLinkView(ManageLinkView::GONE)
                : $make(ManageLinkView::APPOINTMENT_CANCELLED, ['appointment' => $appointment]);
        }

        $zone = $this->clock->practiceZone($therapistId);
        $start = $this->clock->startAt($appointment, $zone);
        $end = $this->clock->endAt($appointment, $zone);

        if ($appointment->status !== AppointmentStatus::Scheduled || $end->lte($now)) {
            return $make(ManageLinkView::PASSED, ['appointment' => $appointment]);
        }

        $cancelsUntil = $start->subHours($cutoff);
        $canCancel = $now->lt($cancelsUntil);

        return $make(ManageLinkView::CONFIRMED, [
            'appointment' => $appointment,
            'canCancelAppointment' => $canCancel,
            'insideCutoff' => ! $canCancel,
        ]);
    }

    /**
     * "Book another time": the therapist's current booking link, or null when it has none.
     */
    public function bookUrlFor(ManageLinkView $view): ?string
    {
        $slug = $view->request !== null ? $this->settings->findForTherapist((int) $view->request->therapist_id)?->slug : null;

        return $slug !== null ? route('booking.public.landing', ['slug' => $slug]) : null;
    }

    /**
     * Add to calendar, for a confirmed appointment only (done and manage pages).
     */
    public function calendarEventFor(ManageLinkView $view): ?BookingCalendarEvent
    {
        if ($view->state !== ManageLinkView::CONFIRMED || $view->appointment === null || $view->request === null) {
            return null;
        }

        $therapistId = (int) $view->request->therapist_id;
        $zone = $this->clock->practiceZone($therapistId);
        $place = array_filter([trim((string) $view->location?->name), trim((string) $view->location?->address)]);

        return new BookingCalendarEvent(
            uid: $view->request->uuid.'@theralink',
            start: $this->clock->startAt($view->appointment, $zone),
            end: $this->clock->endAt($view->appointment, $zone),
            title: __('booking.manage.calendar_title', ['therapist' => $view->therapist !== null ? BookingTherapistName::for($view->therapist) : '']),
            location: implode(', ', $place),
        );
    }
}
