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
        public ?string $phone,
        public ?string $email = null,
        public ?string $guardianFirstName = null,
        public ?string $guardianLastName = null,
        public ?string $guardianPhone = null,
        public ?string $guardianRelationship = null,
        public bool $isClinicPatient = true,
        public bool $isPrivatePatient = false,
        /** The guardian number belongs to someone with another name and that person is meant. */
        public bool $guardianConfirmed = false,
    ) {}
}
