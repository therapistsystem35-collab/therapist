<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\DTO\BookingConfirmationInput;
use App\Domains\Booking\DTO\BookingConfirmationResult;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Interface\Services\IBookingConfirmationService;
use App\Domains\Booking\Interface\Services\IBookingLockService;
use App\Domains\Booking\Interface\Services\IReturningPatientMatcher;
use App\Domains\Users\Support\PhoneE164Normalizer;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Spec 11.1 steps 3, 4.1, 5, 7 and 8, for a request that does not exist yet
 * (direct confirm). Insert path only: T7 adds the update path for accept and
 * the patient resolution of steps 4.2 to 4.5.
 *
 * Preconditions, enforced: inside a transaction that already holds the
 * therapist lock (assertHeldForTherapist reads pg_locks), so a future caller
 * that forgets the lock fails immediately instead of racing silently.
 */
final class BookingConfirmationService implements IBookingConfirmationService
{
    public function __construct(
        private readonly IBookingLockService $lock,
        private readonly IAvailabilityService $availability,
        private readonly IReturningPatientMatcher $matcher,
        private readonly AppointmentService $appointments,
        private readonly IBookingRequestRepository $requests,
        private readonly IAppointmentClock $clock,
        private readonly PhoneE164Normalizer $normalizer,
        private readonly AuditLogService $audit,
    ) {}

    public function confirm(BookingConfirmationInput $input): BookingConfirmationResult
    {
        if ($input->existingRequestId !== null) {
            throw new LogicException('Confirming an existing pending request arrives with the accept flow (T7).');
        }

        $this->lock->assertHeldForTherapist($input->therapistId);

        // Step 3: the same engine as the public page, under the lock, ignoring nothing
        // because this request has no hold of its own yet.
        $slot = new SlotQueryData($input->therapistId, $input->therapistLocationId, $input->date, $input->patientType);

        if (! $this->availability->isSlotAvailable($slot, $input->startTime)) {
            return new BookingConfirmationResult(BookingConfirmationResult::SLOT_FULL);
        }

        // Step 4.1: still reachable from the verified phone right now.
        if (! $this->matcher->isCandidate($input->therapistId, $this->normalizer->comparable($input->phoneE164), $input->patientId)) {
            return new BookingConfirmationResult(BookingConfirmationResult::PATIENT_UNRESOLVABLE);
        }

        // Step 5: the normal appointment path. AppointmentService aborts with 403 for a
        // patient or location that is not the therapist's. Both were checked above, so
        // that can only be a race, and the safe answer is "not resolvable".
        try {
            $appointment = $this->appointments->create(new CreateAppointmentData(
                therapistId: $input->therapistId,
                patientId: $input->patientId,
                guestPatientName: null,
                date: $input->date,
                time: $input->startTime,
                duration: $input->durationMin,
                type: AppointmentType::FollowUp,
                injuryId: null,
                notes: null,
                locationType: AppointmentLocationType::Clinic,
                therapistLocationId: $input->therapistLocationId,
                source: AppointmentSource::OnlineBooking,
            ), bySystem: true);
        } catch (HttpException) {
            return new BookingConfirmationResult(BookingConfirmationResult::PATIENT_UNRESOLVABLE);
        }

        // Step 7: the request is created already accepted and never sits in pending (spec 9.2).
        $request = $this->requests->create([
            'uuid' => (string) Str::uuid(),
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
            // A returning patient never types a name. The patient relation carries it.
            'full_name' => null,
            'utm' => $input->utm,
            'manage_token_hash' => $input->manageTokenHash,
            'idempotency_key' => $input->storedIdempotencyKey,
            'expires_at' => null,
            'decided_by' => null,
            'decided_at' => now(),
            'appointment_schedule_id' => $appointment->id,
            'ip_hash' => $input->ipHash,
        ]);

        // Step 8. No phone, name or intake in the payload (spec 21.3).
        $this->audit->log(
            action: 'booking_request.confirmed_direct',
            actorId: $input->actorUserId,
            newValues: [
                'status' => BookingRequestStatus::Accepted->value,
                'source' => $input->source->value,
                'patient_type' => $input->patientType->value,
                'date' => $input->date,
                'start_time' => $input->startTime,
                'duration_min' => $input->durationMin,
                'therapist_location_id' => $input->therapistLocationId,
                'appointment_schedule_id' => (int) $appointment->id,
                'consent' => $input->consent,
            ],
            entityType: 'booking_request',
            entityId: (int) $request->id,
            actorType: $input->actorType,
            withoutActor: $input->actorUserId === null,
        );

        return new BookingConfirmationResult(BookingConfirmationResult::CONFIRMED, $request, $appointment);
    }
}
