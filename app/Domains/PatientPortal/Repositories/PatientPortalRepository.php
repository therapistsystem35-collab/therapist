<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Repositories;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class PatientPortalRepository
{
    public function findWithUser(int $patientId): Patient
    {
        /** @var Patient */
        return Patient::query()->with('user')->findOrFail($patientId);
    }

    public function findPatientById(int $patientId): ?Patient
    {
        return Patient::query()->find($patientId);
    }

    public function findPatientForPortalDetail(int $patientId): Patient
    {
        /** @var Patient */
        return Patient::query()
            ->with(['user', 'therapist.therapistProfile'])
            ->findOrFail($patientId);
    }

    public function findPatientForTherapistDetail(int $patientId): Patient
    {
        $patient = $this->findPatientForPortalDetail($patientId);

        $patient->setRelation(
            'injuries',
            $patient->injuries()
                ->with('workoutSessions')
                ->orderByDesc('created_at')
                ->get(),
        );

        return $patient;
    }

    public function findPatientForInjuryRelationship(int $clinicalUserId, int $therapistUserId): ?Patient
    {
        return Patient::query()
            ->where('user_id', $clinicalUserId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function findInjuryById(int $injuryId): ?Injury
    {
        return Injury::query()->find($injuryId);
    }

    public function findInjuryForPortalCaseDetail(int $injuryId): Injury
    {
        /** @var Injury */
        return Injury::query()
            ->with([
                'user',
                'therapist',
                'workoutSessions' => fn ($q) => $q->orderBy('session_date')->orderBy('id'),
                'workoutSessions.sessionExercises.exercise',
                'workoutSessions.sessionExercises.exercise.documents' => static fn ($q) => $q
                    ->orderBy('created_at')
                    ->orderBy('id'),
            ])
            ->findOrFail($injuryId);
    }

    public function userOwnsPatient(int $userId, int $patientId): bool
    {
        $patient = Patient::query()->find($patientId);

        if ($patient === null) {
            return false;
        }

        if ((int) $patient->user_id === $userId) {
            return true;
        }

        return GuardianPatient::query()
            ->active()
            ->where('guardian_user_id', $userId)
            ->where('patient_id', $patientId)
            ->exists();
    }

    /**
     * Own + guardian-linked patient rows for a portal viewer.
     *
     * @return EloquentCollection<int, Patient>
     */
    public function listVisiblePatientsForViewer(int $viewerUserId): EloquentCollection
    {
        $guardianPatientIds = GuardianPatient::query()
            ->active()
            ->where('guardian_user_id', $viewerUserId)
            ->pluck('patient_id');

        return Patient::query()
            ->with(['user', 'therapist.therapistProfile'])
            ->where(function ($q) use ($viewerUserId, $guardianPatientIds): void {
                $q->where('user_id', $viewerUserId)
                    ->orWhereIn('id', $guardianPatientIds);
            })
            ->get();
    }

    public function findActiveGuardianLink(int $guardianUserId, int $patientId): ?GuardianPatient
    {
        return GuardianPatient::query()
            ->active()
            ->where('guardian_user_id', $guardianUserId)
            ->where('patient_id', $patientId)
            ->first();
    }

    /**
     * @param  list<array{user_id: int, therapist_user_id: int}>  $pairs
     * @return Collection<int, string>  "userId|therapistUserId" keys that have an active injury
     */
    public function activeInjuryPairKeys(array $pairs): Collection
    {
        if ($pairs === []) {
            return collect();
        }

        return Injury::query()
            ->where('status', 'active')
            ->where(function ($query) use ($pairs): void {
                foreach ($pairs as $pair) {
                    $query->orWhere(function ($inner) use ($pair): void {
                        $inner->where('user_id', $pair['user_id'])
                            ->where('therapist_id', $pair['therapist_user_id']);
                    });
                }
            })
            ->select('user_id', 'therapist_id')
            ->distinct()
            ->get()
            ->map(fn (Injury $injury): string => (int) $injury->user_id.'|'.(int) $injury->therapist_id);
    }

    /**
     * @param  list<array{user_id: int, therapist_id: int}>  $pairs
     * @return Collection<string, object{user_id: mixed, therapist_id: mixed, cnt: mixed}>
     */
    public function injuryCountsByUserTherapistPairs(array $pairs): Collection
    {
        if ($pairs === []) {
            return collect();
        }

        return Injury::query()
            ->where(function ($q) use ($pairs): void {
                foreach ($pairs as $pair) {
                    $q->orWhere(function ($inner) use ($pair): void {
                        $inner->where('user_id', $pair['user_id'])
                            ->where('therapist_id', $pair['therapist_id']);
                    });
                }
            })
            ->groupBy('user_id', 'therapist_id')
            ->selectRaw('user_id, therapist_id, COUNT(*) as cnt')
            ->get()
            ->keyBy(fn ($row): string => (int) $row->user_id.'|'.(int) $row->therapist_id);
    }

    /**
     * @param  list<int>  $recipientUserIds
     * @return EloquentCollection<int, Notification>
     */
    public function unreadTherapistLinkedNoticesForUsers(array $recipientUserIds): EloquentCollection
    {
        if ($recipientUserIds === []) {
            return new EloquentCollection;
        }

        return Notification::query()
            ->whereIn('to_user_id', $recipientUserIds)
            ->where('type', 'therapist_linked')
            ->where('status', 'unread')
            ->orderByDesc('created_at')
            ->get();
    }

    public function dismissCareTeamNoticeIfUnset(int $patientId, Carbon $dismissedAt): void
    {
        Patient::query()
            ->whereKey($patientId)
            ->whereNull('care_team_notice_dismissed_at')
            ->update(['care_team_notice_dismissed_at' => $dismissedAt]);
    }
}
