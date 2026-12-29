<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Domains\Analytics\Admin\Interface\Repositories\IUserActivityHoursRepository;
use Illuminate\Support\Facades\DB;

final class UserActivityHoursRepository implements IUserActivityHoursRepository
{
    private const int DELETE_BATCH = 5000;

    public function record(int $userId, string $activityDate, int $hour): void
    {
        DB::statement(
            'INSERT INTO user_activity_hours (user_id, activity_date, hour, hits) VALUES (?, ?, ?, 1)
             ON CONFLICT (user_id, activity_date, hour) DO UPDATE SET hits = user_activity_hours.hits + 1',
            [$userId, $activityDate, $hour],
        );
    }

    public function deleteBefore(string $beforeDate): int
    {
        $deleted = 0;

        // Small batches keep each delete short, so the last-seen writes never wait on a long lock.
        do {
            $batch = DB::delete(
                'DELETE FROM user_activity_hours WHERE id IN (
                    SELECT id FROM user_activity_hours WHERE activity_date < ? LIMIT '.self::DELETE_BATCH.'
                )',
                [$beforeDate],
            );
            $deleted += $batch;
        } while ($batch === self::DELETE_BATCH);

        return $deleted;
    }
}
