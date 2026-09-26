<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use App\Domains\Exercises\Exceptions\ExerciseLibraryBatchAlreadyRunning;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Ensures at most one unfinished exercise-library Bus batch system-wide.
 */
final class ExerciseLibraryBatchGuard
{
    public static function importName(int $adminUserId): string
    {
        return 'exercise-library-import-'.$adminUserId;
    }

    public static function backfillName(int $adminUserId): string
    {
        return 'exercise-library-images-backfill-'.$adminUserId;
    }

    public static function wipeName(int $adminUserId): string
    {
        return 'exercise-library-wipe-'.$adminUserId;
    }

    public static function isLibraryBatchName(string $name): bool
    {
        return str_starts_with($name, 'exercise-library-import-')
            || str_starts_with($name, 'exercise-library-images-backfill-')
            || str_starts_with($name, 'exercise-library-wipe-');
    }

    /**
     * @param  Builder|\Illuminate\Database\Eloquent\Builder  $query
     */
    public static function constrainToLibraryBatchNames($query): void
    {
        $query->where(function ($inner): void {
            $inner->where('name', 'like', 'exercise-library-import-%')
                ->orWhere('name', 'like', 'exercise-library-images-backfill-%')
                ->orWhere('name', 'like', 'exercise-library-wipe-%');
        });
    }

    public static function assertNoUnfinishedBatch(int $adminUserId = 0): void
    {
        $exists = DB::table('job_batches')
            ->whereNull('finished_at')
            ->where(function ($query): void {
                self::constrainToLibraryBatchNames($query);
            })
            ->exists();

        if ($exists) {
            throw ExerciseLibraryBatchAlreadyRunning::forAdmin();
        }
    }

    public static function latestUnfinishedBatchForAdmin(int $adminUserId): ?object
    {
        if ($adminUserId < 1) {
            return null;
        }

        return DB::table('job_batches')
            ->whereNull('finished_at')
            ->where(function ($query) use ($adminUserId): void {
                $query->where('name', self::importName($adminUserId))
                    ->orWhere('name', self::backfillName($adminUserId))
                    ->orWhere('name', self::wipeName($adminUserId));
            })
            ->orderByDesc('created_at')
            ->first();
    }
}
