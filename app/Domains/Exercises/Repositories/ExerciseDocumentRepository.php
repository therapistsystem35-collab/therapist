<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Repositories;

use App\Domains\Exercises\Models\ExerciseDocument;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class ExerciseDocumentRepository
{
    public function findById(int $id): ?ExerciseDocument
    {
        return ExerciseDocument::query()->find($id);
    }

    public function listForExercise(int $exerciseId): Collection
    {
        return ExerciseDocument::query()
            ->where('exercise_id', $exerciseId)
            ->with('uploader:id,first_name,middle_name,last_name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    public function create(array $attributes): ExerciseDocument
    {
        return ExerciseDocument::query()->create($attributes);
    }

    public function delete(ExerciseDocument $document): void
    {
        $document->delete();
    }

    public function countForExercise(int $exerciseId): int
    {
        return ExerciseDocument::query()->where('exercise_id', $exerciseId)->count();
    }

    public function findPathByHashForUploader(int $uploadedBy, string $fileHash): ?string
    {
        $path = ExerciseDocument::query()
            ->where('uploaded_by', $uploadedBy)
            ->where('file_hash', $fileHash)
            ->value('file_path');

        return is_string($path) && $path !== '' ? $path : null;
    }

    public function countPathReferences(string $filePath): int
    {
        return ExerciseDocument::query()->where('file_path', $filePath)->count();
    }

    /** The patient portal's check: the document's exercise is homework in one of this case's sessions. */
    public function isAssignedToInjury(int $documentId, int $injuryId): bool
    {
        return DB::table('exercise_documents')
            ->join('session_exercise', 'exercise_documents.exercise_id', '=', 'session_exercise.exercise_id')
            ->join('workout_sessions', 'session_exercise.session_id', '=', 'workout_sessions.id')
            ->where('exercise_documents.id', $documentId)
            ->where('workout_sessions.injury_id', $injuryId)
            ->where('session_exercise.is_homework', true)
            ->exists();
    }
}
