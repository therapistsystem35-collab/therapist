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
    public static function rules(): array
    {
        return [
            'surgery_name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'surgery_date' => ['nullable', 'date', 'before_or_equal:today'],
            'hospital' => ['nullable', 'string', 'max:'.self::HOSPITAL_MAX_LENGTH],
            'surgeon' => ['nullable', 'string', 'max:'.self::SURGEON_MAX_LENGTH],
            'surgical_notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'surgery_name.required' => 'Surgery name is required.',
            'surgery_name.max' => 'Surgery name may not exceed '.self::NAME_MAX_LENGTH.' characters.',
            'surgery_date.before_or_equal' => 'Surgery date cannot be in the future.',
            'hospital.max' => 'Hospital may not exceed '.self::HOSPITAL_MAX_LENGTH.' characters.',
            'surgeon.max' => 'Surgeon may not exceed '.self::SURGEON_MAX_LENGTH.' characters.',
            'surgical_notes.max' => 'Notes may not exceed '.self::NOTES_MAX_LENGTH.' characters.',
        ];
    }
}
