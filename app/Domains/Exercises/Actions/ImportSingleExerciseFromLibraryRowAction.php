<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\CreateExerciseData;
use App\Domains\Exercises\DTO\ExerciseLibraryImportRowData;
use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Exercises\Support\ExerciseImportDifficultyResolver;
use App\Domains\Exercises\Support\ExerciseImportImagePath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ImportSingleExerciseFromLibraryRowAction
{
    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
        private readonly CreateExerciseAction $createExerciseAction,
        private readonly UploadExerciseDocumentFileAction $uploadExerciseDocumentFileAction,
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

        $this->attachImageIfPresent($exercise, $row->sourceExerciseId, $adminUserId, $imagesDirAbsolute);

        return [
            'status' => 'created',
            'exercise' => $exercise,
        ];
    }

    private function attachImageIfPresent(
        Exercise $exercise,
        int $sourceExerciseId,
        int $adminUserId,
        ?string $imagesDirAbsolute,
    ): void {
        $path = ExerciseImportImagePath::forSourceId($sourceExerciseId, $imagesDirAbsolute);

        if (! is_readable($path)) {
            Log::warning('Exercise library import: webp missing for source id', [
                'source_exercise_id' => $sourceExerciseId,
                'path' => $path,
            ]);

            return;
        }

        try {
            $file = new UploadedFile(
                $path,
                basename($path),
                'image/webp',
                null,
                true,
            );

            $this->uploadExerciseDocumentFileAction->execute(new UploadExerciseDocumentFileData(
                exerciseId: (int) $exercise->getKey(),
                uploadedBy: $adminUserId,
                file: $file,
                category: ExerciseDocumentCategoryResolver::resolve('image/webp', 'webp'),
                uploaderIsAdmin: true,
            ));
        } catch (Throwable $e) {
            Log::error('Exercise library import: image upload failed', [
                'source_exercise_id' => $sourceExerciseId,
                'exercise_id' => $exercise->getKey(),
                'exception' => $e,
            ]);
        }
    }
}
