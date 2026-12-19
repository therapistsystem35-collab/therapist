<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult as R;
use App\Domains\Booking\DTO\BookingConfirmationInput;
use App\Domains\Booking\DTO\BookingConfirmationResult;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientMessage;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Exceptions\BookingAcceptStopped;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Jobs\SendBookingConfirmedWhatsAppJob;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Booking\Services\BookingConfirmationService;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingPatientMessages;
use App\Domains\Booking\Services\BookingPatientResolver;
use App\Domains\Booking\Services\BookingPhoneStanding;
use App\Domains\Booking\Services\BookingRequestExpiry;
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
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingPatientResolver $patients,
        private readonly BookingConfirmationService $confirmation,
        private readonly IAvailabilityService $availability,
        private readonly BookingRequestExpiry $expiry,
        private readonly BookingPhoneStanding $standing,
        private readonly BookingPatientMessages $messages,
        private readonly LocationSettingsRepository $locationSettings,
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
                    return new R(R::ALREADY_HANDLED, __('booking.sheet.error_handled'));
                }

                Gate::forUser($therapist)->authorize('decide', $request);

                if ($request->status !== BookingRequestStatus::Pending) {
                    return new R(R::ALREADY_HANDLED, __('booking.sheet.error_handled'), $request);
                }

                $request->status->assertTransitionTo(BookingRequestStatus::Accepted);

                // The request ran out (response window or slot start) and the sweep has not reached it yet:
                // it expires here, the same transition and audit the sweep writes, and nothing is accepted.
                if ($this->expiry->expireIfDue($request, CarbonImmutable::now()) || $request->expires_at === null) {
                    return new R(R::EXPIRED, __('booking.sheet.error_expired'), $request);
                }

                // A blocked number's waiting request can only be rejected.
                if ($this->standing->refused((int) $therapist->id, (string) $request->phone_hash)) {
                    return new R(R::BLOCKED, __('booking.sheet.error_blocked'), $request);
                }

                // Step 3 before any patient file exists, so a full slot never creates one and never
                // fires the patient events. The confirm step checks it again. Sized with the length
                // snapshotted on the request, the one the appointment is booked with (spec 6.2.3).
                $slot = new SlotQueryData(
                    (int) $therapist->id,
                    (int) $request->therapist_location_id,
                    $request->date->toDateString(),
                    $request->patient_type,
                    excludeBookingRequestId: (int) $request->id,
                    isRecheck: true,
                    durationMin: (int) $request->duration_min,
                );

                if (! $this->availability->isSlotAvailable($slot, substr((string) $request->start_time, 0, 5))) {
                    // Taken while a proposal was open: a reason of its own, only reject or propose another time is left.
                    if ($request->original_slot_lost) {
                        return new R(R::ORIGINAL_SLOT_LOST, __('booking.sheet.error_original_lost'), $request);
                    }

                    // "Full" would be the wrong reason for a location that was switched off or removed.
                    $offered = (bool) $this->locationSettings->settingsByLocation((int) $therapist->id)->get((int) $request->therapist_location_id)?->offered;

                    return new R(R::SLOT_FULL, __($offered ? 'booking.sheet.error_full' : 'booking.sheet.error_location_closed'), $request);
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
                    acceptResolution: $data->resolution,
                ));

                return match ($confirmed->status) {
                    BookingConfirmationResult::CONFIRMED => $this->accepted($confirmed),
                    BookingConfirmationResult::SLOT_FULL => throw new BookingAcceptStopped(new R(R::SLOT_FULL, __('booking.sheet.error_full'), $confirmed->request)),
                    BookingConfirmationResult::PATIENT_BUSY => throw new BookingAcceptStopped(new R(R::PATIENT_BUSY, __('booking.sheet.error_busy'), $confirmed->request)),
                    BookingConfirmationResult::NOT_PENDING => throw new BookingAcceptStopped(new R(R::ALREADY_HANDLED, __('booking.sheet.error_handled'), $confirmed->request)),
                    default => throw new BookingAcceptStopped(new R(R::PATIENT_UNRESOLVABLE, __('booking.sheet.error_unresolvable'), $confirmed->request)),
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
            if (BookingPatientMessages::enabled()) {
                $this->messages->send(BookingPatientMessage::Accepted, (int) $confirmed->request->id, $confirmed->appointment);
            } else {
                SendBookingConfirmedWhatsAppJob::dispatch((int) $confirmed->request->id, (int) $confirmed->appointment->id)->afterCommit();
            }
        }

        return new R(R::ACCEPTED, __('booking.sheet.booked'), $confirmed->request, $confirmed->appointment);
    }
}
