<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use Carbon\CarbonImmutable;

/**
 * The reads the scheduled jobs need (spec 18). Candidates only: every job re-checks each row under
 * the row lock before it changes anything, so a stale candidate list is harmless.
 */
interface IBookingRequestSweepRepository
{
    /**
     * Pending requests whose `expires_at` is set and not after $now. Rows without an expiry are never
     * candidates (a direct confirm has none, and a null must not read as "expired").
     *
     * @return list<int>
     */
    public function expiredPendingIds(CarbonImmutable $now, int $limit): array;

    /**
     * Pending requests not nudged yet whose `expires_at` is after $now and not after $until: the ones about
     * to expire that the therapist has not been told about (config booking.expiry_nudge_minutes).
     *
     * @return list<int>
     */
    public function nudgeCandidateIds(CarbonImmutable $now, CarbonImmutable $until, int $limit): array;

    /**
     * Therapists with at least one pending request.
     *
     * @return list<int>
     */
    public function therapistIdsWithPending(): array;

    /**
     * @return list<int>
     */
    public function pendingIdsForTherapist(int $therapistId, int $limit): array;

    /**
     * Rejected, expired, cancelled and void requests not purged yet, or purged but still holding a phone number, whose final time is older than $before.
     * The final time is `decided_at`, or `updated_at` for the statuses that have no decision.
     *
     * @return list<int>
     */
    public function purgeCandidateIds(CarbonImmutable $before, int $limit): array;

    /**
     * Deletes booking_otps created before $before. Returns the number deleted.
     */
    public function deleteOtpsCreatedBefore(CarbonImmutable $before): int;
}
