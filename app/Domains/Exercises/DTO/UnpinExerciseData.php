<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

final readonly class UnpinExerciseData
{
    public function __construct(
        public int $exerciseId,
        public int $therapistUserId,
    ) {}
}
