<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Interface\IBlocklistRepository;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Illuminate\Support\Facades\DB;

/**
 * Removes one of the signed in therapist's blocklist entries (spec 14.5). Another therapist's entry
 * is the same as a missing one.
 */
final class UnblockPhoneAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly IBlocklistRepository $blocklist,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(int $entryId): bool
    {
        $therapist = $this->therapist();

        return DB::transaction(function () use ($therapist, $entryId): bool {
            $entry = $this->blocklist->findOwned((int) $therapist->id, $entryId);

            if ($entry === null) {
                return false;
            }

            $this->blocklist->remove($entry);

            $this->audit->log(
                action: 'booking_blocklist.removed',
                actorId: (int) $therapist->id,
                newValues: [],
                entityType: 'booking_blocklist',
                entityId: $entryId,
                actorType: AuditActorType::Therapist,
            );

            return true;
        });
    }
}
