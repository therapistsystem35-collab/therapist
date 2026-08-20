<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

final class StoreMedicalHistoryRecordRequest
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
            'form_chronic_disease' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'form_chronic_since' => ['nullable', 'date', 'before_or_equal:today'],
            'form_chronic_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function allergyRules(): array
    {
        return [
            'form_allergies' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'form_allergy_since' => ['nullable', 'date', 'before_or_equal:today'],
            'form_allergy_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'form_chronic_disease.required' => 'Condition name is required.',
            'form_chronic_disease.max' => 'Condition name may not exceed '.self::NAME_MAX_LENGTH.' characters.',
            'form_allergies.required' => 'Allergy name is required.',
            'form_allergies.max' => 'Allergy name may not exceed '.self::NAME_MAX_LENGTH.' characters.',
            'form_chronic_since.date' => 'Since must be a valid date.',
            'form_chronic_since.before_or_equal' => 'Since cannot be in the future.',
            'form_chronic_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
            'form_allergy_since.date' => 'Since must be a valid date.',
            'form_allergy_since.before_or_equal' => 'Since cannot be in the future.',
            'form_allergy_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
        ];
    }
}
