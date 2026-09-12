<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Notifications\Events\Clinical\PatientCreated;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Presenters\PatientPresenter;
use App\Domains\Users\Support\NameCasing;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneNumberRules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreatePatientAction
{
    public function __construct(
        private readonly IPatientService $patientService,
        private readonly INotificationService $notificationService,
    ) {}

    public function execute(
        CreatePatientData $data,
        ?int $therapistId = null,
        ?int $existingUserId = null,
    ): Patient {
        $this->validatePhones($data);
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
            isClinicPatient: $data->isClinicPatient,
            isPrivatePatient: $data->isPrivatePatient,
        );

        $patient = $this->patientService->createForTherapist($data, $therapistId, $existingUserId);

        if ($this->wasPatientRecordJustCreated($patient)) {
            $this->notifyPatientCreated($patient);
        }

        return $patient;
    }

    private function validatePhones(CreatePatientData $data): void
    {
        $validator = Validator::make([
            'phone' => $data->phone,
            'guardianPhone' => $data->guardianPhone,
        ], [
            'phone' => PhoneNumberRules::optional(),
            'guardianPhone' => PhoneNumberRules::optional(),
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }
    }

    private function wasPatientRecordJustCreated(Patient $patient): bool
    {
        return Patient::query()
            ->whereKey($patient->id)
            ->where('created_at', '>=', now()->subSeconds(5))
            ->exists();
    }

    private function notifyPatientCreated(Patient $patient): void
    {
        $patient->loadMissing('user');

        $fromUserId = $this->systemUserId();

        if ($fromUserId === null) {
            return;
        }

        $therapistUserId = (int) $patient->therapist_id;

        $this->notificationService->notify(new PatientCreated(
            therapistUserId: $therapistUserId,
            fromUserId: $fromUserId,
            patientName: PatientPresenter::fullName($patient),
        ));
    }

    private function systemUserId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
