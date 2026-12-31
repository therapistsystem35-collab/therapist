<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Jobs;

use App\Domains\Exercises\Actions\AttachImportExerciseImageAction;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class BackfillExerciseLibraryImagesChunkJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    /**
     * @param  list<array{id: int, source_exercise_id: int}>  $rows
     */
    public function __construct(
        public readonly array $rows,
        public readonly int $adminUserId,
    ) {
        // Its $timeout is above the 'redis' connection's 90 s retry_after (config/queue.php 'long'). On the
        // 'long-bulk' queue, which has its own worker: an import's many chunks never wait in front of the booking
        // sweeps, the notification fan out or a case brief on 'long'.
        $this->onConnection('long')->onQueue('long-bulk');
    }

    public function handle(AttachImportExerciseImageAction $attachAction): void
    {
        foreach ($this->rows as $row) {
            $exerciseId = (int) ($row['id'] ?? 0);
            $sourceExerciseId = (int) ($row['source_exercise_id'] ?? 0);

            if ($exerciseId <= 0 || $sourceExerciseId <= 0) {
                continue;
            }

            try {
                $attachAction->execute($exerciseId, $sourceExerciseId, $this->adminUserId);
            } catch (Throwable $e) {
                Log::error('Exercise library image backfill chunk: row failed', [
                    'exercise_id' => $exerciseId,
                    'source_exercise_id' => $sourceExerciseId,
                    'exception' => $e,
                ]);
            }
        }
    }
}
