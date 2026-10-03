<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

use App\Domains\Booking\Models\BookingBlocklistEntry;
use Illuminate\Support\Collection;

interface IBlocklistRepository
{
    public function isBlocked(int $therapistId, string $phoneHash): bool;

    /**
     * Idempotent: blocking a phone twice keeps one row. A new note replaces an empty one.
     */
    public function add(int $therapistId, string $phoneHash, ?string $note, int $createdBy): BookingBlocklistEntry;

    public function findOwned(int $therapistId, int $entryId): ?BookingBlocklistEntry;

    public function remove(BookingBlocklistEntry $entry): void;

    /**
     * @return Collection<int, BookingBlocklistEntry>
     */
    public function listFor(int $therapistId): Collection;
}
