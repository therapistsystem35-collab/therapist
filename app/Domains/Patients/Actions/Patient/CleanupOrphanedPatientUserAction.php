<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Soft-deletes a patient user when they have no remaining active
 * therapist links, no guardian links, and no relationship-scoped
 * clinical data anywhere on their record.
 */
class CleanupOrphanedPatientUserAction
{
    public function __construct(
        private readonly IPatientRepository $patientRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(int $userId, int $actorUserId): void
    {
        $user = User::query()->find($userId);

        if ($user === null || $user->trashed()) {
            return;
        }

        if ($this->patientRepository->userHasActivePatientLinks($userId)) {
            return;
        }

        if ($this->patientRepository->userHasAnyRelationshipClinicalData($userId)) {
            return;
        }

        if ($this->userHasGuardianLinks($userId)) {
            return;
        }

        $identitySnapshot = [
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'phone' => $user->phone,
        ];

        $user->delete();

        Log::info('Patient: orphaned user cleaned up', [
            'user_id' => $userId,
            'user_email' => $user->email,
            'cleaned_up_by' => auth()->id() ?? $actorUserId,
            'cleaned_up_by_email' => auth()->user()?->email,
        ]);

        $this->auditLogService->log(
            'patient.user_orphan_cleanup',
            $user,
            $actorUserId,
            $identitySnapshot,
            ['reason' => 'no_remaining_patient_or_guardian_links'],
        );

        Cache::forget(PatientRepository::PATIENT_USER_LIST_KEY);
    }

    private function userHasGuardianLinks(int $userId): bool
    {
        if (GuardianPatient::query()->where('guardian_user_id', $userId)->exists()) {
            return true;
        }

        $patientIds = Patient::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->pluck('id');

        if ($patientIds->isEmpty()) {
            return false;
        }

        return GuardianPatient::query()
            ->whereIn('patient_id', $patientIds)
            ->exists();
    }
}
