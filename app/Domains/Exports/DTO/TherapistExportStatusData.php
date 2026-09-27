<?php

declare(strict_types=1);

namespace App\Domains\Exports\DTO;

final readonly class TherapistExportStatusData
{
    public function __construct(
        public ?string $status,
        public ?int $progressPercent,
        public ?string $currentStep,
        public ?int $patientsProcessed,
        public ?int $totalPatients,
        public ?int $etaSeconds,
    ) {}

    public static function empty(): self
    {
        return new self(
            status: null,
            progressPercent: null,
            currentStep: null,
            patientsProcessed: null,
            totalPatients: null,
            etaSeconds: null,
        );
    }
}
