<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Support\ResolvesBookingTherapist;
use Illuminate\Support\Facades\DB;

/**
 * "Reset strikes" for one phone (spec 14.4). Clears every strike this therapist recorded for the phone,
 * so a number at the strike limit can book online again. Only the signed in therapist's own strikes are
 * touched. The next missed online appointment starts a new count.
 */
final class ResetStrikesAction
{
    use ResolvesBookingTherapist;

    public function __construct(
        private readonly IStrikeRepository $strikes,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @return int how many strikes were removed
     */
    public function execute(string $phoneHash): int
    {
        $therapist = $this->therapist();

        return DB::transaction(function () use ($therapist, $phoneHash): int {
            $removed = $this->strikes->deleteFor((int) $therapist->id, $phoneHash);

            if ($removed > 0) {
                $this->audit->log(
                    action: 'booking_strike.reset',
                    actorId: (int) $therapist->id,
                    newValues: ['removed' => $removed],
                    entityType: 'booking_strike',
                    entityId: null,
                    actorType: AuditActorType::Therapist,
                );
            }

            return $removed;
        });
    }
}
