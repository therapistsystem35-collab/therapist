<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Support\CalendarRealtime;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\DTO\RejectBookingRequestResult;
use App\Domains\Booking\Enums\BookingPatientMessage;
use App\Domains\Booking\Enums\BookingRejectReason;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingPatientMessages;
use App\Domains\Booking\Services\BookingRequestExpiry;
use App\Domains\Booking\Support\BookingText;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reject one or many pending requests with one reason (spec 10.6 to 10.8, 11.3).
 *
 * Each request is its own transaction: lock, row lock, verify pending, set rejected, store the
 * sanitized reason, audit. One that is no longer pending, or is not the therapist's, is skipped
 * and reported, never an error for the rest. One still pending but past its expiry is closed as
 * expired, exactly as the sweep would, and reported as expired. Nothing is sent to the patient (spec 11.3).
 */
final class RejectBookingRequestAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingRequestExpiry $expiry,
        private readonly AuditLogService $audit,
        private readonly BookingPatientMessages $messages,
    ) {}

    public function execute(RejectBookingRequestData $data): RejectBookingRequestResult
    {
        $therapist = $this->therapist();
        $reason = $this->reasonText($data);

        $rejected = [];
        $skipped = [];
        $expired = [];

        foreach (array_values(array_unique(array_map('intval', $data->requestIds))) as $id) {
            $outcome = DB::transaction(function () use ($id, $therapist, $reason, $data): string {
                $this->lock->acquireForTherapist((int) $therapist->id);

                $request = $this->requests->findForUpdate($id);

                if ($request === null || (int) $request->therapist_id !== (int) $therapist->id) {
                    return 'skipped';
                }

                // Its time ran out before the sweep reached it: it expires now, it is not rejected (spec 9.3).
                if ($this->expiry->expireIfDue($request, CarbonImmutable::now())) {
                    return 'expired';
                }

                if (! $request->status->canTransitionTo(BookingRequestStatus::Rejected)) {
                    return 'skipped';
                }

                $request->forceFill([
                    'status' => BookingRequestStatus::Rejected->value,
                    'reject_reason' => $reason,
                    'decided_by' => $therapist->id,
                    'decided_at' => now(),
                ]);
                $this->requests->save($request);

                $this->audit->log(
                    action: AuditAction::BookingRequestRejected,
                    actorId: (int) $therapist->id,
                    newValues: [
                        'status' => BookingRequestStatus::Rejected->value,
                        'reason' => $data->reasonCode,
                        // The free text is already one clean line of 200 characters at most (reasonText()). The
                        // audit copy has any phone or email the therapist typed into it masked (spec 21.3).
                        ...($data->reasonCode === BookingRejectReason::Other->value ? ['reason_text' => BookingText::masked($reason)] : []),
                        'date' => $request->date->toDateString(),
                        'start_time' => substr((string) $request->start_time, 0, 5),
                    ],
                    entityType: 'booking_request',
                    entityId: (int) $request->id,
                    actorType: AuditActorType::Therapist,
                );

                $this->messages->send(BookingPatientMessage::Rejected, (int) $request->id);

                return 'rejected';
            });

            match ($outcome) {
                'rejected' => $rejected[] = $id,
                // An expired one is not pending any more either: listed with the skipped, and on its own.
                'expired' => [$skipped[] = $id, $expired[] = $id],
                default => $skipped[] = $id,
            };
        }

        if ($rejected !== [] || $expired !== []) {
            CalendarRealtime::bump((int) $therapist->id);
        }

        return new RejectBookingRequestResult($rejected, $skipped, $reason, $expired);
    }

    /**
     * The reason kept for the therapist's records and the audit; the patient never sees it (spec 10.8).
     * "Other" needs free text, 200 characters at most.
     */
    private function reasonText(RejectBookingRequestData $data): string
    {
        $reason = BookingRejectReason::tryFrom($data->reasonCode);

        if ($reason === null) {
            throw ValidationException::withMessages(['reason' => __('booking.sheet.error_reason')]);
        }

        if ($reason !== BookingRejectReason::Other) {
            return $reason->label();
        }

        $text = BookingText::line($data->otherText);

        if ($text === '') {
            throw ValidationException::withMessages(['reason_text' => __('booking.sheet.error_reason_text')]);
        }

        if (mb_strlen($text) > BookingRejectReason::OTHER_MAX_LENGTH) {
            throw ValidationException::withMessages(['reason_text' => __('booking.sheet.error_reason_long', ['max' => BookingRejectReason::OTHER_MAX_LENGTH])]);
        }

        return $text;
    }
}
