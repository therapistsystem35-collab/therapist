<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

readonly class CreateExerciseData
{
    public function __construct(
        public string $name,
        public ?string $desc,
        public ?string $instructions,
        public ?string $targetMuscle,
        public ?string $bodyArea,
        public ?string $difficultyLevel,
        public ?string $equipmentNeeded,
        public ?string $videoUrl = null,
        public ?int $userId = null,
        public bool $isActive = true,
        public bool $isDefault = false,
        public ?int $sourceExerciseId = null,
    ) {}
}
