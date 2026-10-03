<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Interface\IBlocklistRepository;
use App\Domains\Booking\Models\BookingBlocklistEntry;

final class BlocklistRepository implements IBlocklistRepository
{
    public function isBlocked(int $therapistId, string $phoneHash): bool
    {
        return BookingBlocklistEntry::query()
            ->where('therapist_id', $therapistId)
            ->where('phone_hash', $phoneHash)
            ->exists();
    }
}
