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
    public static function storeRules(): array
    {
        return [
            'form_condition' => ['required', 'string', 'max:'.self::CONDITION_MAX_LENGTH],
            'form_treatment_type' => ['nullable', 'string', 'max:'.self::TREATMENT_TYPE_MAX_LENGTH],
            'form_duration' => ['nullable', 'string', 'max:'.self::DURATION_MAX_LENGTH],
            'form_clinic' => ['nullable', 'string', 'max:'.self::CLINIC_MAX_LENGTH],
            'form_rehab_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function updateRules(): array
    {
        return [
            'editForm_condition' => ['required', 'string', 'max:'.self::CONDITION_MAX_LENGTH],
            'editForm_treatment_type' => ['nullable', 'string', 'max:'.self::TREATMENT_TYPE_MAX_LENGTH],
            'editForm_duration' => ['nullable', 'string', 'max:'.self::DURATION_MAX_LENGTH],
            'editForm_clinic' => ['nullable', 'string', 'max:'.self::CLINIC_MAX_LENGTH],
            'editForm_rehab_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'form_condition.required' => 'Condition is required.',
            'form_condition.max' => 'Condition may not exceed '.self::CONDITION_MAX_LENGTH.' characters.',
            'editForm_condition.required' => 'Condition is required.',
            'editForm_condition.max' => 'Condition may not exceed '.self::CONDITION_MAX_LENGTH.' characters.',
            'form_treatment_type.max' => 'Treatment type may not exceed '.self::TREATMENT_TYPE_MAX_LENGTH.' characters.',
            'editForm_treatment_type.max' => 'Treatment type may not exceed '.self::TREATMENT_TYPE_MAX_LENGTH.' characters.',
            'form_duration.max' => 'Duration may not exceed '.self::DURATION_MAX_LENGTH.' characters.',
            'editForm_duration.max' => 'Duration may not exceed '.self::DURATION_MAX_LENGTH.' characters.',
            'form_clinic.max' => 'Clinic / facility may not exceed '.self::CLINIC_MAX_LENGTH.' characters.',
            'editForm_clinic.max' => 'Clinic / facility may not exceed '.self::CLINIC_MAX_LENGTH.' characters.',
            'form_rehab_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
            'editForm_rehab_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
        ];
    }
}
