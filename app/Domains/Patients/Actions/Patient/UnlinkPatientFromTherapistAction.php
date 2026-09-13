<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Patients\Repositories\PatientRelationshipGuardRepository;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Support\AdminPatientListCacheInvalidator;
use App\Domains\Patients\Support\PatientPinOrder;
use App\Domains\Patients\Support\PhysioPatientListCacheInvalidator;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Removes a patient from a therapist's list by soft-deleting the
 * `patients` row. Never hard-deletes the shared `users` row; orphan
 * cleanup is delegated when eligibility checks pass.
 */
class UnlinkPatientFromTherapistAction
{
    public function __construct(
        private readonly PatientRelationshipGuardRepository $guardRepository,
        private readonly AuditLogService $auditLogService,
        private readonly CleanupOrphanedPatientUserAction $cleanupOrphanedPatientUserAction,
    ) {}

    /**
     * @param  int  $patientId  Primary key on `patients.id`
     * @param  int  $actorUserId  Authenticated user performing the unlink
     * @param  bool  $asAdmin  When true, skips therapist ownership but requires admin role
     */
    public function execute(int $patientId, int $actorUserId, bool $asAdmin = false): void
    {
        $patient = Patient::query()->findOrFail($patientId);

        $therapistUserId = $this->resolveAuthorizedTherapistUserId($patient, $actorUserId, $asAdmin);
        $therapistProfileId = (int) TherapistProfile::query()
            ->where('user_id', $therapistUserId)
            ->value('id');

        $this->guardRepository->assertUnlinkAllowed($patientId);

        $oldValues = [
            'patient_id' => (int) $patient->id,
            'therapist_id' => (int) $patient->therapist_id,
            'user_id' => (int) $patient->user_id,
            'file_no' => $patient->file_no,
        ];

        $userId = (int) $patient->user_id;
        $wasPinned = (bool) $patient->is_pinned;

        DB::transaction(function () use ($patient, $therapistUserId): void {
            GuardianPatient::query()
                ->where('patient_id', $patient->id)
                ->delete();

            $patient->delete();

            DB::table('patient_therapist_visits')
                ->where('patient_id', $patient->id)
                ->where('therapist_id', $therapistUserId)
                ->delete();
        });

        if ($wasPinned) {
            PatientPinOrder::recompact($therapistUserId);
        }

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

        Cache::forget(PatientCaseMetricsRepository::openCaseCountKey($therapistUserId));
        Cache::forget(PatientCaseMetricsRepository::closedCaseCountKey($therapistUserId));
        Cache::forget(PhysioPatientListRepository::PATIENT_USER_LIST_KEY);
        AdminPatientListCacheInvalidator::forget();
        PhysioPatientListCacheInvalidator::forgetForTherapist($therapistUserId);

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
