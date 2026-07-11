<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Services;

use App\Domains\Injuries\DTO\UpdatePhysicalAssessmentData;
use App\Domains\Injuries\Interface\Repositories\IPhysicalAssessmentRepository;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Interface\Services\IPhysicalAssessmentService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryPhysicalAssessment;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Injuries\Support\PhysicalAssessmentMetrics;

class PhysicalAssessmentService implements IPhysicalAssessmentService
{
    public function __construct(
        private readonly IPhysicalAssessmentRepository $repository,
        private readonly IInjuryService $injuryService,
    ) {}

    public function save(
        UpdatePhysicalAssessmentData $data,
        int $therapistUserId,
        int $patientUserId,
    ): InjuryPhysicalAssessment {
        $injury = $this->ensureInjuryOwnedByTherapist($data->injuryId, $therapistUserId, $patientUserId);

        CaseMutationGuard::assertOpen($injury, 'Cannot modify physical examination on a closed case.');

        PhysicalAssessmentMetrics::assertValidRomData($data->romData);
        PhysicalAssessmentMetrics::assertValidStrengthData($data->strengthData);
        PhysicalAssessmentMetrics::assertPainLevel($data->painLevel);

        return $this->repository->upsert($data);
    }

    public function findByInjury(
        int $injuryId,
        int $therapistUserId,
        int $patientUserId,
    ): ?InjuryPhysicalAssessment {
        $injury = $this->injuryService->findForPatient($injuryId, $patientUserId);
        if ($injury === null || (int) $injury->therapist_id !== $therapistUserId) {
            return null;
        }

        return $this->repository->findByInjuryId($injuryId);
    }

    private function ensureInjuryOwnedByTherapist(
        int $injuryId,
        int $therapistUserId,
        int $patientUserId,
    ): Injury {
        $injury = $this->injuryService->findForPatient($injuryId, $patientUserId);

        if ($injury === null || (int) $injury->therapist_id !== $therapistUserId) {
            abort(403);
        }

        return $injury;
    }
}
