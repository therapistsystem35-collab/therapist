<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

readonly class ExerciseLibraryImportRowData
{
    public function __construct(
        public int $sourceExerciseId,
        public string $name,
        public ?string $bodyPart,
        public ?string $equipment,
        public ?string $target,
        public ?string $secondaryMuscles,
        public ?string $instructions,
    ) {}
}
