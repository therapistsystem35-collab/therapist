<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\Events\ExerciseUpdated;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseFieldGuard;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;

class UpdateExerciseAction
{
    public function __construct(
        private readonly IExerciseRepository $exerciseRepository,
    ) {}

    public function execute(UpdateExerciseData $data): Exercise
    {
        ExerciseFieldGuard::assertValid(
            $data->name,
            $data->targetMuscle,
            $data->difficultyLevel,
        );

        $exercise = $this->exerciseRepository->findById($data->id);

        if ($exercise === null) {
            throw new ModelNotFoundException('Exercise not found.');
        }

        $updated = $this->exerciseRepository->update($exercise, [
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

        event(new ExerciseUpdated($updated));

        Log::info('Exercise: updated', [
            'exercise_id' => (int) $updated->id,
            'updated_by' => auth()->id(),
            'updated_by_email' => auth()->user()?->email,
        ]);

        return $updated;
    }
}
