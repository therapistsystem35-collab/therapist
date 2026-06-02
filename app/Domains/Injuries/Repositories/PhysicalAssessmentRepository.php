<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Repositories;

use App\Domains\Injuries\DTO\UpdatePhysicalAssessmentData;
use App\Domains\Injuries\Interface\Repositories\IPhysicalAssessmentRepository;
use App\Domains\Injuries\Models\InjuryPhysicalAssessment;

class PhysicalAssessmentRepository implements IPhysicalAssessmentRepository
{
    public function findByInjuryId(int $injuryId): ?InjuryPhysicalAssessment
    {
        return InjuryPhysicalAssessment::query()
            ->where('injury_id', $injuryId)
            ->first();
    }

    public function upsert(UpdatePhysicalAssessmentData $data): InjuryPhysicalAssessment
    {
        $assessment = InjuryPhysicalAssessment::query()->firstOrNew(
            ['injury_id' => $data->injuryId],
        );

        $assessment->fill([
            'impairments' => $data->impairments,
            'inspection' => $data->inspection,
            'palpation' => $data->palpation,
            'rom_data' => $data->romData,
            'strength_data' => $data->strengthData,
            'pain_level' => $data->painLevel,
            'medications_for_problem' => $data->medicationsForProblem,
            'functional_limitations' => $data->functionalLimitations,
            'sensory_motor_reflexes' => $data->sensoryMotorReflexes,
            'ergo_gait' => $data->ergoGait,
        ]);

        $assessment->save();

        return $assessment->fresh() ?? $assessment;
    }
}
