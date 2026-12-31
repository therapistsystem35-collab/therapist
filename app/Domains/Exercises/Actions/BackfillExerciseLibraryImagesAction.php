<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\BackfillExerciseLibraryImagesData;
use App\Domains\Exercises\Jobs\BackfillExerciseLibraryImagesChunkJob;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Support\ExerciseLibraryBatchGuard;
use App\Domains\Notifications\Events\System\ExerciseLibraryImagesBackfillFinished;
use App\Domains\Notifications\Services\NotificationService;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use InvalidArgumentException;
use Throwable;

final class BackfillExerciseLibraryImagesAction
{
    public const CHUNK_SIZE = 25;

    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
    ) {}

    /**
     * @return array{queued_jobs: int, queued_exercise_ids: int, batch_id: ?string}
     */
    public function execute(BackfillExerciseLibraryImagesData $data): array
    {
        ExerciseLibraryBatchGuard::assertNoUnfinishedBatch($data->adminUserId);

        if ($data->fromSourceId !== null && $data->toSourceId !== null && $data->fromSourceId > $data->toSourceId) {
            throw new InvalidArgumentException('Backfill range from must be less than or equal to to.');
        }

        $rows = $this->exerciseRepository->rowsNeedingImportImageBackfill(
            $data->fromSourceId,
            $data->toSourceId,
        );
        $chunks = array_chunk($rows, self::CHUNK_SIZE);
        $jobs = [];

        foreach ($chunks as $chunk) {
            $jobs[] = new BackfillExerciseLibraryImagesChunkJob(
                rows: $chunk,
                adminUserId: $data->adminUserId,
            );
        }

        if ($jobs === []) {
            return [
                'queued_jobs' => 0,
                'queued_exercise_ids' => 0,
                'batch_id' => null,
            ];
        }

        $adminUserId = $data->adminUserId;
        $queuedCount = count($rows);
        $exercisesUrl = url('/admin-dashboard/exercises');

        $batch = Bus::batch($jobs)
            ->name(ExerciseLibraryBatchGuard::backfillName($adminUserId))
            // A batch queues its jobs on its own connection and queue, not each job's: the chunks run past 90 s,
            // and 'long-bulk' keeps them from holding up the other long jobs.
            ->onConnection('long')
            ->onQueue('long-bulk')
            ->allowFailures()
            ->finally(function (Batch $batch) use ($adminUserId, $queuedCount, $exercisesUrl): void {
                try {
                    app(NotificationService::class)->notify(new ExerciseLibraryImagesBackfillFinished(
                        requestedByUserId: $adminUserId,
                        fromUserId: $adminUserId,
                        queuedExerciseCount: $queuedCount,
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
            'queued_exercise_ids' => $queuedCount,
            'batch_id' => $batch->id,
        ];
    }
}
