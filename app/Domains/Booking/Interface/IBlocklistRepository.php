<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface;

interface IBlocklistRepository
{
    public function isBlocked(int $therapistId, string $phoneHash): bool;
}
