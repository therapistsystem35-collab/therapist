<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Interface\IBookingRequestSweepRepository;
use App\Domains\Booking\Models\BookingOtp;
use App\Domains\Booking\Models\BookingRequest;
use Carbon\CarbonImmutable;

final class BookingRequestSweepRepository implements IBookingRequestSweepRepository
{
    public function expiredPendingIds(CarbonImmutable $now, int $limit): array
    {
        return BookingRequest::query()
            ->where('status', BookingRequestStatus::Pending->value)
            ->whereNotNull('expires_at')
            // expires_at is a naive timestamp stored in the app zone.
            ->where('expires_at', '<=', $now->setTimezone((string) config('app.timezone')))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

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

    public function therapistIdsWithPending(): array
    {
        return BookingRequest::query()
            ->where('status', BookingRequestStatus::Pending->value)
            ->distinct()
            ->pluck('therapist_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function pendingIdsForTherapist(int $therapistId, int $limit): array
    {
        return BookingRequest::query()
            ->where('therapist_id', $therapistId)
            ->where('status', BookingRequestStatus::Pending->value)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function purgeCandidateIds(CarbonImmutable $before, int $limit): array
    {
        $cutoff = $before->setTimezone((string) config('app.timezone'));

        return BookingRequest::query()
            // Not purged yet, or purged before the phone number was part of the purge.
            ->where(fn ($query) => $query->whereNull('purged_at')->orWhereNotNull('phone_e164'))
            ->whereIn('status', [
                BookingRequestStatus::Rejected->value,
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

    public function deleteOtpsCreatedBefore(CarbonImmutable $before): int
    {
        return BookingOtp::query()
            ->where('created_at', '<', $before->setTimezone((string) config('app.timezone')))
            ->delete();
    }
}
