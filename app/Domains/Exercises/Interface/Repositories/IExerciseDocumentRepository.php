<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Repositories;

use App\Domains\Exercises\Models\ExerciseDocument;
use Illuminate\Database\Eloquent\Collection;

interface IExerciseDocumentRepository
{
    public function findById(int $id): ?ExerciseDocument;

    /** @return Collection<int, ExerciseDocument> */
    public function listForExercise(int $exerciseId): Collection;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): ExerciseDocument;

    public function delete(ExerciseDocument $document): void;

    public function countForExercise(int $exerciseId): int;

    public function findPathByHashForUploader(int $uploadedBy, string $fileHash): ?string;

    public function countPathReferences(string $filePath): int;

    public function isAssignedToInjury(int $documentId, int $injuryId): bool;
}
