<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Requests;

use App\Domains\Injuries\Exceptions\InvalidPhysicalAssessmentException;
use App\Domains\Injuries\Support\PhysicalAssessmentMetrics;

final class SavePhysicalAssessmentRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'examInspection' => ['nullable', 'string', 'max:3000'],
            'examPalpation' => ['nullable', 'string', 'max:3000'],
            'romData' => [
                'nullable',
                'array',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_array($value)) {
                        return;
                    }

                    try {
                        PhysicalAssessmentMetrics::assertValidRomData($value);
                    } catch (InvalidPhysicalAssessmentException $exception) {
                        $fail($exception->getMessage());
                    }
                },
            ],
            'strengthData' => [
                'nullable',
                'array',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_array($value)) {
                        return;
                    }

                    try {
                        PhysicalAssessmentMetrics::assertValidStrengthData($value);
                    } catch (InvalidPhysicalAssessmentException $exception) {
                        $fail($exception->getMessage());
                    }
                },
            ],
            'examPainLevel' => ['nullable', 'integer', 'min:0', 'max:10'],
            'examMedicationsForProblem' => ['nullable', 'string', 'max:1000'],
            'examFunctionalLimitations' => ['nullable', 'string', 'max:2000'],
            'examSensoryMotorReflexes' => ['nullable', 'string', 'max:1000'],
            'examErgoGait' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
