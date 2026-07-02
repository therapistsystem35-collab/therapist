<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Removes a patient from a therapist's list by soft-deleting the
 * `patients` row. Never hard-deletes the shared `users` row; orphan
 * cleanup is delegated when eligibility checks pass.
 */
class UnlinkPatientFromTherapistAction
{
    public function __construct(
        private readonly IPatientRepository $patientRepository,
        private readonly IAuditLogService $auditLogService,
        private readonly CleanupOrphanedPatientUserAction $cleanupOrphanedPatientUserAction,
    ) {}

    /**
     * @param  int  $patientId   Primary key on `patients.id`
     * @param  int  $actorUserId  Authenticated user performing the unlink
     * @param  bool  $asAdmin     When true, skips therapist ownership but requires admin role
     */
    public function execute(int $patientId, int $actorUserId, bool $asAdmin = false): void
    {
        $patient = Patient::query()->findOrFail($patientId);

        $therapistUserId = $this->resolveAuthorizedTherapistUserId($patient, $actorUserId, $asAdmin);
        $therapistProfileId = (int) TherapistProfile::query()
            ->where('user_id', $therapistUserId)
            ->value('id');

        $clinicalCounts = $this->patientRepository->describeRelationshipClinicalData($patientId);

        if (! $clinicalCounts->isEmpty()) {
            throw new PatientHasClinicalDataException($clinicalCounts);
        }

        $oldValues = [
            'patient_id' => (int) $patient->id,
            'therapist_id' => (int) $patient->therapist_id,
            'user_id' => (int) $patient->user_id,
            'file_no' => $patient->file_no,
        ];

        $userId = (int) $patient->user_id;

        DB::transaction(function () use ($patient, $therapistProfileId, $patientId): void {
            GuardianPatient::query()
                ->where('patient_id', $patient->id)
                ->delete();

            $patient->delete();

            if ($therapistProfileId > 0) {
                DB::table('patient_therapist_visits')
                    ->where('patient_id', $patient->id)
                    ->where('therapist_id', $therapistProfileId)
                    ->delete();
            }
        });

        $this->auditLogService->log(
            'patient.unlinked',
            $patient,
            $actorUserId,
            $oldValues,
            [
                'outcome' => 'soft_deleted',
                'therapist_profile_id' => $therapistProfileId > 0 ? $therapistProfileId : null,
            ],
        );

        Log::info('Patient: unlinked from therapist', [
            'patient_id' => $patientId,
            'therapist_id' => $therapistUserId,
            'unlinked_by' => auth()->id() ?? $actorUserId,
        ]);

        Cache::forget(PatientRepository::activePatientCountKey($therapistUserId));
        Cache::forget(PatientRepository::inactivePatientCountKey($therapistUserId));
        Cache::forget(PatientRepository::PATIENT_USER_LIST_KEY);

        $this->cleanupOrphanedPatientUserAction->execute($userId, $actorUserId);
    }

    private function resolveAuthorizedTherapistUserId(
        Patient $patient,
        int $actorUserId,
        bool $asAdmin,
    ): int {
        if ($asAdmin) {
            $actor = User::query()->findOrFail($actorUserId);

            if ($actor->role !== UserRole::Admin) {
                throw new AuthorizationException('Only administrators can unlink patients without therapist ownership.');
            }

            return (int) $patient->therapist_id;
        }

        if ((int) $patient->therapist_id !== $actorUserId) {
            throw new AuthorizationException('This patient is not linked to your practice.');
        }

        return $actorUserId;
    }
}
