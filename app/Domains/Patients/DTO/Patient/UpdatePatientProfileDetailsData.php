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
        public string $dateOfBirth,
        public string $gender,
        public string $phone,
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
        public ?string $bloodType = null,
        public ?string $email = null,
        public ?string $emergencyContactName = null,
        public ?string $emergencyContactRelation = null,
        public ?string $workplace = null,
        public ?string $workPhone = null,
        public ?string $insuranceProvider = null,
        public ?string $insuranceHolderName = null,
        public ?string $insurancePhone = null,
        public ?string $pmh = null,
        public ?string $familyHistory = null,
        public ?string $generalHealthStatus = null,
        public ?string $activitiesPersonal = null,
        public ?string $activitiesWork = null,
        public ?string $activitiesDevices = null,
        public ?string $clinicalNote = null,
    ) {}
}
