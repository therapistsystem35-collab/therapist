<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Users\Models\User;

interface IPatientIdentityService
{
    public function updateSharedIdentity(
        int $userId,
        UpdateSharedPatientIdentityData $data,
        int $actorUserId,
        string $actorRole,
    ): User;

    public function isSharedIdentityFieldBlank(User $user, string $field): bool;

    public function canTherapistEditIdentityField(User $user, string $field): bool;

    public function therapistIdentityFieldLockNotice(User $user, string $field): ?string;

    public function requiresGuardianHandoffConfirmation(User $user, string $submittedPhone): bool;

    public function requiresGuardianPhoneTransferConfirmation(
        User $targetUser,
        int $actorUserId,
        ?string $oldPhone,
        ?string $newPhone,
    ): bool;

    public function shouldSendHandoffActivation(User $user): bool;
}
