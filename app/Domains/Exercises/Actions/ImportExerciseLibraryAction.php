<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\ImportExerciseLibraryData;
use App\Domains\Exercises\Jobs\ImportExerciseLibraryChunkJob;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use App\Domains\Exercises\Support\ExerciseLibraryBatchGuard;
use App\Domains\Exercises\Support\ExerciseXlsxReader;
use App\Domains\Notifications\Events\System\ExerciseLibraryImportFinished;
use App\Domains\Notifications\Services\NotificationService;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use InvalidArgumentException;
use Throwable;

final class ImportExerciseLibraryAction
{
    public const CHUNK_SIZE = 25;

    public function __construct(
        private readonly ExerciseXlsxReader $reader,
    ) {}

    /**
     * @return array{queued_jobs: int, queued_source_ids: int, batch_id: ?string}
     */
    public function execute(ImportExerciseLibraryData $data): array
    {
        ExerciseLibraryBatchGuard::assertNoUnfinishedBatch($data->adminUserId);

        if ($data->fromSourceId !== null && $data->toSourceId !== null && $data->fromSourceId > $data->toSourceId) {
            throw new InvalidArgumentException('Import range from must be less than or equal to to.');
        }

        $sourceIds = $this->reader->sourceIdsInRange($data->fromSourceId, $data->toSourceId);
        $chunks = array_chunk($sourceIds, self::CHUNK_SIZE);
        $jobs = [];

        foreach ($chunks as $chunk) {
            $jobs[] = new ImportExerciseLibraryChunkJob(
                sourceExerciseIds: $chunk,
                adminUserId: $data->adminUserId,
            );
        }

        if ($jobs === []) {
            return [
                'queued_jobs' => 0,
                'queued_source_ids' => 0,
                'batch_id' => null,
            ];
        }

        $adminUserId = $data->adminUserId;
        $queuedSourceCount = count($sourceIds);
        $exercisesUrl = url('/admin-dashboard/exercises');

        AdminExerciseLibraryStatsCache::beginImportBusy();

        $batch = Bus::batch($jobs)
            ->name(ExerciseLibraryBatchGuard::importName($adminUserId))
            // A batch queues its jobs on its own connection and queue, not each job's: the chunks run past 90 s,
            // and 'long-bulk' keeps them from holding up the other long jobs.
            ->onConnection('long')
            ->onQueue('long-bulk')
            ->allowFailures()
            ->finally(function (Batch $batch) use ($adminUserId, $queuedSourceCount, $exercisesUrl): void {
                try {
                    AdminExerciseLibraryStatsCache::endImportBusy();
                } catch (Throwable $e) {
                    report($e);
                }

                try {
                    app(NotificationService::class)->notify(new ExerciseLibraryImportFinished(
                        requestedByUserId: $adminUserId,
                        fromUserId: $adminUserId,
                        queuedSourceCount: $queuedSourceCount,
                        failedJobs: (int) $batch->failedJobs,
                        exercisesUrl: $exercisesUrl,
                    ));
                } catch (Throwable $e) {
                    report($e);
                }
            })
            ->dispatch();

        return [
            'queued_jobs' => count($jobs),
            'queued_source_ids' => $queuedSourceCount,
            'batch_id' => $batch->id,
        ];
    }
}
