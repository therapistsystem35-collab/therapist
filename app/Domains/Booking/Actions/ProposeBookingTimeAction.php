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
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Jobs\SendBookingTimeProposalJob;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingPatientOverlap;
use App\Domains\Booking\Services\BookingPatientResolver;
use App\Domains\Booking\Services\BookingPhoneStanding;
use App\Domains\Booking\Services\BookingRequestExpiry;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The therapist offers a new patient another time. The proposed slot is checked like a public one, under
 * the therapist lock, and held in place of the one asked for until the proposal expires. The patient gets one
 * WhatsApp with the final time, a few minutes after the last edit (see SendBookingTimeProposalAction).
 */
final class ProposeBookingTimeAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly IAvailabilityService $availability,
        private readonly BookingPatientResolver $patients,
        private readonly BookingPatientOverlap $overlap,
        private readonly BookingPhoneStanding $standing,
        private readonly BookingRequestExpiry $expiry,
        private readonly AppointmentClock $clock,
        private readonly AuditLogService $audit,
        private readonly WithdrawTimeProposalAction $withdraw,
    ) {}

    public function execute(int $requestId, string $date, string $startTime): R
    {
        $therapist = $this->therapist();
        $therapistId = (int) $therapist->id;

        $result = DB::transaction(function () use ($requestId, $date, $startTime, $therapist, $therapistId): R {
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate($requestId);

            // Another therapist's request looks the same as a missing one.
            if ($request === null || (int) $request->therapist_id !== $therapistId) {
                return new R(R::ALREADY_HANDLED, __('booking.sheet.error_handled'));
            }

            Gate::forUser($therapist)->authorize('decide', $request);

            if (! in_array($request->status, [BookingRequestStatus::Pending, BookingRequestStatus::TimeProposed], true)) {
                return new R(R::ALREADY_HANDLED, __('booking.sheet.error_handled'));
            }

            $now = CarbonImmutable::now();

            if ($this->expiry->expireIfDue($request, $now)) {
                return new R(R::EXPIRED, __('booking.sheet.error_expired'));
            }

            if ($request->patient_type !== BookingPatientType::New) {
                return new R(R::NOT_ALLOWED, __('booking.proposal.error_returning'));
            }

            if ($this->standing->refused($therapistId, (string) $request->phone_hash)) {
                return new R(R::NOT_ALLOWED, __('booking.sheet.error_blocked'));
            }

            // The patient confirms from a link and cannot pick a patient file.
            if (! in_array(BookingAcceptResolution::Auto, $this->patients->options($request)->choices, true)) {
                return new R(R::NOT_ALLOWED, __('booking.proposal.error_choice'));
            }

            $proposed = $request->status === BookingRequestStatus::TimeProposed;
            $isOriginal = $date === $request->date->toDateString() && $startTime === substr((string) $request->start_time, 0, 5);

            // Changed back to the time asked for: the proposal is dropped, nothing is sent.
            if ($isOriginal && $proposed) {
                $told = $this->withdraw->revertToPending($request, $therapistId, $now);

                return new R(R::WITHDRAWN, __($told ? 'booking.proposal.withdrawn_tell' : 'booking.proposal.withdrawn'));
            }

            $slot = new SlotQueryData(
                $therapistId,
                (int) $request->therapist_location_id,
                $date,
                $request->patient_type,
                excludeBookingRequestId: (int) $request->id,
                durationMin: (int) $request->duration_min,
            );

            if ($isOriginal
                || ! $this->availability->isSlotAvailable($slot, $startTime)
                || ($request->patient_id !== null && $this->overlap->has($therapistId, (int) $request->patient_id, $date, $startTime, (int) $request->duration_min))) {
                return new R(R::SLOT_UNAVAILABLE, __('booking.proposal.error_slot'));
            }

            // Changed back to the time the patient already has and can still answer: the draft is dropped, nothing is sent.
            $received = $proposed && (int) $request->proposals_sent > 0
                && $request->sent_proposed_date?->toDateString() === $date
                && substr((string) $request->sent_proposed_start_time, 0, 5) === $startTime;

            if (! $received && (int) $request->proposals_sent >= (int) config('booking.max_proposals_per_request')) {
                return new R(R::LIMIT_REACHED, __('booking.proposal.error_limit', ['max' => (int) config('booking.max_proposals_per_request')]));
            }

            $request->status->assertTransitionTo(BookingRequestStatus::TimeProposed);

            $slotStart = $this->clock->localToInstant($date, $startTime, $this->clock->practiceZone($therapistId));
            $window = $now->addHours((int) config('booking.proposal_expiry_hours'));
            $delay = max(0, (int) config('booking.proposal_send_delay_minutes'));
            $dispatchAt = $received ? null : $now->addMinutes($delay);
            $version = (int) $request->proposal_version + 1;

            $request->forceFill([
                'status' => BookingRequestStatus::TimeProposed->value,
                'proposed_date' => $date,
                'proposed_start_time' => $startTime,
                'proposed_at' => $now,
                'proposed_by' => $therapistId,
                'proposal_version' => $version,
                'proposal_dispatch_at' => $dispatchAt,
                'original_slot_lost' => false,
            ]);

            // The proposal the patient already has keeps the window it was sent with.
            if (! $received) {
                $request->forceFill(['expires_at' => ($slotStart->lt($window) ? $slotStart : $window)->setTimezone((string) config('app.timezone'))]);
            }

            $this->requests->save($request);

            $this->audit->log(
                action: AuditAction::BookingRequestTimeProposed,
                actorId: $therapistId,
                newValues: [
                    'status' => BookingRequestStatus::TimeProposed->value,
                    'date' => $request->date->toDateString(),
                    'start_time' => substr((string) $request->start_time, 0, 5),
                    'proposed_date' => $date,
                    'proposed_start_time' => $startTime,
                ],
                entityType: 'booking_request',
                entityId: (int) $request->id,
                actorType: AuditActorType::Therapist,
            );

            // One message with the final time, after the delay; every edit before then moves it.
            if ($dispatchAt !== null) {
                $requestId = (int) $request->id;
                DB::afterCommit(fn () => SendBookingTimeProposalJob::dispatch($requestId, $version)->delay($dispatchAt));
            }

            return new R(R::PROPOSED, __($received ? 'booking.proposal.unchanged' : 'booking.proposal.queued', ['minutes' => $delay]));
        });

        if ($result->ok()) {
            CalendarRealtime::bump($therapistId);
        }

        return $result;
    }
}
