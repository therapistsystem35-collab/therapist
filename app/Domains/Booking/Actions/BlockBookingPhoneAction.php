<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Repositories\BlockedPhoneRepository;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * "Block this number" on a row of the pending sheet (v1.8). Puts the request's phone on the signed in
 * therapist's own blocklist: from then on that number gets the same generic blocked message as a number
 * at the strike limit, and cannot book online with this therapist. Manual booking is never affected.
 *
 * The phone is read here, under the therapist lock, from a request that must be this therapist's;
 * anything else blocks nothing, the same as a missing record. Idempotent. The audit row names the
 * request, never the phone (spec 21.1, 21.3).
 *
 * The request itself stays pending: the therapist rejects or lets it expire as they choose.
 */
final class BlockBookingPhoneAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly BlockedPhoneRepository $blocked,
        private readonly BookingLockService $lock,
        private readonly IBookingRequestRepository $requests,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @return bool true when the number is on the list after the call and was not before
     */
    public function execute(int $bookingRequestId): bool
    {
        $therapistId = (int) $this->therapist()->id;

        return DB::transaction(function () use ($therapistId, $bookingRequestId): bool {
            // Submit reads the blocklist under this lock, so a block never lands halfway through one.
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findById($bookingRequestId);

            if ($request === null || (int) $request->therapist_id !== $therapistId || (string) $request->phone_hash === '') {
                return false;
            }

            $added = $this->blocked->add(
                $therapistId,
                (string) $request->phone_hash,
                $this->hint((string) $request->phone_e164),
                CarbonImmutable::now(),
            );

            if ($added) {
                $this->audit->log(
                    action: 'booking_blocklist.added',
                    actorId: $therapistId,
                    newValues: ['source' => 'pending_sheet'],
                    entityType: 'booking_request',
                    entityId: $bookingRequestId,
                    actorType: AuditActorType::Therapist,
                );
            }

            return $added;
        });
    }

    /**
     * The last three digits, enough to tell two rows of the list apart.
     */
    private function hint(string $e164): ?string
    {
        $digits = preg_replace('/\D+/', '', $e164) ?? '';

        return strlen($digits) >= 3 ? substr($digits, -3) : null;
    }
}
