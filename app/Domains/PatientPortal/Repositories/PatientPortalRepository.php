<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Repositories;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Notifications\Models\Notification;
use App\Domains\PatientPortal\Support\PortalCaseDetailLimits;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class PatientPortalRepository
{
    /** Latest session with homework in active care, scoped by both the clinical user and therapist. In-clinic exercises never show. */
    public function latestExerciseSession(Patient $file): ?WorkoutSession
    {
        return WorkoutSession::query()
            ->with('injury')
            ->whereIn('injury_id', $file->injuries()->select('id')->where('status', 'active'))
            ->whereHas('sessionExercises', static fn ($query) => $query->homework()->whereHas('exercise'))
            ->whereNotNull('session_date')
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->first();
    }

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
                ->withCount('workoutSessions')
                ->withMax('workoutSessions', 'session_date')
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
        $injury = Injury::query()
            ->withCount('workoutSessions')
            ->with([
                'user',
                'therapist',
                'workoutSessions' => static function ($q): void {
                    $q->select(PortalCaseDetailLimits::SESSION_LIST_COLUMNS)
                        ->selectRaw(
                            'ROW_NUMBER() OVER (ORDER BY session_date ASC NULLS LAST, id ASC) AS case_ordinal',
                        )
                        ->orderByDesc('session_date')
                        ->orderByDesc('id')
                        ->limit(PortalCaseDetailLimits::MAX_SESSIONS);
                },
                // The patient sees homework only; in-clinic exercises stay on the therapist's side.
                'workoutSessions.sessionExercises' => static fn ($query) => $query->homework(),
                'workoutSessions.sessionExercises.exercise',
            ])
            ->findOrFail($injuryId);

        $injury->workoutSessions->each(static function (WorkoutSession $session): void {
            $session->setAttribute('case_ordinal', (int) $session->getAttribute('case_ordinal'));
        });

        return $injury;
    }

    public function findSessionWithInjury(int $sessionId): ?WorkoutSession
    {
        return WorkoutSession::query()->with('injury')->find($sessionId);
    }

    /**
     * Full session + exercises + docs for the portal exercises modal only.
     */
    public function findSessionForPortalExercisesModal(int $sessionId, int $injuryId): ?WorkoutSession
    {
        if ($sessionId <= 0 || $injuryId <= 0) {
            return null;
        }

        return WorkoutSession::query()
            ->whereKey($sessionId)
            ->where('injury_id', $injuryId)
            ->with([
                'sessionExercises' => static fn ($query) => $query->homework(),
                'sessionExercises.exercise.documents' => static fn ($q) => $q
                    ->orderBy('created_at')
                    ->orderBy('id'),
            ])
            ->first();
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
     * @return Collection<int, string> "userId|therapistUserId" keys that have an active injury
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
