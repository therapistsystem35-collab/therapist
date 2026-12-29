<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Appointments\Support\CalendarRealtime;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientMessage;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\BookingTimeProposalClosed;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingPatientMessages;
use App\Domains\Booking\Services\BookingPatientOverlap;
use App\Domains\Booking\Services\BookingRequestExpiry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The delayed send of a proposal (the draft becomes the message). Under the therapist lock it does nothing unless
 * the request still waits on this very draft (status, version, due, not sent yet), checks the proposed time once
 * more, and then queues the one `booking_time_proposed` message and starts the patient's answer window.
 *
 * A time taken meanwhile is not sent: the draft is dropped, the request goes back to pending for the therapist to
 * act on, and the therapist is told.
 */
final class SendBookingTimeProposalAction
{
    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly IAvailabilityService $availability,
        private readonly BookingPatientOverlap $overlap,
        private readonly BookingRequestExpiry $expiry,
        private readonly BookingPatientMessages $messages,
        private readonly WithdrawTimeProposalAction $withdraw,
        private readonly AppointmentClock $clock,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(int $requestId, int $version): void
    {
        $peek = $this->requests->findById($requestId);

        if ($peek === null) {
            return;
        }

        $therapistId = (int) $peek->therapist_id;
        $notSent = false;
        $sent = false;

        DB::transaction(function () use ($requestId, $version, $therapistId, &$notSent, &$sent): void {
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate($requestId);
            $now = CarbonImmutable::now();

            if ($request === null
                || $request->status !== BookingRequestStatus::TimeProposed
                || (int) $request->proposal_version !== $version
                || $request->proposal_dispatch_at === null
                || CarbonImmutable::instance($request->proposal_dispatch_at)->gt($now)) {
                return;
            }

            if ($this->expiry->expireIfDue($request, $now)) {
                return;
            }

            $date = $request->proposed_date->toDateString();
            $time = substr((string) $request->proposed_start_time, 0, 5);

            $free = $this->availability->isSlotAvailable(new SlotQueryData(
                $therapistId,
                (int) $request->therapist_location_id,
                $date,
                $request->patient_type,
                excludeBookingRequestId: (int) $request->id,
                isRecheck: true,
                durationMin: (int) $request->duration_min,
            ), $time)
                && ($request->patient_id === null || ! $this->overlap->has($therapistId, (int) $request->patient_id, $date, $time, (int) $request->duration_min));

            if (! $free) {
                $this->withdraw->revertToPending($request, $therapistId, $now);
                $notSent = true;

                return;
            }

            $slotStart = $this->clock->localToInstant($date, $time, $this->clock->practiceZone($therapistId));
            $window = $now->addHours((int) config('booking.proposal_expiry_hours'));

            $request->forceFill([
                'proposal_dispatch_at' => null,
                'proposal_sent_at' => $now,
                'proposals_sent' => (int) $request->proposals_sent + 1,
                'sent_proposed_date' => $date,
                'sent_proposed_start_time' => $time,
                'expires_at' => ($slotStart->lt($window) ? $slotStart : $window)->setTimezone((string) config('app.timezone')),
            ]);
            $this->requests->save($request);

            $this->audit->log(
                action: AuditAction::BookingRequestProposalSent,
                actorType: AuditActorType::System,
                newValues: ['proposed_date' => $date, 'proposed_start_time' => $time, 'proposals_sent' => (int) $request->proposals_sent],
                entityType: 'booking_request',
                entityId: (int) $request->id,
                withoutActor: true,
            );

            $this->messages->send(BookingPatientMessage::TimeProposed, (int) $request->id, slot: ['date' => $date, 'time' => $time]);
            $sent = true;
        });

        if ($notSent) {
            // After commit: the therapist hears that the time went before the patient did.
            BookingTimeProposalClosed::dispatch($requestId, 'not_sent');
        }

        if ($notSent || $sent) {
            CalendarRealtime::bump($therapistId);
        }
    }
}
