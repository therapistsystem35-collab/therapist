<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult as R;
use App\Domains\Booking\DTO\BookingConfirmationInput;
use App\Domains\Booking\DTO\BookingConfirmationResult;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Exceptions\BookingAcceptStopped;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Interface\Services\IBookingConfirmationService;
use App\Domains\Booking\Interface\Services\IBookingLockService;
use App\Domains\Booking\Jobs\SendBookingConfirmedWhatsAppJob;
use App\Domains\Booking\Services\BookingPatientResolver;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Therapist accepts a pending request (spec 11.1). One transaction: the therapist lock first,
 * then the row lock on the request, then the shared confirm step. Any stop (already handled,
 * expired, slot full, patient unresolvable, plan limit) rolls everything back, so the request
 * stays exactly as it was.
 *
 * Nothing is sent here. Messages go out after commit in T8.
 */
final class AcceptBookingRequestAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly IBookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingPatientResolver $patients,
        private readonly IBookingConfirmationService $confirmation,
        private readonly IAvailabilityService $availability,
    ) {}

    public function execute(AcceptBookingRequestData $data): R
    {
        $therapist = $this->therapist();

        try {
            return DB::transaction(function () use ($data, $therapist): R {
                $this->lock->acquireForTherapist((int) $therapist->id);

                $request = $this->requests->findForUpdate($data->requestId);

                // Another therapist's request looks the same as a missing one.
                if ($request === null || (int) $request->therapist_id !== (int) $therapist->id) {
                    return new R(R::ALREADY_HANDLED, 'This request was already handled.');
                }

                Gate::forUser($therapist)->authorize('decide', $request);

                if ($request->status !== BookingRequestStatus::Pending) {
                    return new R(R::ALREADY_HANDLED, 'This request was already handled.', $request);
                }

                // The request ran out (response window or slot start). The expiry job flips the status later.
                if ($request->expires_at === null || CarbonImmutable::instance($request->expires_at)->lte(CarbonImmutable::now())) {
                    return new R(R::EXPIRED, 'This request has expired.', $request);
                }

                // Step 3 before any patient file exists, so a full slot never creates one and never
                // fires the patient events. The confirm step checks it again.
                $slot = new SlotQueryData(
                    (int) $therapist->id,
                    (int) $request->therapist_location_id,
                    $request->date->toDateString(),
                    $request->patient_type,
                    excludeBookingRequestId: (int) $request->id,
                    isRecheck: true,
                );

                if (! $this->availability->isSlotAvailable($slot, substr((string) $request->start_time, 0, 5))) {
                    return new R(R::SLOT_FULL, 'This time is now full.', $request);
                }

                // Steps 4.1 to 4.5. A stop here has created nothing, a later stop rolls the file back.
                $resolved = $this->patients->resolve($request, $data);

                if ($resolved instanceof R) {
                    throw new BookingAcceptStopped($resolved);
                }

                $confirmed = $this->confirmation->confirm(new BookingConfirmationInput(
                    therapistId: (int) $therapist->id,
                    therapistLocationId: (int) $request->therapist_location_id,
                    date: $request->date->toDateString(),
                    startTime: substr((string) $request->start_time, 0, 5),
                    patientType: $request->patient_type,
                    patientId: $resolved,
                    durationMin: (int) $request->duration_min,
                    phoneHash: (string) $request->phone_hash,
                    phoneE164: (string) $request->phone_e164,
                    phoneOwnerUserId: $request->phone_owner_user_id !== null ? (int) $request->phone_owner_user_id : null,
                    ipHash: (string) $request->ip_hash,
                    storedIdempotencyKey: (string) $request->idempotency_key,
                    manageTokenHash: (string) $request->manage_token_hash,
                    consent: true,
                    actorType: AuditActorType::Therapist,
                    actorUserId: (int) $therapist->id,
                    source: $request->source,
                    existingRequestId: (int) $request->id,
                ));

                return match ($confirmed->status) {
                    BookingConfirmationResult::CONFIRMED => $this->accepted($confirmed),
                    BookingConfirmationResult::SLOT_FULL => throw new BookingAcceptStopped(new R(R::SLOT_FULL, 'This time is now full.', $confirmed->request)),
                    BookingConfirmationResult::NOT_PENDING => throw new BookingAcceptStopped(new R(R::ALREADY_HANDLED, 'This request was already handled.', $confirmed->request)),
                    default => throw new BookingAcceptStopped(new R(R::PATIENT_UNRESOLVABLE, 'This patient file is no longer available. Reject the request or create a new file.', $confirmed->request)),
                };
            });
        } catch (BookingAcceptStopped $stopped) {
            // A stop after a patient file was created rolls that file back too, so nothing is kept.
            return $stopped->result;
        }
    }

    private function accepted(BookingConfirmationResult $confirmed): R
    {
        // A new patient gets the booking_confirmed WhatsApp (spec 12.1), queued after commit so a
        // rolled back accept sends nothing. Returning patients get nothing from booking.
        // AppointmentService::create() armed the normal reminder for both.
        if ($confirmed->request?->patient_type === BookingPatientType::New && $confirmed->appointment !== null) {
            SendBookingConfirmedWhatsAppJob::dispatch((int) $confirmed->request->id, (int) $confirmed->appointment->id)->afterCommit();
        }

        return new R(R::ACCEPTED, 'Appointment booked.', $confirmed->request, $confirmed->appointment);
    }
}
