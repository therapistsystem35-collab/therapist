<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Repositories;

use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Storage\Support\PatientDocumentStorage;
use League\Flysystem\UnableToReadFile;

class ExerciseShareRepository
{
    /**
     * Stores the token only when the row has none yet. False when another export got there first.
     */
    public function assignTokenIfMissing(int $sessionExerciseId, string $token): bool
    {
        return SessionExercise::query()
            ->whereKey($sessionExerciseId)
            ->whereNull('share_token')
            ->update(['share_token' => $token]) === 1;
    }

    public function tokenFor(int $sessionExerciseId): ?string
    {
        $token = SessionExercise::query()->whereKey($sessionExerciseId)->value('share_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * The assignment behind a token, with its exercise and cover picture; null when unknown or revoked.
     */
    public function findByToken(string $token): ?SessionExercise
    {
        return SessionExercise::query()
            ->where('share_token', $token)
            ->whereHas('exercise')
            ->with('exercise.coverImageDocument')
            ->first();
    }

    public function revoke(int $sessionExerciseId): void
    {
        SessionExercise::query()->whereKey($sessionExerciseId)->update(['share_token' => null]);
    }

    /**
     * Read stream of the stored original, or null when the object is missing. Never writes.
     *
     * @return resource|null
     */
    public function documentStream(ExerciseDocument $document): mixed
    {
        $path = PatientDocumentStorage::normalizePath((string) $document->file_path);

        if ($path === '') {
            return null;
        }

        try {
            $stream = PatientDocumentStorage::disk()->readStream($path);
        } catch (UnableToReadFile) {
            return null;
        }

        return is_resource($stream) ? $stream : null;
    }
}
