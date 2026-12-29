<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Support\CalendarRealtime;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult;
use App\Domains\Booking\DTO\BookingConfirmationInput;
use App\Domains\Booking\DTO\BookingConfirmationResult;
use App\Domains\Booking\DTO\TimeProposalResult as R;
use App\Domains\Booking\Enums\BookingAcceptResolution;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\BookingTimeProposalClosed;
use App\Domains\Booking\Exceptions\BookingAcceptStopped;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingConfirmationService;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingManageLinkService;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Booking\Services\BookingPatientResolver;
use App\Domains\Booking\Services\BookingPhoneStanding;
use App\Domains\Booking\Services\BookingRequestExpiry;
use App\Domains\Booking\Support\BookingRateLimits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The patient confirms or declines a proposed time from the manage link. The link is the credential.
 * Confirm books the appointment in the same transaction, after checking the slot again.
 */
final class AnswerTimeProposalAction
{
    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingManageLinkService $links,
        private readonly BookingPatientResolver $patients,
        private readonly BookingConfirmationService $confirmation,
        private readonly BookingPhoneStanding $standing,
        private readonly BookingRequestExpiry $expiry,
        private readonly AuditLogService $audit,
        private readonly BookingOpenState $openState,
    ) {}

    /**
     * @param  int|null  $version  the proposal the page showed (messages sent so far); another one means it was withdrawn or replaced
     */
    public function execute(string $token, bool $confirm, ?int $version = null): R
    {
        $view = $this->links->viewFor($token);

        if ($view->request === null) {
            return new R(R::ALREADY_HANDLED);
        }

        $requestId = (int) $view->request->id;
        $therapistId = (int) $view->request->therapist_id;

        try {
            $result = DB::transaction(function () use ($requestId, $therapistId, $confirm, $version): R {
                $this->lock->acquireForTherapist($therapistId);

                $request = $this->requests->findForUpdate($requestId);

                if ($request === null) {
                    return new R(R::ALREADY_HANDLED);
                }

                // A double click: the same answer again is the same success.
                if ($request->proposed_at !== null && $request->status === ($confirm ? BookingRequestStatus::Accepted : BookingRequestStatus::Declined)) {
                    return new R($confirm ? R::CONFIRMED : R::DECLINED);
                }

                if ($this->expiry->expireIfDue($request, CarbonImmutable::now()) || $request->status === BookingRequestStatus::Expired) {
                    return new R(R::EXPIRED);
                }

                if ($request->status !== BookingRequestStatus::TimeProposed) {
                    return new R(R::ALREADY_HANDLED);
                }

                // The page was showing a proposal the clinic has since replaced or taken back (a draft waits to go
                // out, or a newer one was sent): it is withdrawn, whatever the button says.
                if ($version === null || $version !== (int) $request->proposals_sent || (int) $request->proposals_sent === 0 || $request->proposal_dispatch_at !== null) {
                    return new R(R::ALREADY_HANDLED);
                }

                return $confirm ? $this->confirm($request) : $this->decline($request);
            });
        } catch (BookingAcceptStopped) {
            // Rolled back: no patient file, no appointment, the proposal still waits.
            return new R(R::SLOT_UNAVAILABLE);
        }

        if ($result->ok()) {
            CalendarRealtime::bump($therapistId);
        }

        return $result;
    }

    private function decline(BookingRequest $request): R
    {
        $request->status->assertTransitionTo(BookingRequestStatus::Declined);
        $request->forceFill(['status' => BookingRequestStatus::Declined->value, 'decided_at' => now()]);
        $this->requests->save($request);

        $this->audit->log(
            action: AuditAction::BookingRequestProposalDeclined,
            newValues: [
                'status' => BookingRequestStatus::Declined->value,
                'proposed_date' => $request->proposed_date?->toDateString(),
                'proposed_start_time' => substr((string) $request->proposed_start_time, 0, 5),
            ],
            entityType: 'booking_request',
            entityId: (int) $request->id,
            actorType: AuditActorType::Patient,
            withoutActor: true,
            hashClientIp: BookingRateLimits::auditIpHash(...),
        );

        $requestId = (int) $request->id;
        DB::afterCommit(fn () => BookingTimeProposalClosed::dispatch($requestId, BookingRequestStatus::Declined->value));

        return new R(R::DECLINED);
    }

    private function confirm(BookingRequest $request): R
    {
        $request->status->assertTransitionTo(BookingRequestStatus::Accepted);

        // Subscription lockout: the clinic is closed to online bookings, which is not "the time is gone".
        if ($this->openState->readOnly((int) $request->therapist_id)) {
            return new R(R::CLOSED);
        }

        if ($this->standing->refused((int) $request->therapist_id, (string) $request->phone_hash)) {
            return new R(R::SLOT_UNAVAILABLE);
        }

        $resolved = $this->patients->resolve($request, new AcceptBookingRequestData((int) $request->id, BookingAcceptResolution::Auto));

        // The phone gained a file or an account since the proposal: the clinic has to choose.
        if ($resolved instanceof AcceptBookingRequestResult) {
            throw new BookingAcceptStopped($resolved);
        }

        $confirmed = $this->confirmation->confirm(new BookingConfirmationInput(
            therapistId: (int) $request->therapist_id,
            therapistLocationId: (int) $request->therapist_location_id,
            date: $request->heldDate(),
            startTime: $request->heldTime(),
            patientType: $request->patient_type,
            patientId: $resolved,
            durationMin: (int) $request->duration_min,
            phoneHash: (string) $request->phone_hash,
            phoneE164: (string) $request->phone_e164,
            phoneOwnerUserId: $request->phone_owner_user_id !== null ? (int) $request->phone_owner_user_id : null,
            ipHash: (string) $request->ip_hash,
            storedIdempotencyKey: (string) $request->idempotency_key,
            manageTokenHash: (string) $request->manage_token_hash,
            consent: true,
            actorType: AuditActorType::Patient,
            actorUserId: null,
            source: $request->source,
            existingRequestId: (int) $request->id,
            acceptResolution: BookingAcceptResolution::Auto,
        ));

        if ($confirmed->status !== BookingConfirmationResult::CONFIRMED || $confirmed->appointment === null) {
            throw new BookingAcceptStopped(new AcceptBookingRequestResult(AcceptBookingRequestResult::SLOT_FULL, ''));
        }

        $requestId = (int) $request->id;
        $appointment = $confirmed->appointment;

        // The patient just confirmed on the page, which stays on their manage link: no WhatsApp for it.
        $this->audit->log(
            action: AuditAction::BookingRequestProposalConfirmed,
            newValues: [
                'status' => BookingRequestStatus::Accepted->value,
                'date' => $request->date->toDateString(),
                'start_time' => substr((string) $request->start_time, 0, 5),
                'proposed_date' => $request->proposed_date?->toDateString(),
                'proposed_start_time' => substr((string) $request->proposed_start_time, 0, 5),
                'appointment_schedule_id' => (int) $appointment->id,
            ],
            entityType: 'booking_request',
            entityId: $requestId,
            actorType: AuditActorType::Patient,
            withoutActor: true,
            hashClientIp: BookingRateLimits::auditIpHash(...),
        );

        DB::afterCommit(fn () => BookingTimeProposalClosed::dispatch($requestId, BookingRequestStatus::Accepted->value));

        return new R(R::CONFIRMED);
    }
}
