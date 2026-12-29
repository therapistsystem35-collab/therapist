<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Exercises;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The physio exercise form; blank catalog values are the not-specified placeholder. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PhysioExerciseEditData extends Data
{
    public function __construct(
        public string $name,
        public string $desc,
        public string $instructions,
        public string $videoUrl,
        public string $targetMunscle,
        public string $bodyArea,
        public string $difficuletyKlevel,
        public string $equipmentNeeded,
        public bool $isActive,
    ) {}
}
