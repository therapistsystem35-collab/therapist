<?php

declare(strict_types=1);

namespace App\Domains\Booking\Actions;

use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\BookingRequestExpiringSoon;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Interface\IBookingRequestSweepRepository;
use App\Domains\Booking\Interface\Services\IBookingLockService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * "This request expires soon" (Part C, C2): runs after the expiry sweep in ExpireBookingRequestsJob, every
 * 5 minutes. A pending request with less than `booking.expiry_nudge_minutes` left is marked `nudged_at` and,
 * after commit, the therapist gets one in-app notice. Off with `booking.expiry_nudge_enabled`.
 *
 * Idempotent through the column, not a cache key: the mark is in the same transaction as the claim, so a
 * second run, a second worker or a cache flush never sends it again, and a rolled back mark sends nothing.
 * Each request is its own transaction under the therapist lock and the row lock, like the sweep, so a
 * request answered meanwhile is skipped.
 */
final class NudgeExpiringBookingRequestsAction
{
    private const int BATCH = 200;

    public function __construct(
        private readonly IBookingRequestSweepRepository $sweep,
        private readonly IBookingRequestRepository $requests,
        private readonly IBookingLockService $lock,
    ) {}

    /**
     * @return int the number of requests nudged
     */
    public function execute(?CarbonImmutable $now = null): int
    {
        if (! (bool) config('booking.expiry_nudge_enabled', true)) {
            return 0;
        }

        $now ??= CarbonImmutable::now();
        $until = $now->addMinutes(max(1, (int) config('booking.expiry_nudge_minutes', 120)));
        $nudged = 0;

        foreach ($this->sweep->nudgeCandidateIds($now, $until, self::BATCH) as $id) {
            if ($this->nudge($id, $now, $until)) {
                $nudged++;
            }
        }

        return $nudged;
    }

    private function nudge(int $id, CarbonImmutable $now, CarbonImmutable $until): bool
    {
        $candidate = $this->requests->findById($id);

        if ($candidate === null) {
            return false;
        }

        return DB::transaction(function () use ($id, $now, $until, $candidate): bool {
            $therapistId = (int) $candidate->therapist_id;
            $this->lock->acquireForTherapist($therapistId);

            $request = $this->requests->findForUpdate($id);

            if ($request === null
                || $request->status !== BookingRequestStatus::Pending
                || $request->nudged_at !== null
                || $request->expires_at === null) {
                return false;
            }

            $expires = CarbonImmutable::instance($request->expires_at);

            // Re-checked under the lock: already expired is the sweep's, further off is a later run's.
            if ($expires->lte($now) || $expires->gt($until)) {
                return false;
            }

            $request->forceFill(['nudged_at' => $now]);
            $this->requests->save($request);

            DB::afterCommit(fn () => BookingRequestExpiringSoon::dispatch($id, $therapistId));

            return true;
        });
    }
}
