<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Repositories;

use App\Domains\Exercises\Enums\ExerciseProgramScope;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Storage\Support\PatientDocumentStorage;
use Illuminate\Database\Eloquent\Collection;

class ExerciseProgramRepository
{
    /**
     * @return Collection<int, SessionExercise>
     */
    public function assignmentsForSession(int $sessionId, ExerciseProgramScope $scope = ExerciseProgramScope::All): Collection
    {
        return $scope->apply(SessionExercise::query())
            ->where('session_id', $sessionId)
            ->whereHas('exercise')
            ->with('exercise.coverImageDocument')
            ->orderBy('id')
            ->get();
    }

    /**
     * Raw bytes of an exercise document, or null when the file is missing or too large to decode.
     */
    public function documentBytes(ExerciseDocument $document, int $maxBytes): ?string
    {
        $path = PatientDocumentStorage::normalizePath((string) $document->file_path);

        if ($path === '') {
            return null;
        }

        $bytes = PatientDocumentStorage::disk()->get($path);

        return is_string($bytes) && $bytes !== '' && strlen($bytes) <= $maxBytes ? $bytes : null;
    }
}
