<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Events\AppointmentCancelledByPatient;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IBookingLockService;
use App\Domains\Booking\Services\BookingManageLinkService;
use Illuminate\Support\Facades\DB;

/**
 * "Cancel appointment" on the manage page (spec 13.5.2). Allowed only for an accepted request whose
 * appointment is still scheduled and starts after the cancel cutoff. Runs the patient variant of
 * AppointmentService::cancel() (close job cleared, status event with actor patient, reminder cleared
 * without wiping an in-flight claim), writes `appointment.cancelled_by_patient` and, after commit,
 * announces it for the therapist notice (T8). Idempotent: an appointment already cancelled is a success.
 */
final class CancelAppointmentByPatientAction
{
    public function __construct(
        private readonly IBookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingManageLinkService $links,
        private readonly AppointmentService $appointments,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(string $token): ManageCancelResult
    {
        $view = $this->links->viewFor($token);

        if ($view->request === null) {
            return new ManageCancelResult(ManageCancelResult::GONE);
        }

        return DB::transaction(function () use ($view): ManageCancelResult {
            $therapistId = (int) $view->request->therapist_id;
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate((int) $view->request->id);

            if ($request === null || $request->appointment_schedule_id === null) {
                return new ManageCancelResult(ManageCancelResult::NOT_ALLOWED);
            }

            $appointment = AppointmentSchedule::query()->lockForUpdate()->find($request->appointment_schedule_id);

            if ($appointment === null) {
                return new ManageCancelResult(ManageCancelResult::NOT_ALLOWED);
            }

            if ($appointment->status === AppointmentStatus::Cancelled) {
                return new ManageCancelResult(ManageCancelResult::CANCELLED, wasAlreadyCancelled: true);
            }

            // Re-read the state under the lock: the cutoff and "scheduled" are decided here, not by the page that was shown.
            $fresh = $this->links->viewForRequest($request);

            if ($fresh->state !== ManageLinkView::CONFIRMED || ! $fresh->canCancelAppointment) {
                return new ManageCancelResult(ManageCancelResult::NOT_ALLOWED);
            }

            $this->appointments->cancelByPatient((int) $appointment->id, $therapistId);

            $this->audit->log(
                action: 'appointment.cancelled_by_patient',
                target: $appointment,
                newValues: [
                    'status' => AppointmentStatus::Cancelled->value,
                    'date' => $appointment->date->toDateString(),
                    'start_time' => substr((string) $appointment->time, 0, 5),
                    'booking_request_id' => (int) $request->id,
                ],
                actorType: AuditActorType::Patient,
                withoutActor: true,
            );

            DB::afterCommit(fn () => AppointmentCancelledByPatient::dispatch((int) $request->id, (int) $appointment->id, $therapistId));

            return new ManageCancelResult(ManageCancelResult::CANCELLED);
        });
    }
}
