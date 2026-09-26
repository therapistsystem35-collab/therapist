<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

final readonly class SetExerciseVisibilityData
{
    public function __construct(
        public int $therapistUserId,
        public int $exerciseId,
        public bool $isActive,
    ) {}
}
