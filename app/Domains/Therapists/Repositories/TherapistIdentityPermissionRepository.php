<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Repositories;

use App\Domains\Therapists\Interface\ITherapistIdentityPermissionRepository;
use App\Domains\Therapists\Models\TherapistProfile;

final class TherapistIdentityPermissionRepository implements ITherapistIdentityPermissionRepository
{
    public function canEditPatientIdentity(int $therapistProfileId): bool
    {
        return (bool) TherapistProfile::query()
            ->whereKey($therapistProfileId)
            ->value('can_edit_patient_identity');
    }

    public function canTherapistUserEditPatientIdentity(int $therapistUserId): bool
    {
        return (bool) TherapistProfile::query()
            ->where('user_id', $therapistUserId)
            ->value('can_edit_patient_identity');
    }

    public function setCanEditPatientIdentity(int $therapistProfileId, bool $enabled): void
    {
        // Not fillable on purpose: only this switch writes it, never a profile mass assign.
        TherapistProfile::query()
            ->findOrFail($therapistProfileId)
            ->forceFill(['can_edit_patient_identity' => $enabled])
            ->save();
    }
}
