<?php

declare(strict_types=1);

namespace App\Domains\Storage\DTO;

final class RecordFileUsageData
{
    public function __construct(
        public readonly int $userId,
        public readonly ?int $uploadedBy,
        public readonly string $sourceType,
        public readonly ?int $sourceId,
        public readonly ?string $fileName,
        public readonly int $fileSize,
        public readonly ?string $filePath,
    ) {}
}
