<?php

declare(strict_types=1);

namespace App\Domains\Exports\DTO;

use App\Domains\Exports\Enums\ExportKind;

final readonly class RequestExportData
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public int $userId,
        public ExportKind $kind,
        public array $payload,
    ) {}
}
