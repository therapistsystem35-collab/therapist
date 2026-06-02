<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\DTO\UpdatePhysicalAssessmentData;
use App\Domains\Injuries\Interface\Services\IPhysicalAssessmentService;
use App\Domains\Injuries\Models\InjuryPhysicalAssessment;

class SavePhysicalAssessmentAction
{
    public function __construct(
        private readonly IPhysicalAssessmentService $service,
    ) {}

    public function execute(
        UpdatePhysicalAssessmentData $data,
        int $therapistUserId,
        int $patientUserId,
    ): InjuryPhysicalAssessment {
        return $this->service->save($data, $therapistUserId, $patientUserId);
    }
}
