<?php

declare(strict_types=1);

namespace App\Domains\Exports\DTO;

use App\Domains\Exports\Enums\PhysioExportType;

final readonly class RequestPhysioExportData
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public PhysioExportType $exportType,
        public int $therapistId,
        public int $requestedBy,
        public array $payload,
    ) {}
}
