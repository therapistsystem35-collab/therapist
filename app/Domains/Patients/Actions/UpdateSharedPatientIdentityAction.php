<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Interface\Services\IPatientIdentityService;
use App\Domains\Users\Models\User;

final class UpdateSharedPatientIdentityAction
{
    public function __construct(
        private readonly IPatientIdentityService $patientIdentityService,
    ) {}

    public function execute(
        int $userId,
        UpdateSharedPatientIdentityData $data,
        int $actorUserId,
        string $actorRole,
        ?int $therapistPatientRecordId = null,
    ): User {
        return $this->patientIdentityService->updateSharedIdentity(
            $userId,
            $data,
            $actorUserId,
            $actorRole,
            $therapistPatientRecordId,
        );
    }
}
