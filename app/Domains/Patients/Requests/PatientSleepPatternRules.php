<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

final class PatientSleepPatternRules
{
    public const SLEEP_PATTERN_MAX_LENGTH = 5000;

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'sleepPatternForm' => ['nullable', 'string', 'max:'.self::SLEEP_PATTERN_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'sleepPatternForm.max' => 'Sleep pattern may not exceed '.self::SLEEP_PATTERN_MAX_LENGTH.' characters.',
        ];
    }
}
