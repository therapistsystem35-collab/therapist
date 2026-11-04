<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\SetTherapistPatientIdentityPermissionData;
use App\Domains\Therapists\Services\TherapistService;

final class SetTherapistPatientIdentityPermissionAction
{
    public function __construct(
        private readonly TherapistService $therapistService,
    ) {}

    public function execute(SetTherapistPatientIdentityPermissionData $data): bool
    {
        return $this->therapistService->setPatientIdentityPermission(
            $data->therapistProfileId,
            $data->enabled,
            $data->actorUserId,
        );
    }
}
