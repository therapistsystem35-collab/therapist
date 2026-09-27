<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

readonly class BackfillExerciseLibraryImagesData
{
    public function __construct(
        public int $adminUserId,
        public ?int $fromSourceId = null,
        public ?int $toSourceId = null,
    ) {}
}
