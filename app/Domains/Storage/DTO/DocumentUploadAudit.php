<?php

declare(strict_types=1);

namespace App\Domains\Storage\DTO;

final readonly class DocumentUploadAudit
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $action,
        public array $context = [],
    ) {}
}
