<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use App\Domains\Patients\Interface\Services\IPatientSearchService;

final class PhoneE164Normalizer
{
    public function __construct(
        private readonly IPatientSearchService $patientSearchService,
    ) {}

    public function format(?string $phone): ?string
    {
        $trimmed = trim((string) ($phone ?? ''));

        if ($trimmed === '') {
            return null;
        }

        $digits = $this->patientSearchService->normalizePhone($trimmed);

        if ($digits === '') {
            return $trimmed;
        }

        return '+'.$digits;
    }
}
