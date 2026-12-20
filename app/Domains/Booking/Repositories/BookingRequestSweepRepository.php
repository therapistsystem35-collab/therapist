<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingOtp;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;

/**
 * The reads the scheduled jobs need (spec 18). Candidates only: every job re-checks each row under
 * the row lock before it changes anything, so a stale candidate list is harmless.
 */
final class BookingRequestSweepRepository
{
    /**
     * Pending requests whose `expires_at` is set and not after $now. Rows without an expiry are never
     * candidates (a direct confirm has none, and a null must not read as "expired").
     *
     * @return list<int>
     */
    public function expiredPendingIds(CarbonImmutable $now, int $limit): array
    {
        return BookingRequest::query()
            ->whereIn('status', BookingRequestStatus::openValues())
            ->whereNotNull('expires_at')
            // expires_at is a naive timestamp stored in the app zone.
            ->where('expires_at', '<=', $now->setTimezone((string) config('app.timezone')))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Pending requests not nudged yet whose `expires_at` is after $now and not after $until: the ones about
     * to expire that the therapist has not been told about (config booking.expiry_nudge_minutes).
     *
     * @return list<int>
     */
    public function nudgeCandidateIds(CarbonImmutable $now, CarbonImmutable $until, int $limit): array
    {
        $zone = (string) config('app.timezone');

        return BookingRequest::query()
            ->where('status', BookingRequestStatus::Pending->value)
            ->whereNull('nudged_at')
            // expires_at is a naive timestamp stored in the app zone.
            ->where('expires_at', '>', $now->setTimezone($zone))
            ->where('expires_at', '<=', $until->setTimezone($zone))
            ->orderBy('expires_at')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Therapists with at least one pending request.
     *
     * @return list<int>
     */
    public function therapistIdsWithPending(): array
    {
        return BookingRequest::query()
            ->whereIn('status', BookingRequestStatus::openValues())
            ->distinct()
            ->pluck('therapist_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @return list<int>
     */
    public function pendingIdsForTherapist(int $therapistId, int $limit): array
    {
        return BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->whereIn('status', BookingRequestStatus::openValues())
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Rejected, expired, cancelled and void requests not purged yet, or purged but still holding a phone number, whose final time is older than $before.
     * The final time is `decided_at`, or `updated_at` for the statuses that have no decision.
     *
     * @return list<int>
     */
    public function purgeCandidateIds(CarbonImmutable $before, int $limit): array
    {
        $cutoff = $before->setTimezone((string) config('app.timezone'));

        return BookingRequest::query()
            // Not purged yet, or purged before the phone number was part of the purge.
            ->where(fn ($query) => $query->whereNull('purged_at')->orWhereNotNull('phone_e164'))
            ->whereIn('status', [
                BookingRequestStatus::Rejected->value,
                BookingRequestStatus::Declined->value,
                BookingRequestStatus::Expired->value,
                BookingRequestStatus::CancelledByPatient->value,
                BookingRequestStatus::Void->value,
            ])
            ->whereRaw('COALESCE(decided_at, updated_at) < ?', [$cutoff])
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Deletes booking_otps created before $before. Returns the number deleted.
     */
    public function deleteOtpsCreatedBefore(CarbonImmutable $before): int
    {
        return BookingOtp::query()
            ->where('created_at', '<', $before->setTimezone((string) config('app.timezone')))
            ->delete();
    }
}
