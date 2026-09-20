<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use App\Domains\Exercises\Exceptions\ExerciseLibraryBatchAlreadyRunning;
use Illuminate\Support\Facades\DB;

/**
 * Ensures one unfinished exercise-library Bus batch per admin at a time.
 */
final class ExerciseLibraryBatchGuard
{
    public static function assertNoUnfinishedBatch(int $adminUserId): void
    {
        if ($adminUserId < 1) {
            return;
        }

        $exists = DB::table('job_batches')
            ->whereNull('finished_at')
            ->where(function ($query) use ($adminUserId): void {
                $query->where('name', 'exercise-library-import-'.$adminUserId)
                    ->orWhere('name', 'exercise-library-images-backfill-'.$adminUserId);
            })
            ->exists();

        if ($exists) {
            throw ExerciseLibraryBatchAlreadyRunning::forAdmin();
        }
    }
}
