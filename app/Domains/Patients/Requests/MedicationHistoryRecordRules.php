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
    public static function rules(?string $startDate = null): array
    {
        return [
            'name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'dosage' => ['nullable', 'string', 'max:'.self::DOSAGE_MAX_LENGTH],
            'frequency' => ['nullable', 'string', 'max:'.self::FREQUENCY_MAX_LENGTH],
            'start_date' => ['nullable', 'date', 'before_or_equal:today'],
            'end_date' => [
                'nullable',
                'date',
                Rule::when(
                    filled($startDate),
                    'after_or_equal:start_date',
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
            'start_date.before_or_equal' => 'Start date cannot be in the future.',
            'end_date.after_or_equal' => 'End date must be on or after the start date.',
        ];
    }
}
