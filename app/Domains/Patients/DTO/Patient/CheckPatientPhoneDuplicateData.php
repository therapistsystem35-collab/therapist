<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

use App\Domains\Patients\Enums\PatientPhoneDuplicateAudience;

final readonly class CheckPatientPhoneDuplicateData
{
    public function __construct(
        public string $phone,
        public bool $forDirectCreate,
        public PatientPhoneDuplicateAudience $audience,
        public int $therapistUserId,
    ) {}
}
