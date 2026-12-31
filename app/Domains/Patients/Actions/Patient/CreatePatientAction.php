<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientCreationSteps;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Users\Support\NameCasing;

class CreatePatientAction
{
    public function __construct(
        private readonly PatientService $patientService,
        private readonly PatientCreationSteps $steps,
    ) {}

    public function execute(
        CreatePatientData $data,
        ?int $therapistId = null,
        ?int $existingUserId = null,
    ): Patient {
        $this->steps->validatePhones($data);
        $data = new CreatePatientData(
            therapistUserId: $data->therapistUserId,
            firstName: NameCasing::format($data->firstName) ?? $data->firstName,
            middleName: NameCasing::format($data->middleName),
            lastName: NameCasing::format($data->lastName) ?? $data->lastName,
            dateOfBirth: $data->dateOfBirth,
            gender: $data->gender,
            phone: $data->phone,
            email: $data->email,
            guardianFirstName: NameCasing::format($data->guardianFirstName),
            guardianLastName: NameCasing::format($data->guardianLastName),
            guardianPhone: $data->guardianPhone,
            guardianRelationship: $data->guardianRelationship,
            guardianConfirmed: $data->guardianConfirmed,
            isClinicPatient: $data->isClinicPatient,
            isPrivatePatient: $data->isPrivatePatient,
        );

        $patient = $this->patientService->createForTherapist($data, $therapistId, $existingUserId);

        if ($this->wasPatientRecordJustCreated($patient)) {
            $this->steps->notifyPatientCreated($patient, (int) $patient->therapist_id);
        }

        return $patient;
    }

    private function wasPatientRecordJustCreated(Patient $patient): bool
    {
        return Patient::query()
            ->whereKey($patient->id)
            ->where('created_at', '>=', now()->subSeconds(5))
            ->exists();
    }
}
