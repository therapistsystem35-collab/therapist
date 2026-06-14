<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Interface\Repositories;

use App\Domains\Injuries\DTO\UpdatePhysicalAssessmentData;
use App\Domains\Injuries\Models\InjuryPhysicalAssessment;

interface IPhysicalAssessmentRepository
{
    public function findByInjuryId(int $injuryId): ?InjuryPhysicalAssessment;

    public function upsert(UpdatePhysicalAssessmentData $data): InjuryPhysicalAssessment;
}
