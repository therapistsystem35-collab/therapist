<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Services;

use App\Domains\Exercises\DTO\CreateExerciseDocumentData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use Illuminate\Database\Eloquent\Collection;

interface IExerciseDocumentService
{
    public function exerciseForUpload(int $exerciseId, int $uploadedBy, bool $uploaderIsAdmin): Exercise;

    public function create(CreateExerciseDocumentData $data): ExerciseDocument;

    public function findById(int $id): ?ExerciseDocument;

    /** @return Collection<int, ExerciseDocument> */
    public function listForExercise(int $exerciseId): Collection;

    public function delete(ExerciseDocument $document): void;

    public function findDuplicatePath(int $uploadedBy, string $fileHash): ?string;

    public function countPathReferences(string $filePath): int;

    public function temporaryUrl(ExerciseDocument $document, bool $download = true): string;

    public function temporaryUrlForPatient(
        int $documentId,
        int $authenticatedUserId,
        int $patientId,
        int $injuryId,
        bool $download = true,
    ): string;
}
