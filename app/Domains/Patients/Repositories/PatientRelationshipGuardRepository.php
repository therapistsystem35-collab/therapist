<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\DTO\Patient\PatientHardDeleteSummary;
use App\Domains\Patients\DTO\Patient\RelationshipClinicalDataCounts;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PatientRelationshipGuardRepository
{
    public function hasClinicalData(int $patientId): bool
    {
        return ! $this->describeRelationshipClinicalData($patientId)->isEmpty();
    }

    public function hasActiveInjury(int $patientId): bool
    {
        if ($patientId <= 0) {
            return false;
        }

        return Patient::query()
            ->whereKey($patientId)
            ->whereHas(
                'injuries',
                static fn (Builder $injuryQuery): Builder => $injuryQuery->where('status', 'active'),
            )
            ->exists();
    }

    public function describeRelationshipClinicalData(int $patientId): RelationshipClinicalDataCounts
    {
        $patient = Patient::query()->find($patientId);

        return $patient === null ? new RelationshipClinicalDataCounts : $this->clinicalDataCounts($patient);
    }

    private function clinicalDataCounts(Patient $patient): RelationshipClinicalDataCounts
    {
        $therapistUserId = (int) $patient->therapist_id;

        if ($therapistUserId === 0) {
            return new RelationshipClinicalDataCounts;
        }

        $injuryQuery = Injury::query()
            ->where('user_id', $patient->user_id)
            ->where('therapist_id', $therapistUserId);

        $caseCount = (clone $injuryQuery)->count();

        $sessionCount = WorkoutSession::query()
            ->whereIn('injury_id', (clone $injuryQuery)->select('id'))
            ->count();

        return new RelationshipClinicalDataCounts(
            cases: $caseCount,
            sessions: $sessionCount,
        );
    }

    public function assertUnlinkAllowed(int $patientId): void
    {
        $patient = Patient::query()->findOrFail($patientId);

        $user = User::query()->find($patient->user_id);

        $hasClaimedAccount = (bool) $user?->hasClaimedAccount();
        $clinicalCounts = $this->clinicalDataCounts($patient);

        if ($hasClaimedAccount && $clinicalCounts->isEmpty()) {
            throw new PatientHasClaimedAccountException;
        }

        if (! $clinicalCounts->isEmpty()) {
            throw new PatientHasClinicalDataException(new RelationshipClinicalDataCounts(
                cases: $clinicalCounts->cases,
                sessions: $clinicalCounts->sessions,
                hasClaimedAccount: $hasClaimedAccount,
            ));
        }
    }

    public function userHasAnyRelationshipClinicalData(int $userId): bool
    {
        $patientIds = Patient::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->pluck('id');

        foreach ($patientIds as $patientId) {
            if ($this->hasClinicalData((int) $patientId)) {
                return true;
            }
        }

        return false;
    }

    public function userHasActivePatientLinks(int $userId): bool
    {
        return Patient::query()
            ->where('user_id', $userId)
            ->exists();
    }

    public function buildHardDeleteSummary(int $userId): PatientHardDeleteSummary
    {
        $patientIds = Patient::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->pluck('id');

        $injuryIds = Injury::query()
            ->where('user_id', $userId)
            ->pluck('id');

        $sessionIds = WorkoutSession::query()
            ->whereIn('injury_id', $injuryIds)
            ->pluck('id');

        $exerciseIds = DB::table('session_exercise')
            ->whereIn('session_id', $sessionIds)
            ->pluck('exercise_id')
            ->unique();

        $guardianOfPatientIds = GuardianPatient::query()
            ->active()
            ->where('guardian_user_id', $userId)
            ->pluck('patient_id');

        $soleGuardianOfOthersCount = $guardianOfPatientIds->isEmpty() ? 0 : GuardianPatient::query()
            ->active()
            ->whereIn('patient_id', $guardianOfPatientIds)
            ->select('patient_id')
            ->groupBy('patient_id')
            ->havingRaw('COUNT(*) = 1')
            ->get()
            ->count();

        return new PatientHardDeleteSummary(
            userId: $userId,
            relationshipCount: $patientIds->count(),
            injuries: $injuryIds->count(),
            sessions: $sessionIds->count(),
            patientDocuments: DB::table('patient_document')->where('user_id', $userId)->count(),
            injuryDocuments: DB::table('injury_documents')->whereIn('injury_id', $injuryIds)->count(),
            sessionDocuments: DB::table('session_documents')->whereIn('session_id', $sessionIds)->count(),
            exerciseDocuments: DB::table('exercise_documents')->whereIn('exercise_id', $exerciseIds)->count(),
            formEntries: DB::table('form_entries')->where('patient_user_id', $userId)->count(),
            appointmentSchedules: DB::table('appointment_schedules')->whereIn('patient_id', $patientIds)->count(),
            medicalHistory: DB::table('medical_history')->where('user_id', $userId)->count(),
            medicationHistory: DB::table('medication_history')->where('user_id', $userId)->count(),
            surgicalHistory: DB::table('surgical_history')->where('user_id', $userId)->count(),
            previousRehabilitation: DB::table('previous_rehabilation')->where('user_id', $userId)->count(),
            guardianOfOthersCount: $guardianOfPatientIds->count(),
            soleGuardianOfOthersCount: $soleGuardianOfOthersCount,
            reminders: DB::table('reminders')->where('user_id', $userId)->count(),
            notifications: DB::table('notifications')
                ->where('user_id', $userId)
                ->orWhere('from_user_id', $userId)
                ->orWhere('to_user_id', $userId)
                ->count(),
            accountActivationTokens: DB::table('account_activation_tokens')->where('user_id', $userId)->count(),
        );
    }
}
