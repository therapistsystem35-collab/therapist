<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class PinPatientData
{
    public function __construct(
        public int $patientId,
        public int $therapistUserId,
    ) {}
}
