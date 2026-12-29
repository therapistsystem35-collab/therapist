<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\DTO\BookingConfirmationInput;
use App\Domains\Booking\DTO\BookingConfirmationResult;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Support\BookingKnownState;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Users\Support\PhoneE164Normalizer;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The shared confirm step: direct confirm now, therapist accept in T7 (spec 11.1).
 *
 * Spec 11.1 steps 3, 5, 7 and 8. Two paths over one appointment creation:
 *
 * 1. Insert (direct confirm): the request does not exist yet. Step 4.1 is checked here, the
 *    request is created already accepted, the actor is the system.
 * 2. Update (therapist accept): the locked pending request is marked accepted. The patient
 *    was resolved by AcceptBookingRequestAction (steps 4.1 to 4.5) before this call.
 *
 * Nothing is sent to the patient (spec 12). AppointmentService::create() arms the normal reminder.
 *
 * Preconditions, enforced: inside a transaction that already holds the
 * therapist lock (assertHeldForTherapist reads pg_locks), so a future caller
 * that forgets the lock fails immediately instead of racing silently.
 */
final class BookingConfirmationService
{
    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IAvailabilityService $availability,
        private readonly ReturningPatientMatcher $matcher,
        private readonly AppointmentService $appointments,
        private readonly IBookingRequestRepository $requests,
        private readonly AppointmentClock $clock,
        private readonly PhoneE164Normalizer $normalizer,
        private readonly AuditLogService $audit,
        private readonly BookingPatientOverlap $overlap,
    ) {}

    /**
     * The caller already holds the therapist lock inside its transaction. This
     * method does not take the lock, it proves it is held and fails loudly if not.
     */
    public function confirm(BookingConfirmationInput $input): BookingConfirmationResult
    {
        $this->lock->assertHeldForTherapist($input->therapistId);

        if ($input->existingRequestId !== null) {
            return $this->confirmExisting($input);
        }

        // Step 3: the same engine as the public page, under the lock, ignoring nothing
        // because this request has no hold of its own yet. Sized with the length the appointment gets.
        $slot = new SlotQueryData($input->therapistId, $input->therapistLocationId, $input->date, $input->patientType, durationMin: $input->durationMin);

        if (! $this->availability->isSlotAvailable($slot, $input->startTime)) {
            return new BookingConfirmationResult(BookingConfirmationResult::SLOT_FULL);
        }

        // Step 4.1: still reachable from the phone right now.
        if (! $this->matcher->isCandidate($input->therapistId, $this->normalizer->comparable($input->phoneE164), $input->patientId)) {
            return new BookingConfirmationResult(BookingConfirmationResult::PATIENT_UNRESOLVABLE);
        }

        if ($this->overlap->has($input->therapistId, $input->patientId, $input->date, $input->startTime, $input->durationMin)) {
            return new BookingConfirmationResult(BookingConfirmationResult::PATIENT_BUSY);
        }

        // Step 5: the normal appointment path. AppointmentService aborts with 403 for a
        // patient or location that is not the therapist's. Both were checked above, so
        // that can only be a race, and the safe answer is "not resolvable".
        $appointment = $this->createAppointment($input);

        if ($appointment === null) {
            return new BookingConfirmationResult(BookingConfirmationResult::PATIENT_UNRESOLVABLE);
        }

        // Step 7: the request is created already accepted and never sits in pending (spec 9.2).
        $request = $this->requests->create([
            'uuid' => $input->requestUuid ?? (string) Str::uuid(),
            'therapist_id' => $input->therapistId,
            'therapist_location_id' => $input->therapistLocationId,
            'patient_id' => $input->patientId,
            'phone_owner_user_id' => $input->phoneOwnerUserId,
            'source' => $input->source->value,
            'patient_type' => $input->patientType->value,
            'confirmed_directly' => true,
            'date' => $input->date,
            'start_time' => $input->startTime,
            'duration_min' => $input->durationMin,
            'timezone_snapshot' => $this->clock->practiceZone($input->therapistId),
            'status' => BookingRequestStatus::Accepted->value,
            'phone_e164' => $input->phoneE164,
            'phone_hash' => $input->phoneHash,
            'locale' => $input->locale,
            // A returning patient never types a name. The patient relation carries it.
            'full_name' => null,
            'utm' => $input->utm,
            'src' => $input->src,
            'visitor_hash' => $input->visitorHash,
            'manage_token_hash' => $input->manageTokenHash,
            'idempotency_key' => $input->storedIdempotencyKey,
            'expires_at' => null,
            'decided_by' => null,
            'decided_at' => now(),
            'appointment_schedule_id' => $appointment->id,
            'ip_hash' => $input->ipHash,
        ]);
        $this->remember($request, $appointment);

        // Step 8. No phone, file number, booking code or name in the payload (spec 21.3). The method says how the
        // patient proved the file.
        $this->audit->log(
            action: AuditAction::BookingRequestConfirmedDirect,
            actorId: $input->actorUserId,
            newValues: array_filter([
                'verification' => $input->verificationMethod,
                'status' => BookingRequestStatus::Accepted->value,
                'source' => $input->source->value,
                'patient_type' => $input->patientType->value,
                'date' => $input->date,
                'start_time' => $input->startTime,
                'duration_min' => $input->durationMin,
                'therapist_location_id' => $input->therapistLocationId,
                'appointment_schedule_id' => (int) $appointment->id,
                'consent' => $input->consent,
            ], fn (mixed $value): bool => $value !== null),
            entityType: 'booking_request',
            entityId: (int) $request->id,
            actorType: $input->actorType,
            withoutActor: $input->actorUserId === null,
            // A returning patient on the public link is not signed in: only the hashed IP (Part C, PB2).
            hashClientIp: $input->source === BookingRequestSource::PublicLink ? BookingRateLimits::auditIpHash(...) : null,
        );

        return new BookingConfirmationResult(BookingConfirmationResult::CONFIRMED, $request, $appointment);
    }

    /**
     * Update path: therapist accept (spec 11.1 steps 2, 3, 5, 7, 8).
     */
    private function confirmExisting(BookingConfirmationInput $input): BookingConfirmationResult
    {
        $request = $this->requests->findForUpdate((int) $input->existingRequestId);

        if ($request === null
            || (int) $request->therapist_id !== $input->therapistId
            || ! $request->status->canTransitionTo(BookingRequestStatus::Accepted)) {
            return new BookingConfirmationResult(BookingConfirmationResult::NOT_PENDING, $request);
        }

        // Re-check ignoring this request's own hold and the rules the patient met when they asked (see
        // SlotQueryData::$isRecheck), sized with the length snapshotted on the request (spec 6.2.3): the
        // same length the appointment below is booked with.
        $slot = new SlotQueryData(
            $input->therapistId,
            $input->therapistLocationId,
            $input->date,
            $input->patientType,
            excludeBookingRequestId: (int) $request->id,
            isRecheck: true,
            durationMin: $input->durationMin,
        );

        if (! $this->availability->isSlotAvailable($slot, $input->startTime)) {
            return new BookingConfirmationResult(BookingConfirmationResult::SLOT_FULL, $request);
        }

        if ($this->overlap->has($input->therapistId, $input->patientId, $input->date, $input->startTime, $input->durationMin)) {
            return new BookingConfirmationResult(BookingConfirmationResult::PATIENT_BUSY, $request);
        }

        $appointment = $this->createAppointment($input);

        if ($appointment === null) {
            return new BookingConfirmationResult(BookingConfirmationResult::PATIENT_UNRESOLVABLE, $request);
        }

        $request->forceFill([
            'status' => BookingRequestStatus::Accepted->value,
            'patient_id' => $input->patientId,
            'appointment_schedule_id' => $appointment->id,
            'decided_by' => $input->actorUserId,
            'decided_at' => now(),
        ]);
        $this->requests->save($request);
        $this->remember($request, $appointment);

        // The therapist's choice is recorded with the accept (restore, new file, link, dependent, book a
        // file, or auto when there was nothing to choose). Ids and the choice only, never a name or phone.
        $this->audit->log(
            action: AuditAction::BookingRequestAccepted,
            actorId: $input->actorUserId,
            newValues: [
                'status' => BookingRequestStatus::Accepted->value,
                'resolution' => ($input->acceptResolution ?? BookingAcceptResolution::Auto)->value,
                'source' => $request->source->value,
                'patient_type' => $request->patient_type->value,
                'date' => $input->date,
                'start_time' => $input->startTime,
                'duration_min' => (int) $request->duration_min,
                'therapist_location_id' => $input->therapistLocationId,
                'appointment_schedule_id' => (int) $appointment->id,
            ],
            entityType: 'booking_request',
            entityId: (int) $request->id,
            actorType: $input->actorType,
            withoutActor: $input->actorUserId === null,
            // A patient answering a proposed time is not signed in: only the hashed IP (Part C, PB2).
            hashClientIp: $input->actorType === AuditActorType::Patient ? BookingRateLimits::auditIpHash(...) : null,
        );

        return new BookingConfirmationResult(BookingConfirmationResult::CONFIRMED, $request, $appointment);
    }

    /** Both sides start out knowing the booked time. */
    private function remember(BookingRequest $request, AppointmentSchedule $appointment): void
    {
        $state = BookingKnownState::of($appointment);
        $request->forceFill(['patient_known_state' => $state, 'therapist_known_state' => $state])->save();
    }

    /**
     * Spec 11.1 step 5. Null when AppointmentService refused the patient or location (403). A new
     * patient's first visit is an initial session; a returning patient (a direct confirm or the portal)
     * comes for a follow-up.
     */
    private function createAppointment(BookingConfirmationInput $input): ?AppointmentSchedule
    {
        try {
            return $this->appointments->create(new CreateAppointmentData(
                therapistId: $input->therapistId,
                patientId: $input->patientId,
                guestPatientName: null,
                date: $input->date,
                time: $input->startTime,
                duration: $input->durationMin,
                type: $input->patientType === BookingPatientType::New ? AppointmentType::Initial : AppointmentType::FollowUp,
                injuryId: null,
                notes: null,
                locationType: AppointmentLocationType::Clinic,
                therapistLocationId: $input->therapistLocationId,
                source: AppointmentSource::OnlineBooking,
            ), bySystem: $input->actorType === AuditActorType::System);
        } catch (HttpException) {
            return null;
        }
    }
}
