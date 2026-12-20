<?php

declare(strict_types=1);

namespace App\Domains\Exports\DTO;

use App\Domains\Exports\Enums\PatientExportType;

final readonly class RequestPatientExportData
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public PatientExportType $exportType,
        public int $patientUserId,
        public int $requestedBy,
        public array $payload,
    ) {}
}
