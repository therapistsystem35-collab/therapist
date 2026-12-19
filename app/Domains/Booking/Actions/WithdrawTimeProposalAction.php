<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\DTO\TimeProposalResult as R;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Repositories\BookingSettingsRepository;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingRequestExpiry;
use App\Domains\Appointments\Support\CalendarRealtime;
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

            $asked = $this->clock->localToInstant($request->date->toDateString(), substr((string) $request->start_time, 0, 5), $this->clock->practiceZone($therapistId));
            $window = $now->addHours((int) ($this->settings->findForTherapist($therapistId)?->response_window_hours ?? config('booking.response_window_hours')));
            $told = $request->proposal_sent_at !== null;

            $proposed = [
                'proposed_date' => $request->proposed_date?->toDateString(),
                'proposed_start_time' => substr((string) $request->proposed_start_time, 0, 5),
            ];

            // proposed_at stays (one proposal per request). The slot is cleared, so a later expiry reads as
            // the request's own and not the proposal's.
            $request->forceFill([
                'status' => BookingRequestStatus::Pending->value,
                'proposed_date' => null,
                'proposed_start_time' => null,
                'expires_at' => ($asked->lt($window) ? $asked : $window)->setTimezone((string) config('app.timezone')),
            ]);
            $this->requests->save($request);

            $this->audit->log(
                action: 'booking_request.proposal_withdrawn',
                actorId: $therapistId,
                newValues: [
                    'status' => BookingRequestStatus::Pending->value,
                    ...$proposed,
                ],
                entityType: 'booking_request',
                entityId: (int) $request->id,
                actorType: AuditActorType::Therapist,
            );

            return new R(R::WITHDRAWN, __($told ? 'booking.proposal.withdrawn_tell' : 'booking.proposal.withdrawn'));
        });

        if ($result->ok()) {
            CalendarRealtime::bump($therapistId);
        }

        return $result;
    }
}
