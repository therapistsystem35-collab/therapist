<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Services;

use App\Domains\Exercises\Repositories\ExerciseShareRepository;
use App\Domains\Sessions\Models\SessionExercise;
use Illuminate\Support\Collection;

/**
 * Share tokens of assigned exercises: 64 hex characters from random_bytes,
 * created on the first PDF export that includes the row, cleared on removal.
 */
class ExerciseShareService
{
    public const int TOKEN_BYTES = 32;

    private const string TOKEN_PATTERN = '/\A[a-f0-9]{64}\z/';

    public function __construct(
        private readonly ExerciseShareRepository $repository,
    ) {}

    /**
     * Gives every assignment a share token if it has none, and sets it on the model.
     *
     * @param  Collection<int, SessionExercise>  $assignments
     */
    public function ensureTokens(Collection $assignments): void
    {
        foreach ($assignments as $assignment) {
            if (is_string($assignment->share_token) && $assignment->share_token !== '') {
                continue;
            }

            $id = (int) $assignment->getKey();

            // A concurrent export may have stored one first; the stored token wins either way.
            $token = bin2hex(random_bytes(self::TOKEN_BYTES));
            $stored = $this->repository->assignTokenIfMissing($id, $token) ? $token : $this->repository->tokenFor($id);

            $assignment->setAttribute('share_token', $stored);
            $assignment->syncOriginalAttribute('share_token');
        }
    }

    public function findShared(string $token): ?SessionExercise
    {
        if (preg_match(self::TOKEN_PATTERN, $token) !== 1) {
            return null;
        }

        return $this->repository->findByToken($token);
    }

    /** The link stops working: the token is cleared. */
    public function revoke(int $sessionExerciseId): void
    {
        $this->repository->revoke($sessionExerciseId);
    }
}
