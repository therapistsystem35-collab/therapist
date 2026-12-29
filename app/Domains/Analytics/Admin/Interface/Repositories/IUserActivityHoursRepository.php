<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

interface IUserActivityHoursRepository
{
    /** Inserts the (user, date, hour) row, or bumps hits when it exists. Date and hour are in the user's practice zone. */
    public function record(int $userId, string $activityDate, int $hour): void;

    /** Deletes rows dated before `$beforeDate` (Y-m-d), in batches. Returns how many went. */
    public function deleteBefore(string $beforeDate): int;
}
