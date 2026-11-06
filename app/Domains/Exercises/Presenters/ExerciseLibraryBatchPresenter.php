<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Presenters;

/**
 * The admin library import page's batch progress bar and the answer of a queued import, backfill or wipe.
 */
final class ExerciseLibraryBatchPresenter
{
    /**
     * @param  object|null  $batch  a `job_batches` row ({@see \App\Domains\Exercises\Support\ExerciseLibraryBatchGuard::latestUnfinishedBatchForAdmin()})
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
     * @return array{kind: string, queued: int, jobs: int, message: string}
     */
    public static function queued(string $kind, int $count, int $jobs): array
    {
        $message = match ($kind) {
            'backfill' => $count === 0
                ? 'No imported exercises are missing cover images.'
                : "Queued cover attach for {$count} exercise(s) across {$jobs} job(s).",
            'wipe' => $count === 0
                ? 'No matching exercises available to delete (session-linked rows are kept).'
                : "Queued delete for {$count} exercise(s) across {$jobs} job(s).",
            default => $count === 0
                ? 'No matching rows found for that selection.'
                : "Queued {$count} exercises across {$jobs} job(s). Already imported rows will be skipped.",
        };

        return ['kind' => $kind, 'queued' => $count, 'jobs' => $jobs, 'message' => $message];
    }
}
