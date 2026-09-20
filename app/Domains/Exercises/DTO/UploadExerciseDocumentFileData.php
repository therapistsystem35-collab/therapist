<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

use Illuminate\Http\UploadedFile;

final readonly class UploadExerciseDocumentFileData
{
    public function __construct(
        public int $exerciseId,
        public int $uploadedBy,
        public UploadedFile $file,
        public string $category,
        public bool $uploaderIsAdmin,
        public ?int $therapistProfileId = null,
        public bool $bypassRateLimit = false,
    ) {}
}
