<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

/**
 * Chronic disease and allergy rows of the physio medical history; create and edit share the rules.
 */
final class MedicalHistoryRecordRules
{
    public const NAME_MAX_LENGTH = 500;

    public const NOTES_MAX_LENGTH = 2000;

    public const TABLE_NOTES_PREVIEW_LENGTH = 80;

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function chronicRules(): array
    {
        return [
            'chronic_disease' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'chronic_since' => ['nullable', 'date', 'before_or_equal:today'],
            'chronic_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function allergyRules(): array
    {
        return [
            'allergies' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'allergy_since' => ['nullable', 'date', 'before_or_equal:today'],
            'allergy_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'chronic_disease.required' => 'Condition name is required.',
            'chronic_disease.max' => 'Condition name may not exceed '.self::NAME_MAX_LENGTH.' characters.',
            'allergies.required' => 'Allergy name is required.',
            'allergies.max' => 'Allergy name may not exceed '.self::NAME_MAX_LENGTH.' characters.',
            'chronic_since.date' => 'Since must be a valid date.',
            'chronic_since.before_or_equal' => 'Since cannot be in the future.',
            'chronic_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
            'allergy_since.date' => 'Since must be a valid date.',
            'allergy_since.before_or_equal' => 'Since cannot be in the future.',
            'allergy_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
        ];
    }
}
