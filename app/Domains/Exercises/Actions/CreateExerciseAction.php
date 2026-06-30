<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\Events\ExerciseCreated;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseFieldGuard;
use Illuminate\Support\Facades\Log;

class CreateExerciseAction
{
    public function __construct(
        private readonly IExerciseRepository $exerciseRepository,
    ) {}

    public function execute(CreateExerciseData $data): Exercise
    {
        ExerciseFieldGuard::assertValid(
            $data->name,
            $data->targetMuscle,
            $data->difficultyLevel,
        );

        $exercise = $this->exerciseRepository->create([
            'name' => trim($data->name),
            'desc' => $data->desc,
            'instructions' => $data->instructions,
            'target_munscle' => $data->targetMuscle,
            'body_area' => $data->bodyArea,
            'difficulety_klevel' => $data->difficultyLevel,
            'equipment_needed' => $data->equipmentNeeded,
            'user_id' => $data->userId,
            'is_active' => $data->isActive,
            'is_default' => $data->isDefault,
        ]);

        event(new ExerciseCreated($exercise));

        Log::info('Exercise: created', [
            'exercise_id' => (int) $exercise->id,
            'created_by' => auth()->id(),
            'created_by_email' => auth()->user()?->email,
            'scope' => $exercise->user_id ? 'therapist' : 'admin',
        ]);

        return $exercise;
    }
}
