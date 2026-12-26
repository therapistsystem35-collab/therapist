<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Support\UserCredentialGuard;
use Illuminate\Support\Facades\DB;

final class PatientIdentityAccessRepository
{
    public function therapistFollowsUser(int $therapistUserId, int $userId): bool
    {
        return Patient::query()
            ->where('user_id', $userId)
            ->where('therapist_id', $therapistUserId)
            ->exists();
    }

    public function userFollowedByAnotherTherapist(int $userId, int $therapistUserId): bool
    {
        // SoftDeletes scope drops unlinked rows; is_active and the therapist's account state are ignored on purpose.
        return Patient::query()
            ->where('user_id', $userId)
            ->where('therapist_id', '!=', $therapistUserId)
            ->exists();
    }

    /**
     * Reads therapist_profiles.can_edit_patient_identity without importing the Therapists domain
     * (admin writes still go through TherapistIdentityPermissionRepository).
     */
    public function therapistCanEditPatientIdentity(int $therapistUserId): bool
    {
        return (bool) DB::table('therapist_profiles')
            ->where('user_id', $therapistUserId)
            ->value('can_edit_patient_identity');
    }

    public function phoneTakenByAnotherUser(string $phone, int $userId): bool
    {
        return UserCredentialGuard::phoneIsReserved($phone, $userId);
    }

    public function emailTakenByAnotherUser(string $email, int $userId): bool
    {
        return UserCredentialGuard::emailIsReserved($email, $userId);
    }
}
