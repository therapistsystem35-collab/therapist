<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

final class UpdateMedicalHistoryRecordRequest
{
    public const NAME_MAX_LENGTH = StoreMedicalHistoryRecordRequest::NAME_MAX_LENGTH;

    public const NOTES_MAX_LENGTH = StoreMedicalHistoryRecordRequest::NOTES_MAX_LENGTH;

    public const TABLE_NOTES_PREVIEW_LENGTH = StoreMedicalHistoryRecordRequest::TABLE_NOTES_PREVIEW_LENGTH;

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function chronicRules(): array
    {
        return [
            'editForm_chronic_disease' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'editForm_chronic_since' => ['nullable', 'date', 'before_or_equal:today'],
            'editForm_chronic_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function allergyRules(): array
    {
        return [
            'editForm_allergies' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'editForm_allergy_since' => ['nullable', 'date', 'before_or_equal:today'],
            'editForm_allergy_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'editForm_chronic_disease.required' => 'Condition name is required.',
            'editForm_chronic_disease.max' => 'Condition name may not exceed '.self::NAME_MAX_LENGTH.' characters.',
            'editForm_allergies.required' => 'Allergy name is required.',
            'editForm_allergies.max' => 'Allergy name may not exceed '.self::NAME_MAX_LENGTH.' characters.',
            'editForm_chronic_since.date' => 'Since must be a valid date.',
            'editForm_chronic_since.before_or_equal' => 'Since cannot be in the future.',
            'editForm_chronic_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
            'editForm_allergy_since.date' => 'Since must be a valid date.',
            'editForm_allergy_since.before_or_equal' => 'Since cannot be in the future.',
            'editForm_allergy_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
        ];
    }
}
