<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class AdminUpdateGuardianContactData
{
    public function __construct(
        public int $guardianPatientId,
        public string $firstName,
        public string $lastName,
        public string $phone,
        public string $relationship,
    ) {}
}
