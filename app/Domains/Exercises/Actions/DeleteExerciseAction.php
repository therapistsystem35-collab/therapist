<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\DeleteExerciseData;
use App\Domains\Exercises\Events\ExerciseDeleted;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;

class DeleteExerciseAction
{
    public function __construct(
        private readonly IExerciseRepository $exerciseRepository,
    ) {}

    public function execute(DeleteExerciseData $data): void
    {
        $exercise = $this->exerciseRepository->findById($data->id);

        if ($exercise === null) {
            throw new ModelNotFoundException('Exercise not found.');
        }

        if ($this->exerciseRepository->isReferencedBySessionExercise($data->id)) {
            throw ExerciseCannotBeDeleted::sessionExercisesStillLinked();
        }

        event(new ExerciseDeleted($exercise));

        $this->exerciseRepository->delete($exercise);

        Log::info('Exercise: deleted', [
            'exercise_id' => $data->id,
            'deleted_by' => auth()->id(),
            'deleted_by_email' => auth()->user()?->email,
        ]);
    }
}
