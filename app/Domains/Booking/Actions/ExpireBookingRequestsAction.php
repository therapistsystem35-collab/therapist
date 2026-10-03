<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\BookingRequestExpired;
use App\Domains\Booking\Events\BookingRequestVoided;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\IBookingRequestSweepRepository;
use App\Domains\Booking\Interface\Services\IBookingLockService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Spec 18, `ExpireBookingRequestsJob`: moves pending requests past `expires_at` to expired, and
 * voids the pending requests of therapists whose subscription locked out (there is no subscription
 * end event, so this sweep is what notices).
 *
 * Safe to run twice and while a therapist is deciding. Each request is its own transaction: the
 * therapist lock, then a row lock, then the same checks again. "Claiming" is the status change itself
 * under that row lock, so a request answered a moment earlier (accept, reject, patient cancel) is
 * skipped, and the after commit event fires only for the run that really changed it, which makes the
 * patient message exactly once (spec 6 of edge cases, accept and expiry racing: only one wins).
 */
final class ExpireBookingRequestsAction
{
    private const int BATCH = 200;

    public function __construct(
        private readonly IBookingRequestSweepRepository $sweep,
        private readonly IBookingRequestRepository $requests,
        private readonly IBookingLockService $lock,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @return array{expired: int, voided: int}
     */
    public function execute(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        $expired = 0;

        foreach ($this->sweep->expiredPendingIds($now, self::BATCH) as $id) {
            if ($this->close($id, BookingRequestStatus::Expired, $now)) {
                $expired++;
            }
        }

        $voided = 0;

        foreach ($this->sweep->therapistIdsWithPending() as $therapistId) {
            $therapist = User::query()->find($therapistId);

            // A therapist who no longer exists has nothing to void for (the FK cascades their requests).
            if ($therapist === null || ! TherapistSubscriptionGuard::isLockedOut($therapist)) {
                continue;
            }

            foreach ($this->sweep->pendingIdsForTherapist($therapistId, self::BATCH) as $id) {
                if ($this->close($id, BookingRequestStatus::Void, $now)) {
                    $voided++;
                }
            }
        }

        return ['expired' => $expired, 'voided' => $voided];
    }

    private function close(int $id, BookingRequestStatus $to, CarbonImmutable $now): bool
    {
        $candidate = $this->requests->findById($id);

        if ($candidate === null) {
            return false;
        }

        return DB::transaction(function () use ($id, $to, $now, $candidate): bool {
            $therapistId = (int) $candidate->therapist_id;
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate($id);

            if ($request === null || ! $request->status->canTransitionTo($to)) {
                return false;
            }

            // Re-check under the lock. A request answered or changed meanwhile is not ours to close.
            if ($to === BookingRequestStatus::Expired
                && ($request->expires_at === null || CarbonImmutable::instance($request->expires_at)->gt($now))) {
                return false;
            }

            $request->forceFill(['status' => $to->value]);
            $this->requests->save($request);

            $this->audit->log(
                action: $to === BookingRequestStatus::Expired ? 'booking_request.expired' : 'booking_request.voided',
                newValues: [
                    'status' => $to->value,
                    'date' => $request->date->toDateString(),
                    'start_time' => substr((string) $request->start_time, 0, 5),
                ],
                entityType: 'booking_request',
                entityId: (int) $request->id,
                actorType: AuditActorType::System,
                withoutActor: true,
            );

            DB::afterCommit(fn () => $to === BookingRequestStatus::Expired
                ? BookingRequestExpired::dispatch((int) $request->id, $therapistId)
                : BookingRequestVoided::dispatch((int) $request->id, $therapistId));

            return true;
        });
    }
}
