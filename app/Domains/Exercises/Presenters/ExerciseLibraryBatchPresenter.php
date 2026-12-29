<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Presenters;

use App\Domains\Exercises\Support\ExerciseLibraryBatchGuard;

/**
 * The admin library import page's batch progress bar and the answer of a queued import, backfill or wipe.
 */
final class ExerciseLibraryBatchPresenter
{
    /**
     * @param  object|null  $batch  a `job_batches` row ({@see ExerciseLibraryBatchGuard::latestUnfinishedBatchForAdmin()})
     * @return array{active: bool, percent: int, processed: int, total: int, label: string, kind: string}
     */
    public static function progress(?object $batch): array
    {
        if ($batch === null) {
            return ['active' => false, 'percent' => 0, 'processed' => 0, 'total' => 0, 'label' => '', 'kind' => ''];
        }

        $total = max(0, (int) $batch->total_jobs);
        $processed = max(0, $total - max(0, (int) $batch->pending_jobs));
        $kind = str_contains((string) $batch->name, 'images-backfill')
            ? 'backfill'
            : (str_contains((string) $batch->name, 'wipe') ? 'wipe' : 'import');

        return [
            'active' => true,
            'percent' => $total > 0 ? (int) min(100, round(($processed / $total) * 100)) : 0,
            'processed' => $processed,
            'total' => $total,
            'label' => match ($kind) {
                'backfill' => 'Attaching missing covers',
                'wipe' => 'Deleting exercises',
                default => 'Importing exercise library',
            },
            'kind' => $kind,
        ];
    }

    /**
     * @param  'import'|'backfill'|'wipe'  $kind
     * @return array{kind: string, queued: int, jobs: int}
     */
    public static function queued(string $kind, int $count, int $jobs): array
    {
        return ['kind' => $kind, 'queued' => $count, 'jobs' => $jobs];
    }
}
