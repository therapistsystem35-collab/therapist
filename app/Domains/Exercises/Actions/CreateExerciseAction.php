<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\Events\ExerciseCreated;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseInstructionsComposer;

class CreateExerciseAction
{
    public function __construct(
        private readonly IExerciseRepository $exerciseRepository,
    ) {}

    public function execute(CreateExerciseData $data): Exercise
    {
        $instructions = ExerciseInstructionsComposer::compose(
            $data->instructions,
            $data->programType,
            $data->programDuration,
            $data->programSets,
            $data->programReps,
            $data->videoUrl,
        );

        $exercise = $this->exerciseRepository->create([
            'name' => $data->name,
            'desc' => $data->desc,
            'instructions' => $instructions,
            'target_munscle' => $data->targetMuscle,
            'body_area' => $data->bodyArea,
            'difficulety_klevel' => $data->difficultyLevel,
            'equipment_needed' => $data->equipmentNeeded,
        ]);

        event(new ExerciseCreated($exercise));

        return $exercise;
    }
}
