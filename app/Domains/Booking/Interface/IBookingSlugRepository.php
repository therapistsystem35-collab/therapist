<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use App\Domains\Booking\Models\BookingSlugHistory;
use Illuminate\Support\Collection;

interface IBookingSlugRepository
{
    /**
     * Whether the slug is the live slug or a retired slug of any therapist
     * other than `$exceptTherapistId`.
     */
    public function isTakenByAnother(string $slug, ?int $exceptTherapistId = null): bool;

    public function findHistory(string $slug): ?BookingSlugHistory;

    /**
     * @return Collection<int, BookingSlugHistory>
     */
    public function historyFor(int $therapistUserId): Collection;

    public function addHistory(int $therapistUserId, string $slug, string $mode): BookingSlugHistory;

    public function removeHistory(BookingSlugHistory $entry): void;

    /**
     * Turns every redirect row of this therapist into a dead one.
     */
    public function markAllHistoryDead(int $therapistUserId): void;
}
