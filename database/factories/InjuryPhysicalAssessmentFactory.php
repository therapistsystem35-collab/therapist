<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryPhysicalAssessment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InjuryPhysicalAssessment>
 */
class InjuryPhysicalAssessmentFactory extends Factory
{
    protected $model = InjuryPhysicalAssessment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'injury_id' => Injury::factory(),
            'pain_level' => null,
            'impairments' => null,
            'inspection' => null,
            'palpation' => null,
            'rom_data' => null,
            'strength_data' => null,
            'medications_for_problem' => null,
            'functional_limitations' => null,
            'sensory_motor_reflexes' => null,
            'ergo_gait' => null,
        ];
    }
}
