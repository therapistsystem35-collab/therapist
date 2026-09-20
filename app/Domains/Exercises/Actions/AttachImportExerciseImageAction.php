<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\UploadExerciseDocumentFileData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Repositories\ExerciseRepository;
use App\Domains\Exercises\Support\ExerciseDocumentCategoryResolver;
use App\Domains\Exercises\Support\ExerciseImportImagePath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;

final class AttachImportExerciseImageAction
{
    public function __construct(
        private readonly ExerciseRepository $exerciseRepository,
        private readonly UploadExerciseDocumentFileAction $uploadExerciseDocumentFileAction,
    ) {}

    /**
     * @return array{status: 'attached'|'skipped'|'missing_file'|'failed'}
     */
    public function execute(
        int $exerciseId,
        int $sourceExerciseId,
        int $adminUserId,
        ?string $imagesDirAbsolute = null,
    ): array {
        $exercise = $this->exerciseRepository->findById($exerciseId);
        if ($exercise === null) {
            return ['status' => 'failed'];
        }

        if ($this->exerciseRepository->hasImageDocument($exerciseId)) {
            return ['status' => 'skipped'];
        }

        $path = ExerciseImportImagePath::forSourceId($sourceExerciseId, $imagesDirAbsolute);

        if (! is_readable($path)) {
            Log::warning('Exercise library import: webp missing for source id', [
                'source_exercise_id' => $sourceExerciseId,
                'exercise_id' => $exerciseId,
                'path' => $path,
            ]);

            return ['status' => 'missing_file'];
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
                bypassRateLimit: true,
            ));

            return ['status' => 'attached'];
        } catch (Throwable $e) {
            Log::error('Exercise library import: image upload failed', [
                'source_exercise_id' => $sourceExerciseId,
                'exercise_id' => $exercise->getKey(),
                'exception' => $e,
            ]);

            return ['status' => 'failed'];
        }
    }

    /**
     * @return array{status: 'attached'|'skipped'|'missing_file'|'failed'}
     */
    public function executeForExercise(
        Exercise $exercise,
        int $sourceExerciseId,
        int $adminUserId,
        ?string $imagesDirAbsolute = null,
    ): array {
        return $this->execute(
            (int) $exercise->getKey(),
            $sourceExerciseId,
            $adminUserId,
            $imagesDirAbsolute,
        );
    }
}
