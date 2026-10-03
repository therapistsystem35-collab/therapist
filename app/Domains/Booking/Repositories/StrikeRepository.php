<?php

declare(strict_types=1);

namespace App\Domains\Booking\Repositories;

use App\Domains\Booking\Interface\IStrikeRepository;
use App\Domains\Booking\Models\BookingStrike;

final class StrikeRepository implements IStrikeRepository
{
    public function countFor(int $therapistId, string $phoneHash): int
    {
        return BookingStrike::query()
            ->where('therapist_id', $therapistId)
            ->where('phone_hash', $phoneHash)
            ->count();
    }
}
