<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

readonly class DeleteExerciseData
{
    public function __construct(
        public int $id,
    ) {}
}
