<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Requests;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadBulkGuard;
use Illuminate\Validation\Rule;

/**
 * Inline and bulk changes to leads: one status, one follow-up date, a selection of encrypted ids.
 */
final class TherapistLeadChangeRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function status(): array
    {
        return ['status' => ['required', 'string', Rule::in(TherapistLeadStatus::values())]];
    }

    /**
     * A blank date clears the follow-up.
     *
     * @return array<string, list<mixed>>
     */
    public static function followUp(): array
    {
        return ['follow_up_date' => ['present', 'nullable', 'date_format:Y-m-d']];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function selection(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.TherapistLeadBulkGuard::maxIds()],
            'ids.*' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * Bulk status and/or follow-up. At least one of the two must be sent.
     *
     * @return array<string, list<mixed>>
     */
    public static function bulk(): array
    {
        return [
            ...self::selection(),
            'status' => ['sometimes', 'nullable', 'string', Rule::in(TherapistLeadStatus::values())],
            'change_follow_up' => ['sometimes', 'boolean'],
            'follow_up_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }
}
