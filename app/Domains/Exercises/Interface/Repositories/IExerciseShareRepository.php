<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Repositories;

use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Sessions\Models\SessionExercise;

interface IExerciseShareRepository
{
    /**
     * Stores the token only when the row has none yet. False when another export got there first.
     */
    public function assignTokenIfMissing(int $sessionExerciseId, string $token): bool;

    public function tokenFor(int $sessionExerciseId): ?string;

    /**
     * The assignment behind a token, with its exercise and cover picture; null when unknown or revoked.
     */
    public function findByToken(string $token): ?SessionExercise;

    public function revoke(int $sessionExerciseId): void;

    /**
     * Read stream of the stored original, or null when the object is missing. Never writes.
     *
     * @return resource|null
     */
    public function documentStream(ExerciseDocument $document): mixed;
}
