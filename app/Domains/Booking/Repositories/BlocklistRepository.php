<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Interface\IBlocklistRepository;
use App\Domains\Booking\Models\BookingBlocklistEntry;
use Illuminate\Support\Collection;

final class BlocklistRepository implements IBlocklistRepository
{
    public function isBlocked(int $therapistId, string $phoneHash): bool
    {
        return BookingBlocklistEntry::query()
            ->where('therapist_id', $therapistId)
            ->where('phone_hash', $phoneHash)
            ->exists();
    }

    public function add(int $therapistId, string $phoneHash, ?string $note, int $createdBy): BookingBlocklistEntry
    {
        $entry = BookingBlocklistEntry::query()->firstOrCreate(
            ['therapist_id' => $therapistId, 'phone_hash' => $phoneHash],
            ['note' => $note, 'created_by' => $createdBy, 'created_at' => now()],
        );

        if (! $entry->wasRecentlyCreated && $note !== null && trim((string) $entry->note) === '') {
            $entry->forceFill(['note' => $note])->save();
        }

        return $entry;
    }

    public function findOwned(int $therapistId, int $entryId): ?BookingBlocklistEntry
    {
        return BookingBlocklistEntry::query()->where('therapist_id', $therapistId)->whereKey($entryId)->first();
    }

    public function remove(BookingBlocklistEntry $entry): void
    {
        $entry->delete();
    }

    public function listFor(int $therapistId): Collection
    {
        return BookingBlocklistEntry::query()->where('therapist_id', $therapistId)->orderByDesc('created_at')->orderByDesc('id')->get();
    }
}
