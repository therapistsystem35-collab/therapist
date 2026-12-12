<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Models\BookingBlockedPhone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * A therapist's blocklist for online booking, per phone hash. Every read and write names the therapist.
 */
final class BlockedPhoneRepository
{
    public function isBlocked(int $therapistId, string $phoneHash): bool
    {
        return BookingBlockedPhone::query()
            ->where('therapist_id', $therapistId)
            ->where('phone_hash', $phoneHash)
            ->exists();
    }

    /**
     * Idempotent: a number already on the list stays as it is.
     *
     * @return bool true when the number was added now
     */
    public function add(int $therapistId, string $phoneHash, ?string $hint, CarbonImmutable $at): bool
    {
        $row = BookingBlockedPhone::query()->firstOrCreate(
            ['therapist_id' => $therapistId, 'phone_hash' => $phoneHash],
            ['phone_hint' => $hint, 'created_at' => $at->setTimezone((string) config('app.timezone'))],
        );

        return $row->wasRecentlyCreated;
    }

    public function findOwned(int $therapistId, int $id): ?BookingBlockedPhone
    {
        return BookingBlockedPhone::query()->where('therapist_id', $therapistId)->find($id);
    }

    public function remove(BookingBlockedPhone $row): void
    {
        $row->delete();
    }

    /**
     * @return Collection<int, BookingBlockedPhone>
     */
    public function listFor(int $therapistId): Collection
    {
        return BookingBlockedPhone::query()
            ->where('therapist_id', $therapistId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }
}
