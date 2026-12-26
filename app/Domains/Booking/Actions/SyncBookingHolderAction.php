<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingHolderPhone;
use App\Domains\Booking\Services\BookingLockService;
use Illuminate\Support\Facades\DB;

/**
 * The clinic moved an online booked appointment to another patient. The request stays the intake record
 * of whoever asked; the appointment is the truth, so the upcoming limit and the no-show strikes now follow
 * its current patient's phone (their own, or for a dependent the active guardian's), and the requester's
 * manage link turns view only when that phone is not theirs.
 *
 * Records the holder on the request under the therapist lock (submit counts it under the same lock) and
 * audits the change without any phone. Moved back to the patient the request was accepted for, the
 * holder is cleared and the request counts for its own phone again. Runs from AppointmentPatientChanged,
 * so the Appointments domain never imports Booking. Calling it twice is safe.
 */
final class SyncBookingHolderAction
{
    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingHolderPhone $holders,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @return bool whether the holder changed
     */
    public function execute(int $appointmentId, ?int $fromPatientId = null): bool
    {
        $appointment = AppointmentSchedule::query()->find($appointmentId);

        if ($appointment === null || ! $appointment->source->isOnlineBooking()) {
            return false;
        }

        $candidate = BookingRequest::query()
            ->where('appointment_schedule_id', $appointment->id)
            ->where('status', BookingRequestStatus::Accepted->value)
            ->first();

        if ($candidate === null) {
            return false;
        }

        return DB::transaction(function () use ($appointmentId, $candidate, $fromPatientId): bool {
            $therapistId = (int) $candidate->therapist_id;
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate((int) $candidate->id);
            // Read again under the lock: a second edit may have landed since.
            $appointment = AppointmentSchedule::query()->find($appointmentId);

            if ($request === null || $appointment === null) {
                return false;
            }

            $patientId = $appointment->patient_id !== null ? (int) $appointment->patient_id : null;
            $isRequester = $patientId !== null && $patientId === (int) $request->patient_id;
            $hash = $isRequester ? null : $this->holders->hashForPatient($patientId);

            // Nothing new: the same holder is already recorded.
            if ($isRequester ? $request->holder_changed_at === null : ($request->holder_changed_at !== null && $request->holder_phone_hash === $hash)) {
                return false;
            }

            $request->forceFill([
                'holder_phone_hash' => $hash,
                'holder_changed_at' => $isRequester ? null : now(),
            ]);
            $this->requests->save($request);

            // No phone or hash in the payload (spec 21.3): only whose phone now counts it.
            $this->audit->log(
                action: AuditAction::BookingRequestHolderChanged,
                actorId: $therapistId,
                oldValues: array_filter(['patient_id' => $fromPatientId], fn (?int $id): bool => $id !== null),
                newValues: [
                    'appointment_schedule_id' => (int) $appointment->id,
                    'patient_id' => $patientId,
                    'holder' => match (true) {
                        $isRequester => 'requester',
                        $hash === null => 'no_phone',
                        hash_equals((string) $request->phone_hash, $hash) => 'same_phone',
                        default => 'other_phone',
                    },
                ],
                entityType: 'booking_request',
                entityId: (int) $request->id,
                actorType: AuditActorType::Therapist,
            );

            return true;
        });
    }
}
