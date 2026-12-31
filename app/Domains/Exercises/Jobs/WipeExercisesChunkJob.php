<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Jobs;

use App\Domains\Exercises\Actions\DeleteExerciseAction;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class WipeExercisesChunkJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    /**
     * @param  list<int>  $exerciseIds
     */
    public function __construct(
        public readonly array $exerciseIds,
        public readonly int $adminUserId,
    ) {
        // Its $timeout is above the 'redis' connection's 90 s retry_after (config/queue.php 'long'). On the
        // 'long-bulk' queue, which has its own worker: an import's many chunks never wait in front of the booking
        // sweeps, the notification fan out or a case brief on 'long'.
        $this->onConnection('long')->onQueue('long-bulk');
    }

    public function handle(DeleteExerciseAction $deleteExerciseAction): void
    {
        if ($this->exerciseIds === []) {
            return;
        }

        foreach ($this->exerciseIds as $exerciseId) {
            try {
                $deleteExerciseAction->execute((int) $exerciseId);
            } catch (ExerciseCannotBeDeleted|ModelNotFoundException) {
                continue;
            } catch (Throwable $e) {
                Log::error('Exercise library wipe chunk failed for exercise', [
                    'exercise_id' => $exerciseId,
                    'admin_user_id' => $this->adminUserId,
                    'exception' => $e,
                ]);

                throw $e;
            }
        }
    }
}
