<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\Events\ExerciseCreated;
use App\Domains\Exercises\Interface\Repositories\IExerciseRepository;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Support\ExerciseFieldGuard;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Support\NameCasing;

class CreateExerciseAction
{
    public function __construct(
        private readonly IExerciseRepository $exerciseRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(CreateExerciseData $data): Exercise
    {
        ExerciseFieldGuard::assertValid(
            $data->name,
            $data->targetMuscle,
            $data->difficultyLevel,
            $data->videoUrl,
        );

        $exercise = $this->exerciseRepository->create([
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

        event(new ExerciseCreated($exercise));

        $this->auditLogService->log(
            'exercise.created',
            $exercise,
            auth()->id() !== null ? (int) auth()->id() : null,
            [],
            [
                'scope' => $exercise->user_id ? 'therapist' : 'admin',
            ],
        );

        return $exercise;
    }
}
