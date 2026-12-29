<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Models\BookingBlockedPhone;
use App\Domains\Booking\Repositories\BlockedPhoneRepository;
use App\Domains\Booking\Services\BookingLockService;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Support\BookingText;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The platform admin blocks a number from online booking, for one therapist or for all of them.
 * Manual booking by a therapist is never affected, and booked appointments stay. A waiting request from
 * the number can only be rejected (AcceptBookingRequestAction). Idempotent per scope. The audit row
 * names the admin and the row, never the number.
 */
final class BlockBookingPhoneAction
{
    public const int REASON_MAX = 500;

    public function __construct(
        private readonly BlockedPhoneRepository $blocked,
        private readonly BookingPhoneService $phones,
        private readonly BookingLockService $lock,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * @param  int|null  $therapistId  null blocks every therapist
     * @return array{0: BookingBlockedPhone, 1: bool} the row and whether it was added now
     */
    public function execute(User $admin, string $phone, ?int $therapistId, string $reason): array
    {
        abort_unless($admin->isAdmin(), 403);

        try {
            $parsed = $this->phones->parse($phone, checkCountry: false);
        } catch (InvalidBookingPhoneException) {
            throw ValidationException::withMessages(['phone' => [__('booking.blocked.invalid_phone')]]);
        }

        $reason = BookingText::line($reason);

        if ($reason === '' || mb_strlen($reason) > self::REASON_MAX) {
            throw ValidationException::withMessages(['reason' => [__('booking.blocked.reason_required')]]);
        }

        if ($therapistId !== null && User::query()->find($therapistId)?->isTherapist() !== true) {
            throw ValidationException::withMessages(['therapist_id' => [__('booking.blocked.unknown_therapist')]]);
        }

        return DB::transaction(function () use ($admin, $parsed, $therapistId, $reason): array {
            // A submit reads the blocklist under the therapist lock, so a block never lands halfway through
            // one. A block for everyone takes no single lock: the submit re-reads it inside its transaction.
            if ($therapistId !== null) {
                $this->lock->acquireForTherapist($therapistId);
            }

            [$row, $added] = $this->blocked->add(
                $therapistId,
                $parsed->hash,
                substr(preg_replace('/\D+/', '', $parsed->e164) ?? '', -3),
                $parsed->e164,
                $reason,
                (int) $admin->id,
                CarbonImmutable::now(),
            );

            if ($added) {
                $this->audit->log(
                    action: AuditAction::BookingBlocklistAdded,
                    actorId: (int) $admin->id,
                    newValues: ['source' => 'admin', 'scope' => $therapistId === null ? 'all' : 'therapist', 'therapist_id' => $therapistId],
                    entityType: 'booking_blocked_phone',
                    entityId: (int) $row->id,
                    actorType: AuditActorType::Admin,
                );
            }

            return [$row, $added];
        });
    }
}
