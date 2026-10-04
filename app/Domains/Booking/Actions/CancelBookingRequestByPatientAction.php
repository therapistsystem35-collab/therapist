<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\BookingRequestCancelledByPatient;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IBookingLockService;
use App\Domains\Booking\Services\BookingManageLinkService;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Cancel request" on the manage page (spec 13.5.1, 9.2): pending to cancelled_by_patient (which
 * also releases its hold when its phone passed a code). Idempotent: a second call on an already cancelled request is a success.
 * A request that was accepted meanwhile is not cancelled here (that is "Cancel appointment").
 */
final class CancelBookingRequestByPatientAction
{
    public function __construct(
        private readonly IBookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingManageLinkService $links,
        private readonly BookingPhoneService $phones,
        private readonly AuditLogService $audit,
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
     * From the patient portal (spec 8.6): only a request made with the viewer's own phone.
     */
    public function executeForPortal(int $requestId, User $viewer): ManageCancelResult
    {
        $request = $this->requests->findById($requestId);

        if ($request === null || ! $this->phones->ownsRequest($viewer, $request)) {
            return new ManageCancelResult(ManageCancelResult::GONE);
        }

        return $this->cancel($requestId, (int) $request->therapist_id);
    }

    private function cancel(int $requestId, int $therapistId): ManageCancelResult
    {
        return DB::transaction(function () use ($requestId, $therapistId): ManageCancelResult {
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate($requestId);

            if ($request === null) {
                return new ManageCancelResult(ManageCancelResult::GONE);
            }

            if ($request->status === BookingRequestStatus::CancelledByPatient) {
                return new ManageCancelResult(ManageCancelResult::CANCELLED, wasAlreadyCancelled: true);
            }

            if (! $request->status->canTransitionTo(BookingRequestStatus::CancelledByPatient)) {
                return new ManageCancelResult(ManageCancelResult::NOT_ALLOWED);
            }

            $request->forceFill(['status' => BookingRequestStatus::CancelledByPatient->value]);
            $this->requests->save($request);

            $this->audit->log(
                action: 'booking_request.cancelled_by_patient',
                newValues: [
                    'status' => BookingRequestStatus::CancelledByPatient->value,
                    'date' => $request->date->toDateString(),
                    'start_time' => substr((string) $request->start_time, 0, 5),
                ],
                entityType: 'booking_request',
                entityId: (int) $request->id,
                actorType: AuditActorType::Patient,
                withoutActor: true,
            );

            // After commit: nothing is told about a request that rolled back.
            DB::afterCommit(fn () => BookingRequestCancelledByPatient::dispatch((int) $request->id, (int) $request->therapist_id));

            return new ManageCancelResult(ManageCancelResult::CANCELLED);
        });
    }
}
