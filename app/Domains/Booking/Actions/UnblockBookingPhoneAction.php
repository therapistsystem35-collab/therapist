<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Repositories\BlockedPhoneRepository;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Illuminate\Support\Facades\DB;

/**
 * "Unblock" on the blocked numbers list of the Booking tab (v1.8). Only a row of the signed in
 * therapist's own list is removed; another therapist's id looks the same as a missing one.
 */
final class UnblockBookingPhoneAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly BlockedPhoneRepository $blocked,
        private readonly BookingLockService $lock,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @return bool true when a row was removed
     */
    public function execute(int $blockedPhoneId): bool
    {
        $therapistId = (int) $this->therapist()->id;

        return DB::transaction(function () use ($therapistId, $blockedPhoneId): bool {
            $this->lock->acquireForTherapist($therapistId);

            $row = $this->blocked->findOwned($therapistId, $blockedPhoneId);

            if ($row === null) {
                return false;
            }

            $this->blocked->remove($row);

            $this->audit->log(
                action: 'booking_blocklist.removed',
                actorId: $therapistId,
                newValues: ['source' => 'blocked_numbers'],
                entityType: 'booking_blocked_phone',
                entityId: $blockedPhoneId,
                actorType: AuditActorType::Therapist,
            );

            return true;
        });
    }
}
