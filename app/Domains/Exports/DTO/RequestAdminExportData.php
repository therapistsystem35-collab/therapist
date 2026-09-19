<?php

declare(strict_types=1);

namespace App\Domains\Exports\DTO;

use App\Domains\Exports\Enums\AdminExportType;

final readonly class RequestAdminExportData
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public AdminExportType $exportType,
        public int $adminId,
        public int $requestedBy,
        public array $payload,
    ) {}
}
