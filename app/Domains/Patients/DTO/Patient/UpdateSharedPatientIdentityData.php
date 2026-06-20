<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class UpdateSharedPatientIdentityData
{
    public function __construct(
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $middleName = null,
        public ?string $dateOfBirth = null,
        public ?string $gender = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $nationality = null,
        public ?string $bloodType = null,
        public ?string $address = null,
    ) {}
}
