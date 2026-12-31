<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Jobs;

use App\Domains\Exercises\Actions\ImportSingleExerciseFromLibraryRowAction;
use App\Domains\Exercises\Support\ExerciseXlsxReader;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ImportExerciseLibraryChunkJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    /**
     * @param  list<int>  $sourceExerciseIds
     */
    public function __construct(
        public readonly array $sourceExerciseIds,
        public readonly int $adminUserId,
    ) {
        // Its $timeout is above the 'redis' connection's 90 s retry_after (config/queue.php 'long'). On the
        // 'long-bulk' queue, which has its own worker: an import's many chunks never wait in front of the booking
        // sweeps, the notification fan out or a case brief on 'long'.
        $this->onConnection('long')->onQueue('long-bulk');
    }

    public function handle(
        ExerciseXlsxReader $reader,
        ImportSingleExerciseFromLibraryRowAction $importRowAction,
    ): void {
        if ($this->sourceExerciseIds === []) {
            return;
        }

        $min = min($this->sourceExerciseIds);
        $max = max($this->sourceExerciseIds);
        $wanted = array_fill_keys($this->sourceExerciseIds, true);
        $rowsBySourceId = [];

        foreach ($reader->rows($min, $max) as $row) {
            if (! isset($wanted[$row->sourceExerciseId])) {
                continue;
            }

            $rowsBySourceId[$row->sourceExerciseId] = $row;
        }

        foreach ($this->sourceExerciseIds as $sourceExerciseId) {
            try {
                $row = $rowsBySourceId[$sourceExerciseId] ?? null;
                if ($row === null) {
                    Log::warning('Exercise library import chunk: row not found', [
                        'source_exercise_id' => $sourceExerciseId,
                    ]);

                    continue;
                }

                $importRowAction->execute($row, $this->adminUserId);
            } catch (Throwable $e) {
                Log::error('Exercise library import chunk: row failed', [
                    'source_exercise_id' => $sourceExerciseId,
                    'exception' => $e,
                ]);
            }
        }
    }
}
