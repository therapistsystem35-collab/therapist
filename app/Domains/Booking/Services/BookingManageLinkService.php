<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Models\AppointmentStatusEvent;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Support\BookingCalendarEvent;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;

/**
 * What a manage token means right now (spec 13.2 to 13.5, edges 23, 24, 39, 54). This page is how the
 * patient learns the answer: TheraLink sends no booking messages.
 *
 * Once the request became an appointment, the appointment is the single source of truth: its date, time,
 * length, location and status, and who cancelled it (its status events). The request is only the intake.
 *
 * Validity (spec 13.3, `booking.manage_link_days`): a pending request until it is decided; a request that
 * never became an appointment for that many days after its decision; an appointment for that many days
 * after its end on the practice clock; a cancelled one for that many days after the cancel or the end,
 * whichever is later. An unknown token, and one past its days, both answer GONE, so the two cannot be
 * told apart. The token is only ever compared as a sha256 hash, through the unique index on
 * `manage_token_hash` (one equality lookup in SQL, never a string comparison in PHP).
 */
final class BookingManageLinkService
{
    public function __construct(
        private readonly IBookingRequestRepository $requests,
        private readonly BookingSettingsRepository $settings,
        private readonly BookingTokenService $tokens,
        private readonly AppointmentClock $clock,
    ) {}

    public function viewFor(string $token): ManageLinkView
    {
        if (preg_match('/^[A-Za-z0-9_-]{40,128}$/', $token) !== 1) {
            return new ManageLinkView(ManageLinkView::GONE);
        }

        $request = $this->requests->findByTokenHash($this->tokens->hash($token));

        return $request === null ? new ManageLinkView(ManageLinkView::GONE) : $this->viewForRequest($request);
    }

