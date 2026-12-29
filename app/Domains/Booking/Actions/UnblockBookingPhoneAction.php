<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Repositories\BlockedPhoneRepository;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The platform admin lifts one block. Therapists cannot.
 */
final class UnblockBookingPhoneAction
{
    public function __construct(
        private readonly BlockedPhoneRepository $blocked,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @return bool true when a row was removed
     */
    public function execute(User $admin, int $blockedPhoneId): bool
    {
        abort_unless($admin->isAdmin(), 403);

        return DB::transaction(function () use ($admin, $blockedPhoneId): bool {
            $row = $this->blocked->find($blockedPhoneId);

            if ($row === null) {
                return false;
            }

            $therapistId = $row->therapist_id !== null ? (int) $row->therapist_id : null;
            $this->blocked->remove($row);

            $this->audit->log(
                action: AuditAction::BookingBlocklistRemoved,
                actorId: (int) $admin->id,
                newValues: ['source' => 'admin', 'scope' => $therapistId === null ? 'all' : 'therapist', 'therapist_id' => $therapistId],
                entityType: 'booking_blocked_phone',
                entityId: $blockedPhoneId,
                actorType: AuditActorType::Admin,
            );

            return true;
        });
    }
}
