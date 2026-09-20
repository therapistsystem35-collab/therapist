<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\DTO\ExerciseLibraryImportRowData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Support\ExerciseImportDifficultyResolver;

final class ImportSingleExerciseFromLibraryRowAction
{
    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
        private readonly CreateExerciseAction $createExerciseAction,
        private readonly AttachImportExerciseImageAction $attachImportExerciseImageAction,
    ) {}

    /**
     * @return array{status: 'skipped'|'created', exercise: ?Exercise}
     */
    public function execute(
        ExerciseLibraryImportRowData $row,
        int $adminUserId,
        ?string $imagesDirAbsolute = null,
    ): array {
        if ($this->exerciseRepository->existsBySourceExerciseId($row->sourceExerciseId)) {
            return [
                'status' => 'skipped',
                'exercise' => null,
            ];
        }

        $desc = null;
        if ($row->secondaryMuscles !== null) {
            $desc = 'Also works: '.$row->secondaryMuscles;
        }

        $exercise = $this->createExerciseAction->execute(new CreateExerciseData(
            name: $row->name,
            desc: $desc,
            instructions: $row->instructions,
            targetMuscle: $row->target,
            bodyArea: $row->bodyPart,
            difficultyLevel: ExerciseImportDifficultyResolver::resolve($row->name, $row->equipment),
            equipmentNeeded: $row->equipment,
            videoUrl: null,
            userId: null,
            isActive: true,
            isDefault: true,
            sourceExerciseId: $row->sourceExerciseId,
        ));

        $this->attachImportExerciseImageAction->executeForExercise(
            $exercise,
            $row->sourceExerciseId,
            $adminUserId,
            $imagesDirAbsolute,
        );

        return [
            'status' => 'created',
            'exercise' => $exercise,
        ];
    }
}
