<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\Events\ExerciseUpdated;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseFieldGuard;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Support\NameCasing;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class UpdateExerciseAction
{
    public function __construct(
        private readonly IExerciseRepository $exerciseRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(UpdateExerciseData $data): Exercise
    {
        ExerciseFieldGuard::assertValid(
            $data->name,
            $data->targetMuscle,
            $data->difficultyLevel,
            $data->videoUrl,
        );

        $exercise = $this->exerciseRepository->findById($data->id);

        if ($exercise === null) {
            throw new ModelNotFoundException('Exercise not found.');
        }

        $updated = $this->exerciseRepository->update($exercise, [
            'name' => trim(NameCasing::format($data->name) ?? $data->name),
            'desc' => $data->desc,
            'instructions' => $data->instructions,
            'video_url' => filled($data->videoUrl) ? trim((string) $data->videoUrl) : null,
            'target_munscle' => $data->targetMuscle,
            'body_area' => $data->bodyArea,
            'difficulety_klevel' => $data->difficultyLevel,
            'equipment_needed' => $data->equipmentNeeded,
            'user_id' => $data->userId,
            'is_active' => $data->isActive,
            'is_default' => $data->isDefault,
        ]);

        event(new ExerciseUpdated($updated));

        $this->auditLogService->log(
            'exercise.updated',
            $updated,
            auth()->id() !== null ? (int) auth()->id() : null,
        );

        return $updated;
    }
}
