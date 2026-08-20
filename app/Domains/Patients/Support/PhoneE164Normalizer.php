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

        return PhoneNumberRules::stripLebanonTrunkZero('+'.$digits);
    }

    /**
     * Normalize to E.164 or return null when the value is blank / incomplete
     * (e.g. Lebanon mask prefix-only "+961" with no subscriber digits).
     */
    public function formatOrBlank(?string $phone): ?string
    {
        $trimmed = trim((string) ($phone ?? ''));

        if ($trimmed === '') {
            return null;
        }

        $digits = $this->patientSearchService->normalizePhone($trimmed);

        if ($digits === '' || strlen($digits) < 7) {
            return null;
        }

        return PhoneNumberRules::stripLebanonTrunkZero('+'.$digits);
    }
}
