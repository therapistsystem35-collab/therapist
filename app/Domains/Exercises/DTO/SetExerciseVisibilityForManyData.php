<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

final readonly class SetExerciseVisibilityForManyData
{
    /**
     * @param  list<int>  $exerciseIds
     */
    public function __construct(
        public int $therapistUserId,
        public array $exerciseIds,
        public bool $isActive,
    ) {}
}
