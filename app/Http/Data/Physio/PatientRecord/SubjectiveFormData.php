<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientRecord;

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Enums\Gender;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The subjective page's edit form, filled from the patient; the names are the 422 keys. Blank is ''. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SubjectiveFormData extends Data
{
    public function __construct(
        public string $firstName,
        public string $middleName,
        public string $lastName,
        /** Y-m-d */
        public string $dateOfBirth,
        public string $gender,
        public string $phone,
        public string $email,
        public string $nationality,
        public string $address,
        public string $emergencyContactName,
        public string $emergencyContactRelation,
        public string $familyTel,
        public string $insuranceProvider,
        public string $insuranceHolderName,
        public string $insurancePhone,
        public string $profession,
        public string $educationalLevel,
        public string $maritalStatus,
        public ?int $nbChildren,
        public string $motherName,
        public string $fatherName,
        /** Y-m-d */
        public string $firstVisitDate,
        public string $workplace,
        public string $workPhone,
        public string $clinicalNote,
    ) {}

    public static function forPatient(Patient $patient): self
    {
        $user = $patient->user;

        return new self(
            firstName: (string) ($user->first_name ?? ''),
            middleName: (string) ($user->middle_name ?? ''),
            lastName: (string) ($user->last_name ?? ''),
            dateOfBirth: $user?->date_of_birth?->format('Y-m-d') ?? '',
            gender: Gender::tryFromLoose($user?->gender)->value ?? '',
            phone: (string) ($user->phone ?? ''),
            email: (string) ($user->email ?? ''),
            nationality: (string) ($user->nationality ?? ''),
            address: (string) ($user->address ?? ''),
            emergencyContactName: (string) ($patient->emergency_contact_name ?? ''),
            emergencyContactRelation: (string) ($patient->emergency_contact_relation ?? ''),
            familyTel: (string) ($patient->family_tel ?? ''),
            insuranceProvider: (string) ($patient->insurance_provider ?? ''),
            insuranceHolderName: (string) ($patient->insurance_holder_name ?? ''),
            insurancePhone: (string) ($patient->insurance_phone ?? ''),
            profession: (string) ($patient->profession ?? ''),
            educationalLevel: (string) ($patient->educational_level ?? ''),
            maritalStatus: (string) ($patient->marital_status ?? ''),
            nbChildren: $patient->nb_children,
            motherName: (string) ($patient->mother_name ?? ''),
            fatherName: (string) ($patient->father_name ?? ''),
            firstVisitDate: $patient->first_visit_date?->format('Y-m-d') ?? '',
            workplace: (string) ($patient->workplace ?? ''),
            workPhone: (string) ($patient->work_phone ?? ''),
            clinicalNote: (string) ($patient->clinical_note ?? ''),
        );
    }
}
