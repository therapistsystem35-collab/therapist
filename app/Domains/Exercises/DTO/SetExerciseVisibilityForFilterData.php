<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

/**
 * Bulk visibility write over every physio library row matching the filters.
 */
final readonly class SetExerciseVisibilityForFilterData
{
    public function __construct(
        public int $therapistUserId,
        public ExerciseLibraryQueryData $query,
        public bool $isActive,
    ) {}
}
