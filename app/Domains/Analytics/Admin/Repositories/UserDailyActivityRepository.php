<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Domains\Analytics\Admin\Interface\Repositories\IUserDailyActivityRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class UserDailyActivityRepository implements IUserDailyActivityRepository
{
    public function record(int $userId, string $activityDate, CarbonImmutable $seenAt): void
    {
        DB::table('user_daily_activity')->upsert(
            [[
                'user_id' => $userId,
                'activity_date' => $activityDate,
                'first_seen_at' => $seenAt,
                'last_seen_at' => $seenAt,
                'hits' => 1,
            ]],
            ['user_id', 'activity_date'],
            ['last_seen_at'],
        );
    }
}
