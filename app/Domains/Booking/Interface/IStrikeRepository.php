<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

interface IStrikeRepository
{
    public function countFor(int $therapistId, string $phoneHash): int;
}
