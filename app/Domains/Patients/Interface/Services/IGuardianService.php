<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\GuardianResolutionData;
use App\Domains\Patients\Models\GuardianPatient;

interface IGuardianService
{
    public function resolveOrCreateGuardian(
        string $firstName,
        string $lastName,
        string $phone,
    ): GuardianResolutionData;

    public function linkGuardianToPatient(
        int $guardianUserId,
        int $patientId,
        string $relationship,
    ): GuardianPatient;
}
