<?php

declare(strict_types=1);

namespace App\Domains\Exports\DTO;

final readonly class GeneratedExportBinary
{
    public function __construct(
        public string $contents,
        public string $fileName,
        public string $mimeType,
    ) {}
}
