<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

final readonly class ExerciseProgramDocument
{
    public function __construct(
        /** The PDF bytes. */
        public string $contents,
        public string $fileName,
    ) {}
}
