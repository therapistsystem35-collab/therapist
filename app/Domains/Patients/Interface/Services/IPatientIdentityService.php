<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;

interface IPatientIdentityService
{
    public function updateSharedIdentity(
        int $userId,
        UpdateSharedPatientIdentityData $data,
        int $actorUserId,
        string $actorRole,
        ?int $therapistPatientRecordId = null,
    ): User;

    public function isWithinTherapistPhoneGraceWindow(Patient $patient): bool;
}
