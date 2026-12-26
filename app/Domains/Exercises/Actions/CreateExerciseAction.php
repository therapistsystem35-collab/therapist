<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use App\Domains\Exercises\Support\ExerciseFieldGuard;
use App\Domains\Users\Support\NameCasing;

class CreateExerciseAction
{
    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(CreateExerciseData $data): Exercise
    {
        ExerciseFieldGuard::assertValid(
            $data->name,
            $data->targetMuscle,
            $data->difficultyLevel,
            $data->videoUrl,
            $data->desc,
            $data->instructions,
            $data->bodyArea,
            $data->equipmentNeeded,
        );

        $exercise = $this->exerciseRepository->create([
            'source_exercise_id' => $data->sourceExerciseId,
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

        $this->auditLogService->log(
            AuditAction::ExerciseCreated,
            $exercise,
            auth()->id() !== null ? (int) auth()->id() : null,
            [],
            [
                'scope' => $exercise->user_id ? 'therapist' : 'admin',
            ],
        );

        AdminExerciseLibraryStatsCache::forgetUnlessImportBusy();

        return $exercise;
    }
}
