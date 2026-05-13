<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class UpdatePatientProfileDetailsData
{
    public function __construct(
        public string $firstName,
        public ?string $middleName,
        public string $lastName,
        public string $fileNo,
        public ?string $physioCode,
        public string $dob,
        public string $gender,
        public string $phone,
        public ?string $email,
        public ?string $motherName,
        public ?string $nationality,
        public ?string $address,
        public ?string $profession,
        public ?string $educationalLevel,
        public ?string $maritalStatus,
        public ?int $nbChildren,
        public ?string $refferedBy,
        public ?string $firstVisitDate,
        public ?string $note,
        public ?string $familyTel,
        public ?string $fatherName,
        public ?string $diagnosis,
        public ?string $referredDate,
    ) {}
}
