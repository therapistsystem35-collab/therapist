<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

use Illuminate\Http\UploadedFile;

/**
 * File-aware upload payload for exercise gallery images.
 * TemporaryUploadedFile inherits UploadedFile during Livewire round-trips.
 */
final readonly class UploadExerciseImageFileData
{
    public function __construct(
        public int $exerciseId,
        public int $therapistUserId,
        public int $therapistProfileId,
        public UploadedFile $file,
    ) {}
}
