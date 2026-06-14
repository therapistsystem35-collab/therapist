<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Interface\Services;

use App\Domains\Injuries\DTO\UpdatePhysicalAssessmentData;
use App\Domains\Injuries\Models\InjuryPhysicalAssessment;

interface IPhysicalAssessmentService
{
    public function save(
        UpdatePhysicalAssessmentData $data,
        int $therapistUserId,
        int $patientUserId,
    ): InjuryPhysicalAssessment;

    public function findByInjury(
        int $injuryId,
        int $therapistUserId,
        int $patientUserId,
    ): ?InjuryPhysicalAssessment;
}
