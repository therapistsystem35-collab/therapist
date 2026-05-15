<?php

declare(strict_types=1);

namespace App\Domains\Injuries\DTO;

final class UploadInjuryDocumentData
{
    public function __construct(
        public readonly int $injuryId,
        public readonly int $uploadedBy,
        public readonly string $fileUrl,
        public readonly string $fileName,
        public readonly string $fileType,
        public readonly ?string $category,
    ) {}
}
