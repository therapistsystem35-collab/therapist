<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\BookingRequestExpired;
use App\Domains\Booking\Events\BookingTimeProposalClosed;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The one expiry transition (spec 9.3, 18). The sweep uses it, and so does every decision that meets a
 * open request whose time already ran out before the sweep got to it (accept, reject, patient cancel),
 * so the row and the audit are the same whoever closes it, and the request is never rejected or
 * cancelled after it expired.
 *
 * The caller holds the therapist lock and the row lock: the check and the write are one decision. Once the
 * caller's transaction commits, BookingRequestExpired tells the therapist it closed unanswered.
 */
final class BookingRequestExpiry
{
    public function __construct(
        private readonly IBookingRequestRepository $requests,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Open, and the response window (or the proposal's) or the slot start has passed.
     */
    public function isDue(BookingRequest $request, CarbonImmutable $now): bool
    {
        return ! $request->status->isFinal()
            && $request->expires_at !== null
            && CarbonImmutable::instance($request->expires_at)->lte($now);
    }

    /**
     * Closes a due request as expired, with the system audit. `decided_at` is the moment it ran out, not the
     * moment someone noticed, so the manage link's days after the decision are the same whoever closed it.
     */
    public function expireIfDue(BookingRequest $request, CarbonImmutable $now): bool
    {
        if (! $this->isDue($request, $now)) {
            return false;
        }

        $request->status->assertTransitionTo(BookingRequestStatus::Expired);

        $proposal = $request->status === BookingRequestStatus::TimeProposed;

        $request->forceFill([
            'status' => BookingRequestStatus::Expired->value,
            'decided_at' => $request->expires_at,
        ]);
        $this->requests->save($request);

        $this->audit->log(
            action: $proposal ? AuditAction::BookingRequestProposalExpired : AuditAction::BookingRequestExpired,
            newValues: [
                'status' => BookingRequestStatus::Expired->value,
                'date' => $request->date->toDateString(),
                'start_time' => substr((string) $request->start_time, 0, 5),
            ],
            entityType: 'booking_request',
            entityId: (int) $request->id,
            actorType: AuditActorType::System,
            withoutActor: true,
        );

        // After commit: the therapist hears that it closed unanswered only once it really did (Part C, C2).
        $requestId = (int) $request->id;
        $therapistId = (int) $request->therapist_id;
        DB::afterCommit(fn () => $proposal
            ? BookingTimeProposalClosed::dispatch($requestId, BookingRequestStatus::Expired->value)
            : BookingRequestExpired::dispatch($requestId, $therapistId));

        return true;
    }
}
