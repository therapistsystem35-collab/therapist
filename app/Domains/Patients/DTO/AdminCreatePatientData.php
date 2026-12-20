<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO;

final readonly class AdminCreatePatientData
{
    public function __construct(
        public ?string $phone,
        public string $firstName,
        public string $lastName,
        public ?string $middleName,
        public string $dateOfBirth,
        public string $gender,
        public ?string $email,
        public ?int $therapistProfileId,
        public ?int $existingUserId,
        public ?string $guardianFirstName = null,
        public ?string $guardianLastName = null,
        public ?string $guardianPhone = null,
        public ?string $guardianRelationship = null,
        public ?string $password = null,
        public bool $isClinicPatient = true,
        public bool $isPrivatePatient = false,
        /** The guardian number belongs to someone with another name and that person is meant. */
        public bool $guardianConfirmed = false,
    ) {}
}
