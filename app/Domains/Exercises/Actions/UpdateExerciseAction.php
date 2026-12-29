<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Exercises\DTO\UpdateExerciseData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use App\Domains\Exercises\Support\ExerciseFieldGuard;
use App\Domains\Users\Support\NameCasing;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class UpdateExerciseAction
{
    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(UpdateExerciseData $data): Exercise
    {
        $exercise = $this->exerciseRepository->findById($data->id);

        if ($exercise === null) {
            throw new ModelNotFoundException('Exercise not found.');
        }

        // Only the columns the caller supplied are validated and written, so an
        // omitted column keeps its stored value. A supplied null/empty clears it.
        ExerciseFieldGuard::assertValid(
            $data->provides('name') ? $data->name : (string) $exercise->name,
            $this->changedChoice($data, 'target_munscle', $data->targetMuscle, $exercise->target_munscle),
            $this->changedChoice($data, 'difficulety_klevel', $data->difficultyLevel, $exercise->difficulety_klevel),
            $data->provides('video_url') ? $data->videoUrl : null,
            $data->provides('desc') ? $data->desc : null,
            $data->provides('instructions') ? $data->instructions : null,
            $data->provides('body_area') ? $data->bodyArea : null,
            $data->provides('equipment_needed') ? $data->equipmentNeeded : null,
        );

        $values = [
            'name' => trim(NameCasing::format($data->name) ?? $data->name),
            'desc' => $data->desc,
            'instructions' => $data->instructions,
            'video_url' => filled($data->videoUrl) ? trim((string) $data->videoUrl) : null,
            'target_munscle' => $data->targetMuscle,
            'body_area' => $data->bodyArea,
            'difficulety_klevel' => $data->difficultyLevel,
            'equipment_needed' => $data->equipmentNeeded,
            'is_active' => $data->isActive,
        ];

        $attributes = array_filter(
            $values,
            static fn (string $column): bool => $data->provides($column),
            ARRAY_FILTER_USE_KEY,
        );
        $attributes['user_id'] = $data->userId;
        $attributes['is_default'] = $data->isDefault;

        $updated = $this->exerciseRepository->update($exercise, $attributes);

        $this->auditLogService->log(
            AuditAction::ExerciseUpdated,
            $updated,
            auth()->id() !== null ? (int) auth()->id() : null,
        );

        AdminExerciseLibraryStatsCache::forget();

        return $updated;
    }

    /**
     * The value to check against the catalog: only a supplied value that differs from the stored
     * one. A legacy off-catalog value that is saved back unchanged is not a new choice.
     */
    private function changedChoice(UpdateExerciseData $data, string $column, ?string $value, mixed $stored): ?string
    {
        if (! $data->provides($column) || $value === $stored) {
            return null;
        }

        return $value;
    }
}
