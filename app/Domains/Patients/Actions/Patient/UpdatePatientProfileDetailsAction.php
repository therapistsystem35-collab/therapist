<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\DTO\Patient\UpdatePatientProfileDetailsData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Support\NameCasing;

class UpdatePatientProfileDetailsAction
{
    public function __construct(
        private readonly IPatientService $patientService,
    ) {}

    public function execute(
        Patient $patient,
        UpdatePatientProfileDetailsData $data,
        bool $skipUserIdentity = false,
    ): Patient {
        $data = new UpdatePatientProfileDetailsData(
            firstName: NameCasing::format($data->firstName) ?? $data->firstName,
            middleName: NameCasing::format($data->middleName),
            lastName: NameCasing::format($data->lastName) ?? $data->lastName,
            fileNo: $data->fileNo,
            dateOfBirth: $data->dateOfBirth,
            gender: $data->gender,
            phone: $data->phone,
            motherName: NameCasing::format($data->motherName),
            profession: $data->profession,
            educationalLevel: $data->educationalLevel,
            maritalStatus: $data->maritalStatus,
            nbChildren: $data->nbChildren,
            refferedBy: NameCasing::format($data->refferedBy),
            firstVisitDate: $data->firstVisitDate,
            note: $data->note,
            familyTel: $data->familyTel,
            fatherName: NameCasing::format($data->fatherName),
            diagnosis: $data->diagnosis,
            referredDate: $data->referredDate,
            email: $data->email,
            emergencyContactName: NameCasing::format($data->emergencyContactName),
            emergencyContactRelation: $data->emergencyContactRelation,
            workplace: $data->workplace,
            workPhone: $data->workPhone,
            insuranceProvider: $data->insuranceProvider,
            insuranceHolderName: NameCasing::format($data->insuranceHolderName),
            insurancePhone: $data->insurancePhone,
            pmh: $data->pmh,
            familyHistory: $data->familyHistory,
            generalHealthStatus: $data->generalHealthStatus,
            activitiesPersonal: $data->activitiesPersonal,
            activitiesWork: $data->activitiesWork,
            activitiesDevices: $data->activitiesDevices,
            clinicalNote: $data->clinicalNote,
            isClinicPatient: $data->isClinicPatient,
            isPrivatePatient: $data->isPrivatePatient,
        );

        return $this->patientService->updateProfileDetails($patient, $data, $skipUserIdentity);
    }

    /**
     * Persist only the given patient-table attributes (section save).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function executeAttributes(Patient $patient, array $attributes): Patient
    {
        foreach (['mother_name', 'father_name', 'reffered_by', 'emergency_contact_name', 'insurance_holder_name'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $attributes[$field] = is_string($attributes[$field]) || $attributes[$field] === null
                    ? NameCasing::format($attributes[$field])
                    : $attributes[$field];
            }
        }

        return $this->patientService->updateProfileAttributes($patient, $attributes);
    }
}
