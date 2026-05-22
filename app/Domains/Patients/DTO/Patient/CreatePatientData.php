<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class CreatePatientData
{
    public function __construct(
        public int $therapistUserId,
        public string $firstName,
        public ?string $middleName,
        public string $lastName,
        public string $dateOfBirth,
        public string $gender,
        public string $phone,
        public ?string $email = null,
    ) {}
}
