<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Domains\Analytics\Admin\Interface\Repositories\IUserActivityHoursRepository;
use Illuminate\Support\Facades\DB;

final class UserActivityHoursRepository implements IUserActivityHoursRepository
{
    public function record(int $userId, string $activityDate, int $hour): void
    {
        DB::statement(
            'INSERT INTO user_activity_hours (user_id, activity_date, hour, hits) VALUES (?, ?, ?, 1)
             ON CONFLICT (user_id, activity_date, hour) DO UPDATE SET hits = user_activity_hours.hits + 1',
            [$userId, $activityDate, $hour],
        );
    }
}
