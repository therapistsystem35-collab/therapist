<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class UnpinPatientData
{
    public function __construct(
        public int $patientId,
        public int $therapistUserId,
    ) {}
}
