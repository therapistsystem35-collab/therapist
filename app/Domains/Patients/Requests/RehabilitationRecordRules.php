<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

final class RehabilitationRecordRules
{
    public const CONDITION_MAX_LENGTH = 255;

    public const TREATMENT_TYPE_MAX_LENGTH = 255;

    public const DURATION_MAX_LENGTH = 100;

    public const CLINIC_MAX_LENGTH = 255;

    public const NOTES_MAX_LENGTH = 2000;

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'condition' => ['required', 'string', 'max:'.self::CONDITION_MAX_LENGTH],
            'treatment_type' => ['nullable', 'string', 'max:'.self::TREATMENT_TYPE_MAX_LENGTH],
            'duration' => ['nullable', 'string', 'max:'.self::DURATION_MAX_LENGTH],
            'clinic' => ['nullable', 'string', 'max:'.self::CLINIC_MAX_LENGTH],
            'rehab_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'condition.required' => 'Condition is required.',
            'condition.max' => 'Condition may not exceed '.self::CONDITION_MAX_LENGTH.' characters.',
            'treatment_type.max' => 'Treatment type may not exceed '.self::TREATMENT_TYPE_MAX_LENGTH.' characters.',
            'duration.max' => 'Duration may not exceed '.self::DURATION_MAX_LENGTH.' characters.',
            'clinic.max' => 'Clinic / facility may not exceed '.self::CLINIC_MAX_LENGTH.' characters.',
            'rehab_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
        ];
    }
}
