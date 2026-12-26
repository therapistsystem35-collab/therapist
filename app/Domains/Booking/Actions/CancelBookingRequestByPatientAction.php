<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\DTO\ManageCancelResult;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\BookingRequestCancelledByPatient;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingManageLinkService;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingRequestExpiry;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * "Cancel request" on the manage page (spec 13.5.1, 9.2): pending to cancelled_by_patient (which
 * also releases its hold when its phone passed a code). Idempotent: a second call on an already cancelled request is a success.
 * A request that was accepted meanwhile is not cancelled here (that is "Cancel appointment"). One whose time
 * ran out is expired, not cancelled, even when the sweep has not reached it yet.
 */
final class CancelBookingRequestByPatientAction
{
    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingManageLinkService $links,
        private readonly BookingPhoneService $phones,
        private readonly BookingRequestExpiry $expiry,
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
     * From the patient portal (spec 8.6): only a request made with the viewer's own phone.
     */
    public function executeForPortal(int $requestId, User $viewer): ManageCancelResult
    {
        $request = $this->requests->findById($requestId);

        if ($request === null || ! $this->phones->ownsRequest($viewer, $request)) {
            return new ManageCancelResult(ManageCancelResult::GONE);
        }

        if ($this->openState->readOnly((int) $request->therapist_id)) {
            return new ManageCancelResult(ManageCancelResult::NOT_ALLOWED);
        }

        return $this->cancel($requestId, (int) $request->therapist_id, $viewer);
    }

    /**
     * @param  User|null  $viewer  the portal user, whose phone must still own the request under the lock; null for the manage link
     */
    private function cancel(int $requestId, int $therapistId, ?User $viewer = null): ManageCancelResult
    {
        return DB::transaction(function () use ($requestId, $therapistId, $viewer): ManageCancelResult {
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate($requestId);

            // The owner is checked again on the locked row: the portal's earlier read decided only which lock to take.
            if ($request === null || ($viewer !== null && ! $this->phones->ownsRequest($viewer, $request))) {
                return new ManageCancelResult(ManageCancelResult::GONE);
            }

            if ($request->status === BookingRequestStatus::CancelledByPatient) {
                return new ManageCancelResult(ManageCancelResult::CANCELLED, wasAlreadyCancelled: true);
            }

            // Past its expiry, swept or not: it expired, the patient did not cancel it (spec 9.3). Closing it
            // here writes the same expiry the sweep would, and the page then shows the expired state.
            if ($this->expiry->expireIfDue($request, CarbonImmutable::now()) || $request->status === BookingRequestStatus::Expired) {
                return new ManageCancelResult(ManageCancelResult::EXPIRED);
            }

            if (! $request->status->canTransitionTo(BookingRequestStatus::CancelledByPatient)) {
                return new ManageCancelResult(ManageCancelResult::NOT_ALLOWED);
            }

            // decided_at is when it closed, so the manage link's days count from it (spec 13.3).
            $request->forceFill(['status' => BookingRequestStatus::CancelledByPatient->value, 'decided_at' => now()]);
            $this->requests->save($request);

            $this->audit->log(
                action: AuditAction::BookingRequestCancelledByPatient,
                newValues: [
                    'status' => BookingRequestStatus::CancelledByPatient->value,
                    'date' => $request->date->toDateString(),
                    'start_time' => substr((string) $request->start_time, 0, 5),
                ],
                entityType: 'booking_request',
                entityId: (int) $request->id,
                actorType: AuditActorType::Patient,
                withoutActor: true,
                // The manage link is public: only the hashed IP (Part C, PB2). The portal is signed in.
                hashClientIp: $viewer === null ? BookingRateLimits::auditIpHash(...) : null,
            );

            // After commit: nothing is told about a request that rolled back.
            DB::afterCommit(fn () => BookingRequestCancelledByPatient::dispatch((int) $request->id, (int) $request->therapist_id));

            return new ManageCancelResult(ManageCancelResult::CANCELLED);
        });
    }
}
