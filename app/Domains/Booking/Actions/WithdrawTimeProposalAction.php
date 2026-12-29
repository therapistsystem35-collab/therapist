<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Appointments\Support\CalendarRealtime;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\DTO\TimeProposalResult as R;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingRequestExpiry;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The therapist takes a proposal back before the patient answers. The request is pending again, with a
 * fresh response window that never runs past the time asked for. If that time was taken meanwhile it
 * cannot be accepted, only rejected. There is no WhatsApp for this: the manage page says it was withdrawn.
 */
final class WithdrawTimeProposalAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingSettingsRepository $settings,
        private readonly BookingRequestExpiry $expiry,
        private readonly AppointmentClock $clock,
        private readonly IAvailabilityService $availability,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(int $requestId): R
    {
        $therapist = $this->therapist();
        $therapistId = (int) $therapist->id;

        $result = DB::transaction(function () use ($requestId, $therapist, $therapistId): R {
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate($requestId);

            if ($request === null || (int) $request->therapist_id !== $therapistId) {
                return new R(R::ALREADY_HANDLED, __('booking.sheet.error_handled'));
            }

            Gate::forUser($therapist)->authorize('decide', $request);

            if ($request->status !== BookingRequestStatus::TimeProposed) {
                return new R(R::ALREADY_HANDLED, __('booking.sheet.error_handled'));
            }

            $now = CarbonImmutable::now();

            if ($this->expiry->expireIfDue($request, $now)) {
                return new R(R::EXPIRED, __('booking.proposal.error_expired'));
            }

            $told = $this->revertToPending($request, $therapistId, $now);

            return new R(R::WITHDRAWN, __($told ? 'booking.proposal.withdrawn_tell' : 'booking.proposal.withdrawn'));
        });

        if ($result->ok()) {
            CalendarRealtime::bump($therapistId);
        }

        return $result;
    }

    /**
     * Back to pending, with the caller holding the therapist lock and the row lock. The time asked for is held
     * again if it is still free; if it was taken meanwhile the request is flagged so it cannot be accepted, only
     * rejected or moved. The draft and the sent proposal are both closed: a proposal the patient already got
     * stops working (the manage page says withdrawn), and no WhatsApp goes out for it.
     *
     * @return bool whether the patient had already been sent the proposal
     */
    public function revertToPending(BookingRequest $request, int $therapistId, CarbonImmutable $now): bool
    {
        $request->status->assertTransitionTo(BookingRequestStatus::Pending);

        $date = $request->date->toDateString();
        $time = substr((string) $request->start_time, 0, 5);
        $told = $request->proposal_sent_at !== null;

        $lost = ! $this->availability->isSlotAvailable(new SlotQueryData(
            $therapistId,
            (int) $request->therapist_location_id,
            $date,
            $request->patient_type,
            excludeBookingRequestId: (int) $request->id,
            isRecheck: true,
            durationMin: (int) $request->duration_min,
        ), $time);

        $proposed = [
            'proposed_date' => $request->proposed_date?->toDateString(),
            'proposed_start_time' => substr((string) $request->proposed_start_time, 0, 5),
        ];

        // proposed_at and proposals_sent stay: they are what the manage page and the message limit read.
        $request->forceFill([
            'status' => BookingRequestStatus::Pending->value,
            'proposed_date' => null,
            'proposed_start_time' => null,
            'proposal_dispatch_at' => null,
            'proposal_version' => (int) $request->proposal_version + 1,
            'original_slot_lost' => $lost,
            'expires_at' => $this->pendingExpiry($request, $therapistId, $now),
        ]);
        $this->requests->save($request);

        $this->audit->log(
            action: AuditAction::BookingRequestProposalWithdrawn,
            actorId: $therapistId,
            newValues: [
                'status' => BookingRequestStatus::Pending->value,
                'original_slot_lost' => $lost,
                ...$proposed,
            ],
            entityType: 'booking_request',
            entityId: (int) $request->id,
            actorType: AuditActorType::Therapist,
        );

        return $told;
    }

    /** When a pending request runs out if its window starts now: never past the time it asks for. */
    public function pendingExpiry(BookingRequest $request, int $therapistId, CarbonImmutable $now): CarbonImmutable
    {
        $asked = $this->clock->localToInstant($request->date->toDateString(), substr((string) $request->start_time, 0, 5), $this->clock->practiceZone($therapistId));
        $window = $now->addHours((int) ($this->settings->findForTherapist($therapistId)?->response_window_hours ?? config('booking.response_window_hours')));

        return ($asked->lt($window) ? $asked : $window)->setTimezone((string) config('app.timezone'));
    }
}
