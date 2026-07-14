<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\DeleteExerciseData;
use App\Domains\Exercises\Events\ExerciseDeleted;
use App\Domains\Exercises\Exceptions\ExerciseCannotBeDeleted;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class DeleteExerciseAction
{
    public function __construct(
        private readonly IExerciseRepository $exerciseRepository,
        private readonly IAuditLogService $auditLogService,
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

        $this->auditLogService->log(
            'exercise.deleted',
            $exercise,
            auth()->id() !== null ? (int) auth()->id() : null,
            [],
            ['exercise_id' => $data->id],
        );
    }
}
