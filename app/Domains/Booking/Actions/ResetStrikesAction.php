<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Illuminate\Support\Facades\DB;

/**
 * "Reset strikes" for one phone (spec 14.4). Clears every strike this therapist recorded for the phone,
 * so a number at the strike limit can book online again. Only the signed in therapist's own strikes are
 * touched. The next missed online appointment starts a new count.
 *
 * Reset from where the therapist sees the count: a patient's profile (the patient's own phone) or a row
 * of the pending sheet (the request's phone). The phone is worked out here, under the therapist lock, from
 * a patient or request that must be this therapist's; anything else resets nothing, the same as a missing
 * record. The audit row names that patient or request, never the phone (spec 21.1, 21.3).
 */
final class ResetStrikesAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly IStrikeRepository $strikes,
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly BookingPhoneService $phones,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @return int how many strikes were removed
     */
    public function execute(?int $patientId = null, ?int $bookingRequestId = null): int
    {
        $therapist = $this->therapist();
        $therapistId = (int) $therapist->id;

        return DB::transaction(function () use ($therapistId, $patientId, $bookingRequestId): int {
            // Submit reads the strike count under this lock, so a reset never lands halfway through one.
            $this->lock->acquireForTherapist($therapistId);

            [$phoneHash, $entityType, $entityId] = match (true) {
                $patientId !== null => [$this->phones->patientPhoneHash($therapistId, $patientId), 'patient', $patientId],
                $bookingRequestId !== null => [$this->requestPhoneHash($therapistId, $bookingRequestId), 'booking_request', $bookingRequestId],
                default => [null, null, null],
            };

            if ($phoneHash === null) {
                return 0;
            }

            $removed = $this->strikes->deleteFor($therapistId, $phoneHash);

            if ($removed > 0) {
                $this->audit->log(
                    action: AuditAction::BookingStrikeReset,
                    actorId: $therapistId,
                    newValues: ['removed' => $removed],
                    entityType: $entityType,
                    entityId: $entityId,
                    actorType: AuditActorType::Therapist,
                );
            }

            return $removed;
        });
    }

    private function requestPhoneHash(int $therapistId, int $bookingRequestId): ?string
    {
        $request = $this->requests->findById($bookingRequestId);

        if ($request === null || (int) $request->therapist_id !== $therapistId || (string) $request->phone_hash === '') {
            return null;
        }

        return (string) $request->phone_hash;
    }
}
