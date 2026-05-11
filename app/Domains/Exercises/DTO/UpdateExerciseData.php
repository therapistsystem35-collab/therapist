<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

readonly class UpdateExerciseData
{
    public function __construct(
        public int $id,
        public string $name,
        public string $desc,
        public ?string $instructions,
        public ?string $targetMuscle,
        public string $bodyArea,
        public string $difficultyLevel,
        public ?string $equipmentNeeded,
        public ?string $programType,
        public ?string $programDuration,
        public ?string $programSets,
        public ?string $programReps,
        public ?string $videoUrl,
    ) {}
}
