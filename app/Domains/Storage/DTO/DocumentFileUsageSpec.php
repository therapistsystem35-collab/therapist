<?php

declare(strict_types=1);

namespace App\Domains\Storage\DTO;

final readonly class DocumentFileUsageSpec
{
    public function __construct(
        public int $userId,
        public string $sourceType,
    ) {}
}
