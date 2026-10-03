<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Interface\IBookingSlugRepository;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use Illuminate\Support\Collection;

final class BookingSlugRepository implements IBookingSlugRepository
{
    public function isTakenByAnother(string $slug, ?int $exceptTherapistId = null): bool
    {
        $live = BookingSettings::query()->where('slug', $slug);
        $history = BookingSlugHistory::query()->where('slug', $slug);

        if ($exceptTherapistId !== null) {
            $live->where('therapist_id', '!=', $exceptTherapistId);
            $history->where('therapist_id', '!=', $exceptTherapistId);
        }

        return $live->exists() || $history->exists();
    }

    public function findHistory(string $slug): ?BookingSlugHistory
    {
        return BookingSlugHistory::query()->where('slug', $slug)->first();
    }

    public function historyFor(int $therapistUserId): Collection
    {
        return BookingSlugHistory::query()
            ->where('therapist_id', $therapistUserId)
            ->orderBy('id')
            ->get();
    }

    public function addHistory(int $therapistUserId, string $slug, string $mode): BookingSlugHistory
    {
        return BookingSlugHistory::query()->create([
            'therapist_id' => $therapistUserId,
            'slug' => $slug,
            'mode' => $mode,
            'created_at' => now(),
        ]);
    }

    public function removeHistory(BookingSlugHistory $entry): void
    {
        $entry->delete();
    }

    public function markAllHistoryDead(int $therapistUserId): void
    {
        BookingSlugHistory::query()
            ->where('therapist_id', $therapistUserId)
            ->update(['mode' => BookingSlugHistory::MODE_DEAD]);
    }
}
