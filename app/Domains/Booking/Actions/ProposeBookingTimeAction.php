<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\DTO\TimeProposalResult as R;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingPatientMessage;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingPatientMessages;
use App\Domains\Booking\Services\BookingPatientOverlap;
use App\Domains\Booking\Services\BookingPatientResolver;
use App\Domains\Booking\Services\BookingPhoneStanding;
use App\Domains\Booking\Services\BookingRequestExpiry;
use App\Domains\Appointments\Support\CalendarRealtime;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The therapist offers a new patient another time. The proposed slot is checked like a public one, under
 * the therapist lock, and held in place of the one asked for until the proposal expires. Once per request.
 */
final class ProposeBookingTimeAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly IAvailabilityService $availability,
        private readonly BookingPatientResolver $patients,
        private readonly BookingPatientOverlap $overlap,
        private readonly BookingPhoneStanding $standing,
        private readonly BookingRequestExpiry $expiry,
        private readonly BookingPatientMessages $messages,
        private readonly AppointmentClock $clock,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(int $requestId, string $date, string $startTime): R
    {
        $therapist = $this->therapist();
        $therapistId = (int) $therapist->id;

        $result = DB::transaction(function () use ($requestId, $date, $startTime, $therapist, $therapistId): R {
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate($requestId);

            // Another therapist's request looks the same as a missing one.
            if ($request === null || (int) $request->therapist_id !== $therapistId) {
                return new R(R::ALREADY_HANDLED, __('booking.sheet.error_handled'));
            }

            Gate::forUser($therapist)->authorize('decide', $request);

            if ($request->status === BookingRequestStatus::TimeProposed || ($request->status === BookingRequestStatus::Pending && $request->proposed_at !== null)) {
                return new R(R::ALREADY_PROPOSED, __('booking.proposal.error_once'));
            }

            if ($request->status !== BookingRequestStatus::Pending) {
                return new R(R::ALREADY_HANDLED, __('booking.sheet.error_handled'));
            }

            if ($this->expiry->expireIfDue($request, CarbonImmutable::now())) {
                return new R(R::EXPIRED, __('booking.sheet.error_expired'));
            }

            if ($request->patient_type !== BookingPatientType::New) {
                return new R(R::NOT_ALLOWED, __('booking.proposal.error_returning'));
            }

            if ($this->standing->refused($therapistId, (string) $request->phone_hash)) {
                return new R(R::NOT_ALLOWED, __('booking.sheet.error_blocked'));
            }

            // The patient confirms from a link and cannot pick a patient file.
            if (! in_array(BookingAcceptResolution::Auto, $this->patients->options($request)->choices, true)) {
                return new R(R::NOT_ALLOWED, __('booking.proposal.error_choice'));
            }

            $slot = new SlotQueryData(
                $therapistId,
                (int) $request->therapist_location_id,
                $date,
                $request->patient_type,
                excludeBookingRequestId: (int) $request->id,
                durationMin: (int) $request->duration_min,
            );
            $same = $date === $request->date->toDateString() && $startTime === substr((string) $request->start_time, 0, 5);

            if ($same
                || ! $this->availability->isSlotAvailable($slot, $startTime)
                || ($request->patient_id !== null && $this->overlap->has($therapistId, (int) $request->patient_id, $date, $startTime, (int) $request->duration_min))) {
                return new R(R::SLOT_UNAVAILABLE, __('booking.proposal.error_slot'));
            }

            $now = CarbonImmutable::now();
            $slotStart = $this->clock->localToInstant($date, $startTime, $this->clock->practiceZone($therapistId));
            $window = $now->addHours((int) config('booking.proposal_expiry_hours'));

            $request->forceFill([
                'status' => BookingRequestStatus::TimeProposed->value,
                'proposed_date' => $date,
                'proposed_start_time' => $startTime,
                'proposed_at' => $now,
                'proposed_by' => $therapistId,
                'expires_at' => ($slotStart->lt($window) ? $slotStart : $window)->setTimezone((string) config('app.timezone')),
            ]);
            $this->requests->save($request);

            $this->audit->log(
                action: 'booking_request.time_proposed',
                actorId: $therapistId,
                newValues: [
                    'status' => BookingRequestStatus::TimeProposed->value,
                    'date' => $request->date->toDateString(),
                    'start_time' => substr((string) $request->start_time, 0, 5),
                    'proposed_date' => $date,
                    'proposed_start_time' => $startTime,
                ],
                entityType: 'booking_request',
                entityId: (int) $request->id,
                actorType: AuditActorType::Therapist,
            );

            $this->messages->send(BookingPatientMessage::TimeProposed, (int) $request->id, slot: ['date' => $date, 'time' => $startTime]);

            return new R(R::PROPOSED, __('booking.proposal.sent'));
        });

        if ($result->ok()) {
            CalendarRealtime::bump($therapistId);
        }

        return $result;
    }
}
