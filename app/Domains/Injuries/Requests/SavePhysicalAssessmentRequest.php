<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Requests;

final class SavePhysicalAssessmentRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'selectedImpairments' => ['nullable', 'array'],
            'selectedImpairments.*' => ['string', 'max:255'],
            'examInspection' => ['nullable', 'string', 'max:3000'],
            'examPalpation' => ['nullable', 'string', 'max:3000'],
            'romData' => ['nullable', 'array'],
            'strengthData' => ['nullable', 'array'],
            'examPainLevel' => ['nullable', 'integer', 'min:0', 'max:10'],
            'examMedicationsForProblem' => ['nullable', 'string', 'max:1000'],
            'examFunctionalLimitations' => ['nullable', 'string', 'max:2000'],
            'examSensoryMotorReflexes' => ['nullable', 'string', 'max:1000'],
            'examErgoGait' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
