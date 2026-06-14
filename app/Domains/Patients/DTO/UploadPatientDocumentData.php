<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO;

final class UploadPatientDocumentData
{
    public function __construct(
        public readonly int $patientUserId,
        public readonly int $uploadedBy,
        public readonly string $filePath,
        public readonly string $fileName,
        public readonly string $fileType,
        public readonly ?string $category,
        public readonly int $fileSize,
        public readonly string $formattedFileSize,
        public readonly string $fileHash,
    ) {}
}
