<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

final class SurgicalHistoryRecordRules
{
    public const NAME_MAX_LENGTH = 255;

    public const HOSPITAL_MAX_LENGTH = 255;

    public const SURGEON_MAX_LENGTH = 255;

    public const NOTES_MAX_LENGTH = 2000;

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function storeRules(): array
    {
        return [
            'form_surgery_name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'form_surgery_date' => ['nullable', 'date', 'before_or_equal:today'],
            'form_hospital' => ['nullable', 'string', 'max:'.self::HOSPITAL_MAX_LENGTH],
            'form_surgeon' => ['nullable', 'string', 'max:'.self::SURGEON_MAX_LENGTH],
            'form_surgical_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function updateRules(): array
    {
        return [
            'editForm_surgery_name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'editForm_surgery_date' => ['nullable', 'date', 'before_or_equal:today'],
            'editForm_hospital' => ['nullable', 'string', 'max:'.self::HOSPITAL_MAX_LENGTH],
            'editForm_surgeon' => ['nullable', 'string', 'max:'.self::SURGEON_MAX_LENGTH],
            'editForm_surgical_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'form_surgery_name.required' => 'Surgery name is required.',
            'form_surgery_name.max' => 'Surgery name may not exceed '.self::NAME_MAX_LENGTH.' characters.',
            'editForm_surgery_name.required' => 'Surgery name is required.',
            'editForm_surgery_name.max' => 'Surgery name may not exceed '.self::NAME_MAX_LENGTH.' characters.',
            'form_surgery_date.before_or_equal' => 'Surgery date cannot be in the future.',
            'editForm_surgery_date.before_or_equal' => 'Surgery date cannot be in the future.',
            'form_hospital.max' => 'Hospital may not exceed '.self::HOSPITAL_MAX_LENGTH.' characters.',
            'editForm_hospital.max' => 'Hospital may not exceed '.self::HOSPITAL_MAX_LENGTH.' characters.',
            'form_surgeon.max' => 'Surgeon may not exceed '.self::SURGEON_MAX_LENGTH.' characters.',
            'editForm_surgeon.max' => 'Surgeon may not exceed '.self::SURGEON_MAX_LENGTH.' characters.',
            'form_surgical_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
            'editForm_surgical_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
        ];
    }
}
