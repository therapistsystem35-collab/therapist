<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Requests;

use App\Domains\Therapists\Enums\ReminderMode;
use Illuminate\Validation\Rule;

final class TherapistReminderSettingsRules
{
    public const DISPLAY_NAME_MAX_LENGTH = 255;

    public const TIME_REGEX = '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function displayNameRules(): array
    {
        return [
            'reminder_display_name' => ['nullable', 'string', 'max:'.self::DISPLAY_NAME_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function timingRules(): array
    {
        return [
            'reminder_mode' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (ReminderMode $mode): string => $mode->value,
                    ReminderMode::cases(),
                )),
            ],
            'reminder_time' => [
                'required_if:reminder_mode,'.ReminderMode::FixedTime->value,
                'nullable',
                'string',
                'regex:'.self::TIME_REGEX,
            ],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function settingsRules(): array
    {
        return [
            ...self::displayNameRules(),
            ...self::timingRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'reminder_time.required_if' => 'A reminder time is required when using a fixed daily time.',
            'reminder_time.regex' => 'Use a valid 24-hour time (HH:MM).',
        ];
    }
}
