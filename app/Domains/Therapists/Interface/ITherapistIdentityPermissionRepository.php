<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface;

/**
 * therapist_profiles.can_edit_patient_identity: the admin switch that lets a
 * therapist edit identity and contact on patients only they follow.
 */
interface ITherapistIdentityPermissionRepository
{
    public function canEditPatientIdentity(int $therapistProfileId): bool;

    /** Same switch, looked up by the therapist's users.id (patients.therapist_id). */
    public function canTherapistUserEditPatientIdentity(int $therapistUserId): bool;

    public function setCanEditPatientIdentity(int $therapistProfileId, bool $enabled): void;
}
