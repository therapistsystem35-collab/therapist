<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\Events\ExerciseUpdated;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseInstructionsComposer;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class UpdateExerciseAction
{
    public function __construct(
        private readonly IExerciseRepository $exerciseRepository,
    ) {}

    public function execute(UpdateExerciseData $data): Exercise
    {
        $exercise = $this->exerciseRepository->findById($data->id);

        if ($exercise === null) {
            throw new ModelNotFoundException('Exercise not found.');
        }

        $instructions = ExerciseInstructionsComposer::compose(
            $data->instructions,
            $data->programType,
            $data->programDuration,
            $data->programSets,
            $data->programReps,
            $data->videoUrl,
        );

        $updated = $this->exerciseRepository->update($exercise, [
            'name' => $data->name,
            'desc' => $data->desc,
            'instructions' => $instructions,
            'target_munscle' => $data->targetMuscle,
            'body_area' => $data->bodyArea,
            'difficulety_klevel' => $data->difficultyLevel,
            'equipment_needed' => $data->equipmentNeeded,
        ]);

        event(new ExerciseUpdated($updated));

        return $updated;
    }
}
