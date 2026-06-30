<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Notifications\Events\Clinical\PatientCreated;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Log;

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
        $patient = $this->patientService->createForTherapist($data, $therapistId, $existingUserId);

        if ($this->wasPatientRecordJustCreated($patient)) {
            Log::info('Patient: record created', [
                'patient_id' => (int) $patient->id,
                'user_id' => (int) $patient->user_id,
                'user_email' => $patient->user?->email,
                'therapist_id' => (int) $patient->therapist_id,
                'created_by' => auth()->id(),
                'created_by_email' => auth()->user()?->email,
            ]);

            $this->notifyPatientCreated($patient);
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

    private function notifyPatientCreated(Patient $patient): void
    {
        $patient->loadMissing('user');

        $therapistUserId = (int) TherapistProfile::query()
            ->where('id', (int) $patient->therapist_id)
            ->value('user_id');

        $fromUserId = $this->systemUserId();

        if ($fromUserId === null) {
            return;
        }

        $this->notificationService->notify(new PatientCreated(
            therapistUserId: $therapistUserId,
            fromUserId: $fromUserId,
            patientName: $patient->fullName(),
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
