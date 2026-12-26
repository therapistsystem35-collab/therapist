<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Events\AppointmentCancelledByPatient;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingManageLinkService;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Booking\Services\BookingPortalService;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Cancel appointment" on the manage page (spec 13.5.2). Allowed only for an accepted request whose
 * appointment is still scheduled and starts after the cancel cutoff. Runs the patient variant of
 * AppointmentService::cancel() (close job cleared, status event with actor patient, reminder cleared
 * without wiping an in-flight claim), writes `appointment.cancelled_by_patient` and, after commit,
 * announces it for the therapist notice (T8). Idempotent: an appointment already cancelled is a success,
 * and the result says whether the patient or the clinic cancelled it. A link whose appointment the clinic
 * moved to another patient cannot cancel it; in the portal, the patient it was moved to can.
 */
final class CancelAppointmentByPatientAction
{
    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingManageLinkService $links,
        private readonly BookingPortalService $portal,
        private readonly AppointmentService $appointments,
        private readonly AuditLogService $audit,
        private readonly BookingOpenState $openState,
    ) {}

    public function execute(string $token): ManageCancelResult
    {
        $view = $this->links->viewFor($token);

        if ($view->request === null) {
            return new ManageCancelResult(ManageCancelResult::GONE);
        }

        return $this->cancel((int) $view->request->id, (int) $view->request->therapist_id);
    }

    /**
     * From the patient portal (spec 8.6): only an appointment of a patient the viewer can see (their own file
     * or an active dependent), whoever asked for it. The read here only picks the lock; the check that counts
     * is made again on the locked appointment row.
     */
    public function executeForPortal(int $requestId, User $viewer): ManageCancelResult
    {
        $request = $this->requests->findById($requestId);
        $appointment = $request?->appointment_schedule_id !== null ? AppointmentSchedule::query()->find($request->appointment_schedule_id) : null;

        if ($request === null || $appointment === null || ! $this->portal->holdsAppointment($viewer, $appointment)) {
            return new ManageCancelResult(ManageCancelResult::GONE);
        }

        if ($this->openState->readOnly((int) $request->therapist_id)) {
            return new ManageCancelResult(ManageCancelResult::NOT_ALLOWED);
        }

        return $this->cancel($requestId, (int) $request->therapist_id, $viewer);
    }

    /**
     * @param  User|null  $viewer  the portal user, who must still see the appointment's patient under the lock; null for the manage link
     */
    private function cancel(int $requestId, int $therapistId, ?User $viewer = null): ManageCancelResult
    {
        return DB::transaction(function () use ($requestId, $therapistId, $viewer): ManageCancelResult {
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate($requestId);

            if ($request === null || $request->appointment_schedule_id === null) {
                return new ManageCancelResult($viewer !== null ? ManageCancelResult::GONE : ManageCancelResult::NOT_ALLOWED);
            }

            $appointment = AppointmentSchedule::query()->lockForUpdate()->find($request->appointment_schedule_id);

            // The holder is checked again on the locked rows: the portal's earlier read decided only which lock to take.
            if ($viewer !== null && ($appointment === null || ! $this->portal->holdsAppointment($viewer, $appointment))) {
                return new ManageCancelResult(ManageCancelResult::GONE);
            }

            if ($appointment === null) {
                return new ManageCancelResult(ManageCancelResult::NOT_ALLOWED);
            }

            // Re-read the state under the lock: the cutoff, "scheduled", who holds it and who cancelled it are
            // decided here, not by the page that was shown. A portal viewer passed the holder check above.
            $fresh = $this->links->viewForRequest($request, viewerHoldsAppointment: $viewer !== null);

            // Already cancelled: a success, and the answer says by whom. Only the patient's own cancel told
            // the clinic anything, so only that one may say so.
            if ($fresh->state === ManageLinkView::APPOINTMENT_CANCELLED || $fresh->state === ManageLinkView::CLINIC_CANCELLED) {
                return new ManageCancelResult(
                    ManageCancelResult::CANCELLED,
                    wasAlreadyCancelled: true,
                    cancelledBy: $fresh->state === ManageLinkView::APPOINTMENT_CANCELLED ? ManageCancelResult::BY_PATIENT : ManageCancelResult::BY_CLINIC,
                );
            }

            if ($fresh->state !== ManageLinkView::CONFIRMED || ! $fresh->canCancelAppointment) {
                return new ManageCancelResult(ManageCancelResult::NOT_ALLOWED);
            }

            $this->appointments->cancelByPatient((int) $appointment->id, $therapistId);

            $this->audit->log(
                action: AuditAction::AppointmentCancelledByPatient,
                target: $appointment,
                newValues: [
                    'status' => AppointmentStatus::Cancelled->value,
                    'date' => $appointment->date->toDateString(),
                    'start_time' => substr((string) $appointment->time, 0, 5),
                    'booking_request_id' => (int) $request->id,
                ],
                actorType: AuditActorType::Patient,
                withoutActor: true,
                // The manage link is public: only the hashed IP (Part C, PB2). The portal is signed in.
                hashClientIp: $viewer === null ? BookingRateLimits::auditIpHash(...) : null,
            );

            DB::afterCommit(fn () => AppointmentCancelledByPatient::dispatch((int) $request->id, (int) $appointment->id, $therapistId));

            return new ManageCancelResult(ManageCancelResult::CANCELLED);
        });
    }
}
