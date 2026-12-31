<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\WipeExercisesData;
use App\Domains\Exercises\Jobs\WipeExercisesChunkJob;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use App\Domains\Exercises\Support\ExerciseLibraryBatchGuard;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use InvalidArgumentException;
use Throwable;

final class WipeExercisesAction
{
    public const CHUNK_SIZE = 10;

    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
    ) {}

    /**
     * @return array{queued_jobs: int, queued_exercise_ids: int, batch_id: ?string}
     */
    public function execute(WipeExercisesData $data): array
    {
        ExerciseLibraryBatchGuard::assertNoUnfinishedBatch($data->adminUserId);

        if (! $data->wipeAll
            && $data->activeStatus === null
            && ($data->bodyArea === null || trim($data->bodyArea) === '')
            && ($data->targetMuscle === null || trim($data->targetMuscle) === '')
        ) {
            throw new InvalidArgumentException('Choose wipe all, or at least one filter (status, body area, or target muscle).');
        }

        if ($data->activeStatus !== null && ! in_array($data->activeStatus, ['active', 'inactive'], true)) {
            throw new InvalidArgumentException('Status filter must be active or inactive.');
        }

        $ids = $this->exerciseRepository->idsForAdminWipe(
            wipeAll: $data->wipeAll,
            activeStatus: $data->activeStatus,
            bodyArea: $data->bodyArea,
            targetMuscle: $data->targetMuscle,
        );

        $chunks = array_chunk($ids, self::CHUNK_SIZE);
        $jobs = [];

        foreach ($chunks as $chunk) {
            $jobs[] = new WipeExercisesChunkJob(
                exerciseIds: $chunk,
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
        $queuedCount = count($ids);

        AdminExerciseLibraryStatsCache::beginImportBusy();

        $batch = Bus::batch($jobs)
            ->name(ExerciseLibraryBatchGuard::wipeName($adminUserId))
            // A batch queues its jobs on its own connection and queue, not each job's: the chunks run past 90 s,
            // and 'long-bulk' keeps them from holding up the other long jobs.
            ->onConnection('long')
            ->onQueue('long-bulk')
            ->allowFailures()
            ->finally(function (Batch $batch): void {
                try {
                    AdminExerciseLibraryStatsCache::endImportBusy();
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
