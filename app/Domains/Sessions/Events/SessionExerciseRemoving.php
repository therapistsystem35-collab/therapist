<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Events;

/**
 * An exercise is about to be removed from a session; the row still exists.
 *
 * Listeners run synchronously before the delete, so anything tied to the row
 * (its public play link) can be cleared first.
 */
final class SessionExerciseRemoving
{
    public function __construct(
        public readonly int $sessionExerciseId,
    ) {}
}
