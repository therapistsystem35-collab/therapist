<?php

declare(strict_types=1);

namespace App\Domains\Backups\DTOs;

final readonly class BackupResultDTO
{
    public function __construct(
        public string $filename,
        public int $sizeBytes,
        public ?string $localPath,
        public ?string $diskPath,
        public string $type,
    ) {}
}
