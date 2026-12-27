<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Exercises;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The admin exercise form; blank catalog values are the not-specified placeholder. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminExerciseEditData extends Data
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
        /** me, therapist or other */
        public string $createrType,
        public string $createrTherapistId,
        public string $createrOtherLabel,
        public bool $isActive,
        public bool $isDefault,
    ) {}
}
