<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

final readonly class CreateExerciseDocumentData
{
    public function __construct(
        public int $exerciseId,
        public int $uploadedBy,
        public string $filePath,
        public ?string $fileName,
        public string $fileType,
        public int $fileSize,
        public string $formattedFileSize,
        public string $fileHash,
        public string $category,
    ) {}
}
