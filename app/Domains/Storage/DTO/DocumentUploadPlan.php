<?php

declare(strict_types=1);

namespace App\Domains\Storage\DTO;

final readonly class DocumentUploadPlan
{
    /**
     * @param  callable(string $extension): string  $buildPath
     */
    public function __construct(
        public ?int $therapistProfileId,
        public bool $uploaderIsAdmin,
        public int $uploadedBy,
        public ?string $existingPath,
        public mixed $buildPath,
        public ?string $previousStatus = null,
        public ?float $previousPercent = null,
        public bool $bypassRateLimit = false,
    ) {}
}
