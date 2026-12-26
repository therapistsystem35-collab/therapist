<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Requests;

use App\Domains\Appointments\Enums\TherapistReminderLabel;
use App\Domains\Appointments\Enums\TherapistReminderRange;
use Illuminate\Validation\Rule;

/**
 * The therapist WhatsApp reminders list: tab, search, status filter, Past range and page.
 * An unknown status or range is refused (422); a status the tab cannot filter by is ignored
 * by TherapistReminderPagePresenter.
 */
final class TherapistReminderListRules
{
    public const string TAB_UPCOMING = 'upcoming';

    public const string TAB_PAST = 'past';

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'tab' => ['sometimes', 'nullable', Rule::in([self::TAB_UPCOMING, self::TAB_PAST])],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', Rule::in(array_map(static fn (TherapistReminderLabel $label): string => $label->value, TherapistReminderLabel::cases()))],
            'range' => ['sometimes', 'nullable', Rule::in(array_map(static fn (TherapistReminderRange $range): string => $range->value, TherapistReminderRange::cases()))],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
