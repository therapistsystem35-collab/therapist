<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Interface\Services;

use App\Domains\Sessions\Models\SessionExercise;
use Illuminate\Support\Collection;

interface IExerciseShareService
{
    /**
     * Gives every assignment a share token if it has none, and sets it on the model.
     *
     * @param  Collection<int, SessionExercise>  $assignments
     */
    public function ensureTokens(Collection $assignments): void;

    public function findShared(string $token): ?SessionExercise;

    /** The link stops working: the token is cleared. */
    public function revoke(int $sessionExerciseId): void;
}
