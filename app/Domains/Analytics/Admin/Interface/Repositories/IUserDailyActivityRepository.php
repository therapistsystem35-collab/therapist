<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

use Carbon\CarbonImmutable;

interface IUserDailyActivityRepository
{
    /** Inserts the day's row, or refreshes last_seen_at and bumps hits when it exists. */
    public function record(int $userId, string $activityDate, CarbonImmutable $seenAt): void;
}
