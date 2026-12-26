<?php

declare(strict_types=1);

namespace App\Domains\Storage\DTO;

use App\Core\Audit\Enums\AuditAction;

final readonly class DocumentUploadAudit
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public AuditAction $action,
        public array $context = [],
    ) {}
}
