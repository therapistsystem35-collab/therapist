<?php

declare(strict_types=1);

namespace App\Core\Export;

final readonly class ExportBinary
{
    public function __construct(
        public string $contents,
        public string $fileName,
        public string $mimeType,
    ) {}
}
