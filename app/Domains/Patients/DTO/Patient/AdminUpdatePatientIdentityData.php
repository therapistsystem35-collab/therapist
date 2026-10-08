<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class AdminUpdatePatientIdentityData
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public ?string $middleName,
        public ?string $dateOfBirth,
        public ?string $gender,
        public ?string $email,
        public ?string $phone = null,
        public ?string $nationality = null,
        public ?string $bloodType = null,
        public ?string $address = null,
    ) {}
}