    /**
     * @param  bool  $viewerHoldsAppointment  the patient portal proved the viewer can see the appointment's
     *                                        patient (BookingPortalService), so the appointment is theirs to see
     *                                        even when the clinic moved it from the phone that asked for it
     */
    public function viewForRequest(BookingRequest $request, bool $viewerHoldsAppointment = false): ManageLinkView
    {
        $therapistId = (int) $request->therapist_id;
        $now = CarbonImmutable::now();

        // The therapist, the cutoff and the place are read only once the link is known to be live: a request
        // past its days costs the same single lookup as an unknown token.
        $make = function (string $state, array $facts, array $extra = []) use ($request, $therapistId): ManageLinkView {
            $therapist = User::query()->find($therapistId);

            if ($therapist === null) {
                return new ManageLinkView(ManageLinkView::GONE);
            }

            return new ManageLinkView(
                $state, $request, $extra['appointment'] ?? null, $therapist, $facts['location'] ?? null,
                canCancelRequest: $extra['canCancelRequest'] ?? false,
                canCancelAppointment: $extra['canCancelAppointment'] ?? false,
                insideCutoff: $extra['insideCutoff'] ?? false,
                cutoffHours: $extra['cutoffHours'] ?? $this->cutoffHours($therapistId),
                date: $facts['date'] ?? null,
                time: $facts['time'] ?? null,
                durationMin: (int) ($facts['duration'] ?? 0),
                zone: (string) ($facts['zone'] ?? ($request->timezone_snapshot ?: 'UTC')),
                previousDate: $facts['previousDate'] ?? null,
                previousTime: $facts['previousTime'] ?? null,
                proposalWithdrawn: $state === ManageLinkView::PENDING && $request->proposal_sent_at !== null,
                proposalVersion: (int) $request->proposals_sent,
            );
        };

        if ($request->status !== BookingRequestStatus::Accepted) {
            if ($request->status === BookingRequestStatus::TimeProposed) {
                if ($request->expires_at !== null && CarbonImmutable::instance($request->expires_at)->lte($now)) {
                    return $this->over(CarbonImmutable::instance($request->expires_at), $now)
                        ? new ManageLinkView(ManageLinkView::GONE)
                        : $make(ManageLinkView::REJECTED, $this->asked($request));
                }

                // A new time waits to be sent (or replaced the one the patient had): the patient has nothing to answer
                // yet. A proposal sent before is withdrawn until the new message, or the old time, is back.
                if ($request->proposal_dispatch_at !== null) {
                    return $make(ManageLinkView::PENDING, $this->asked($request), ['canCancelRequest' => true]);
                }

                return $make(ManageLinkView::TIME_PROPOSED, [
                    ...$this->asked($request),
                    'date' => CarbonImmutable::parse($request->heldDate()),
                    'time' => $request->heldTime(),
                    'previousDate' => CarbonImmutable::parse($request->date->toDateString()),
                    'previousTime' => substr((string) $request->start_time, 0, 5),
                ], ['canCancelRequest' => true]);
            }

            if ($request->status === BookingRequestStatus::Pending) {
                // Past its expiry and waiting for the sweep: the patient sees the expired state already, and the
                // days count from the moment it ran out, as they will once it is closed (decided_at).
                if ($request->expires_at !== null && CarbonImmutable::instance($request->expires_at)->lte($now)) {
                    return $this->over(CarbonImmutable::instance($request->expires_at), $now)
                        ? new ManageLinkView(ManageLinkView::GONE)
                        : $make(ManageLinkView::EXPIRED, $this->asked($request));
                }

                return $make(ManageLinkView::PENDING, $this->asked($request), ['canCancelRequest' => true]);
            }

            // Final, not accepted: counted from when it closed.
            if ($this->over(CarbonImmutable::instance($request->decided_at ?? $request->updated_at), $now)) {
                return new ManageLinkView(ManageLinkView::GONE);
            }

            $asked = $this->asked($request);

            return match ($request->status) {
                // The reject reason stays with the therapist (decision 7).
                BookingRequestStatus::Rejected => $make(ManageLinkView::REJECTED, $asked),
                // An unanswered proposal is shown as rejected; the internal status stays expired.
                BookingRequestStatus::Expired => $make($request->proposed_date !== null ? ManageLinkView::REJECTED : ManageLinkView::EXPIRED, $asked),
                BookingRequestStatus::Declined => $make(ManageLinkView::DECLINED, $asked),
                BookingRequestStatus::CancelledByPatient => $make(ManageLinkView::CANCELLED_BY_PATIENT, $asked),
                BookingRequestStatus::Void => $make(ManageLinkView::VOIDED, $asked),
                default => $make(ManageLinkView::CLOSED, $asked),
            };
        }

        // Accepted. The appointment may have been hard deleted (edge 39): the slot it was booked for is
        // the last end known, and the decision when that is later.
        $appointment = $request->appointment_schedule_id !== null ? AppointmentSchedule::query()->find($request->appointment_schedule_id) : null;

        if ($appointment === null) {
            $asked = $this->asked($request);
            $askedEnd = $this->clock->localToInstant($asked['date']->toDateString(), $asked['time'], $this->clock->practiceZone($therapistId))->addMinutes($asked['duration']);

            return $this->over($this->later(CarbonImmutable::instance($request->decided_at ?? $request->updated_at), $askedEnd), $now)
                ? new ManageLinkView(ManageLinkView::GONE)
                : $make(ManageLinkView::CLOSED, $asked);
        }

        $zone = $this->clock->practiceZone($therapistId);
        $start = $this->clock->startAt($appointment, $zone);
        $end = $this->clock->endAt($appointment, $zone);
        $cancel = $appointment->status === AppointmentStatus::Cancelled ? $this->lastCancel((int) $appointment->id) : null;

        // A cancelled appointment stays readable until its days after the cancel or the end, whichever is later.
        $closedAt = $appointment->status === AppointmentStatus::Cancelled
            ? $this->later(CarbonImmutable::instance($cancel?->occurred_at ?? $appointment->updated_at ?? $now), $end)
            : $end;

        if ($this->over($closedAt, $now)) {
            return new ManageLinkView(ManageLinkView::GONE);
        }

        // Moved to a patient this phone does not reach: it is theirs now. Only the clinic to contact.
        if (! $viewerHoldsAppointment && $this->heldByAnother($request, $appointment)) {
            return $make(ManageLinkView::REASSIGNED, ['location' => $this->asked($request)['location']]);
        }

        $facts = [
            'location' => $this->location($appointment->therapist_location_id !== null ? (int) $appointment->therapist_location_id : null),
            'date' => CarbonImmutable::parse($appointment->date->toDateString()),
            'time' => substr((string) $appointment->time, 0, 5),
            'duration' => (int) $appointment->duration,
            'zone' => $this->clock->displayZoneFor($appointment),
        ];

        if ($appointment->status === AppointmentStatus::Cancelled) {
            // Who cancelled is the source of its last cancel: the patient's own, or the clinic's (any other).
            return $make($cancel?->source === AppointmentStatusSource::Patient ? ManageLinkView::APPOINTMENT_CANCELLED : ManageLinkView::CLINIC_CANCELLED, $facts, ['appointment' => $appointment]);
        }

        // Completed is the clinic's word that the visit took place; any other end (missed, or simply over) is passed.
        if ($appointment->status === AppointmentStatus::Completed) {
            return $make(ManageLinkView::COMPLETED, $facts, ['appointment' => $appointment]);
        }

        if ($appointment->status !== AppointmentStatus::Scheduled || $end->lte($now)) {
            return $make(ManageLinkView::PASSED, $facts, ['appointment' => $appointment]);
        }

        $cutoff = $this->cutoffHours($therapistId);
        $cancelsUntil = $start->subHours($cutoff);
        $canCancel = $now->lt($cancelsUntil);

        return $make(ManageLinkView::CONFIRMED, $facts, [
            'appointment' => $appointment,
            'canCancelAppointment' => $canCancel,
            'insideCutoff' => ! $canCancel,
            'cutoffHours' => $cutoff,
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
     * Add to calendar, for a confirmed appointment only (done and manage pages). Times and place are the
     * appointment's.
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
            start: $this->clock->startAt($view->appointment, $zone),
            end: $this->clock->endAt($view->appointment, $zone),
            title: __('booking.manage.calendar_title', ['therapist' => $view->therapist !== null ? BookingTherapistName::for($view->therapist) : '']),
            location: implode(', ', $place),
        );
    }

    /**
     * The clinic moved the appointment to a patient this phone does not reach (the holder recorded by
     * SyncBookingHolderAction). The same phone keeps the link: a parent who booked, now with the child's
     * file on the appointment, is still the one to manage it. Read from the appointment itself, so a change
     * not recorded on the request yet already closes the link.
     */
    private function heldByAnother(BookingRequest $request, AppointmentSchedule $appointment): bool
    {
        if ($appointment->patient_id !== null && (int) $appointment->patient_id === (int) $request->patient_id) {
            return false;
        }

        return ! ($request->holder_changed_at !== null && hash_equals((string) $request->phone_hash, (string) $request->holder_phone_hash));
    }

    /**
     * What the request asked for: shown until an appointment exists, and after it is gone.
     *
     * @return array{location: ?TherapistLocation, date: CarbonImmutable, time: string, duration: int, zone: string}
     */
    private function asked(BookingRequest $request): array
    {
        return [
            'location' => $this->location($request->therapist_location_id !== null ? (int) $request->therapist_location_id : null),
            'date' => CarbonImmutable::parse($request->date->toDateString()),
            'time' => substr((string) $request->start_time, 0, 5),
            'duration' => (int) $request->duration_min,
            'zone' => (string) ($request->timezone_snapshot ?: 'UTC'),
        ];
    }

    private function cutoffHours(int $therapistId): int
    {
        return (int) ($this->settings->findForTherapist($therapistId)?->cancel_cutoff_hours ?? 0);
    }

    private function lastCancel(int $appointmentId): ?AppointmentStatusEvent
    {
        return AppointmentStatusEvent::query()
            ->where('appointment_schedule_id', $appointmentId)
            ->where('to_status', AppointmentStatus::Cancelled->value)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * withTrashed: a location deleted since still names where the booking was.
     */
    private function location(?int $locationId): ?TherapistLocation
    {
        return $locationId !== null ? TherapistLocation::withTrashed()->find($locationId) : null;
    }

    private function over(CarbonImmutable $closedAt, CarbonImmutable $now): bool
    {
        return $closedAt->addDays(max(0, (int) config('booking.manage_link_days')))->lte($now);
    }

    private function later(CarbonImmutable $a, CarbonImmutable $b): CarbonImmutable
    {
        return $a->gt($b) ? $a : $b;
    }
}
