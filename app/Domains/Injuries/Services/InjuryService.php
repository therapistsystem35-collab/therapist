<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Services;

use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\Interface\Repositories\IInjuryRepository;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Notifications\Events\Clinical\CaseClosed;
use App\Domains\Notifications\Events\Clinical\CaseOpened;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

class InjuryService implements IInjuryService
{
    public function __construct(
        private readonly IInjuryRepository $injuryRepository,
        private readonly INotificationService $notificationService,
    ) {}

    public function createForPatient(CreateCaseData $data): Injury
    {
        $therapistUserId = (int) auth()->id();

        $caseData = new CreateCaseData(
            patientUserId: $data->patientUserId,
            therapistUserId: $therapistUserId,
            title: $data->title,
            diagnose: $data->diagnose,
            injuryType: $data->injuryType,
            bodyArea: $data->bodyArea,
            severity: $data->severity,
            cause: $data->cause,
            injuryDate: $data->injuryDate,
            notes: $data->notes,
            status: $data->status,
        );

        $injury = $this->injuryRepository->createForPatient($caseData);

        $this->forgetPatientStatusCountCache($injury);

        $this->notifyCaseOpened($injury);

        return $injury;
    }

    public function listForPatient(int $patientUserId, int $therapistUserId): Collection
    {
        return $this->injuryRepository->listForPatient($patientUserId, $therapistUserId);
    }

    public function findForPatient(int $injuryId, int $patientUserId): ?Injury
    {
        $caseBelongsToTherapist = $this->injuryRepository
            ->listForPatient($patientUserId, (int) auth()->id())
            ->contains(fn (Injury $injury): bool => (int) $injury->id === $injuryId);

        if (! $caseBelongsToTherapist) {
            return null;
        }

        return $this->injuryRepository->findForPatient($injuryId, $patientUserId);
    }

    public function updateCase(Injury $injury, UpdateCaseData $data): Injury
    {
        $updated = $this->injuryRepository->updateCase($injury, [
            'title' => $data->title,
            'diagnose' => $data->diagnose,
            'injury_type' => $data->injuryType,
            'body_area' => $data->bodyArea,
            'severity' => $data->severity,
            'cause' => $data->cause,
            'injury_date' => $data->injuryDate,
            'notes' => $data->notes,
            'status' => $data->status,
            'end_date' => $data->endDate,
        ]);

        $this->forgetPatientStatusCountCache($updated);

        return $updated;
    }

    public function closeCase(Injury $injury): Injury
    {
        $closed = $this->injuryRepository->closeCase($injury);

        $this->forgetPatientStatusCountCache($closed);

        $this->notifyCaseClosed($closed);

        return $closed;
    }

    private function forgetPatientStatusCountCache(Injury $injury): void
    {
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        if ($therapistProfileId === 0) {
            $therapistProfileId = (int) Patient::query()
                ->where('user_id', $injury->user_id)
                ->value('therapist_id');
        }

        if ($therapistProfileId === 0) {
            return;
        }

        Cache::forget(PatientRepository::activePatientCountKey($therapistProfileId));
        Cache::forget(PatientRepository::inactivePatientCountKey($therapistProfileId));
    }

    private function notifyCaseOpened(Injury $injury): void
    {
        $fromUserId = $this->systemUserId();

        if ($fromUserId === null) {
            return;
        }

        $patient = $this->resolvePatientForInjury($injury);

        if ($patient === null) {
            return;
        }

        $this->notificationService->notify(new CaseOpened(
            therapistUserId: (int) $injury->therapist_id,
            fromUserId: $fromUserId,
            patientName: $patient->fullName(),
            caseTitle: $injury->title,
        ));
    }

    private function notifyCaseClosed(Injury $injury): void
    {
        $fromUserId = $this->systemUserId();

        if ($fromUserId === null) {
            return;
        }

        $patient = $this->resolvePatientForInjury($injury);

        if ($patient === null) {
            return;
        }

        $this->notificationService->notify(new CaseClosed(
            therapistUserId: (int) $injury->therapist_id,
            fromUserId: $fromUserId,
            patientName: $patient->fullName(),
            caseTitle: $injury->title,
        ));
    }

    private function resolvePatientForInjury(Injury $injury): ?Patient
    {
        $therapistProfileId = TherapistProfile::query()
            ->where('user_id', (int) $injury->therapist_id)
            ->value('id');

        if ($therapistProfileId === null) {
            return null;
        }

        return Patient::query()
            ->where('user_id', (int) $injury->user_id)
            ->where('therapist_id', (int) $therapistProfileId)
            ->with('user')
            ->first();
    }

    private function systemUserId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
