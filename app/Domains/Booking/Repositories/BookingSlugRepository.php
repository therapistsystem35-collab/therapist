<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use Illuminate\Support\Collection;

final class BookingSlugRepository
{
    /**
     * Whether the slug is the live slug or a retired slug of any therapist
     * other than `$exceptTherapistId`. Compared case insensitively.
     */
    public function isTakenByAnother(string $slug, ?int $exceptTherapistId = null): bool
    {
        $live = BookingSettings::query()->whereRaw('lower(slug) = ?', [strtolower($slug)]);
        $history = BookingSlugHistory::query()->whereRaw('lower(slug) = ?', [strtolower($slug)]);

        if ($exceptTherapistId !== null) {
            $live->where('therapist_id', '!=', $exceptTherapistId);
            $history->where('therapist_id', '!=', $exceptTherapistId);
        }

        return $live->exists() || $history->exists();
    }

    public function findHistory(string $slug): ?BookingSlugHistory
    {
        return BookingSlugHistory::query()->whereRaw('lower(slug) = ?', [strtolower($slug)])->first();
    }

    /**
     * @return Collection<int, BookingSlugHistory>
     */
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

    /**
     * Turns every redirect row of this therapist into a dead one.
     */
    public function markAllHistoryDead(int $therapistUserId): void
    {
        BookingSlugHistory::query()
            ->where('therapist_id', $therapistUserId)
            ->update(['mode' => BookingSlugHistory::MODE_DEAD]);
    }
}
