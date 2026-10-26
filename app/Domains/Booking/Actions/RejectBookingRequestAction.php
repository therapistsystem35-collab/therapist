<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\DTO\RejectBookingRequestData;
use App\Domains\Booking\DTO\RejectBookingRequestResult;
use App\Domains\Booking\Enums\BookingRejectReason;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\Services\IBookingLockService;
use App\Domains\Booking\Support\BookingText;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reject one or many pending requests with one reason (spec 10.6 to 10.8, 11.3).
 *
 * Each request is its own transaction: lock, row lock, verify pending, set rejected, store the
 * sanitized reason, audit. One that is no longer pending, or is not the therapist's, is skipped
 * and reported, never an error for the rest. Nothing is sent to the patient (spec 11.3).
 */
final class RejectBookingRequestAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly IBookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(RejectBookingRequestData $data): RejectBookingRequestResult
    {
        $therapist = $this->therapist();
        $reason = $this->reasonText($data);

        $rejected = [];
        $skipped = [];

        foreach (array_values(array_unique(array_map('intval', $data->requestIds))) as $id) {
            $done = DB::transaction(function () use ($id, $therapist, $reason, $data): bool {
                $this->lock->acquireForTherapist((int) $therapist->id);

                $request = $this->requests->findForUpdate($id);

                if ($request === null
                    || (int) $request->therapist_id !== (int) $therapist->id
                    || ! $request->status->canTransitionTo(BookingRequestStatus::Rejected)) {
                    return false;
                }

                $request->forceFill([
                    'status' => BookingRequestStatus::Rejected->value,
                    'reject_reason' => $reason,
                    'decided_by' => $therapist->id,
                    'decided_at' => now(),
                ]);
                $this->requests->save($request);

                $this->audit->log(
                    action: 'booking_request.rejected',
                    actorId: (int) $therapist->id,
                    newValues: [
                        'status' => BookingRequestStatus::Rejected->value,
                        'reason' => $data->reasonCode,
                        // The free text is already one clean line of 200 characters at most (reasonText()).
                        ...($data->reasonCode === BookingRejectReason::Other->value ? ['reason_text' => $reason] : []),
                        'date' => $request->date->toDateString(),
                        'start_time' => substr((string) $request->start_time, 0, 5),
                    ],
                    entityType: 'booking_request',
                    entityId: (int) $request->id,
                    actorType: AuditActorType::Therapist,
                );

                return true;
            });

            $done ? $rejected[] = $id : $skipped[] = $id;
        }

        return new RejectBookingRequestResult($rejected, $skipped, $reason);
    }

    /**
     * The reason kept for the therapist's records and the audit; the patient never sees it (spec 10.8).
     * "Other" needs free text, 200 characters at most.
     */
    private function reasonText(RejectBookingRequestData $data): string
    {
        $reason = BookingRejectReason::tryFrom($data->reasonCode);

        if ($reason === null) {
            throw ValidationException::withMessages(['reason' => 'Pick a reason.']);
        }

        if ($reason !== BookingRejectReason::Other) {
            return $reason->label();
        }

        $text = BookingText::line($data->otherText);

        if ($text === '') {
            throw ValidationException::withMessages(['reason_text' => 'Write a short reason for your records.']);
        }

        if (mb_strlen($text) > BookingRejectReason::OTHER_MAX_LENGTH) {
            throw ValidationException::withMessages(['reason_text' => 'Keep the reason to '.BookingRejectReason::OTHER_MAX_LENGTH.' characters.']);
        }

        return $text;
    }
}
