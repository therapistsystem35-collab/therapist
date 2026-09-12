<?php

declare(strict_types=1);

namespace App\Domains\Patients\Requests;

use Illuminate\Validation\Rule;

final class MedicationHistoryRecordRules
{
    public const NAME_MAX_LENGTH = 255;

    public const DOSAGE_MAX_LENGTH = 255;

    public const FREQUENCY_MAX_LENGTH = 255;

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function storeRules(?string $startDate = null): array
    {
        return [
            'medForm_name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'medForm_dosage' => ['nullable', 'string', 'max:'.self::DOSAGE_MAX_LENGTH],
            'medForm_frequency' => ['nullable', 'string', 'max:'.self::FREQUENCY_MAX_LENGTH],
            'medForm_start_date' => ['nullable', 'date'],
            'medForm_end_date' => [
                'nullable',
                'date',
                Rule::when(
                    filled($startDate),
                    'after_or_equal:medForm_start_date',
                ),
            ],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function updateRules(?string $startDate = null): array
    {
        return [
            'medEditForm_name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'medEditForm_dosage' => ['nullable', 'string', 'max:'.self::DOSAGE_MAX_LENGTH],
            'medEditForm_frequency' => ['nullable', 'string', 'max:'.self::FREQUENCY_MAX_LENGTH],
            'medEditForm_start_date' => ['nullable', 'date'],
            'medEditForm_end_date' => [
                'nullable',
                'date',
                Rule::when(
                    filled($startDate),
                    'after_or_equal:medEditForm_start_date',
                ),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'medForm_end_date.after_or_equal' => 'End date must be on or after the start date.',
            'medEditForm_end_date.after_or_equal' => 'End date must be on or after the start date.',
        ];
    }
}
