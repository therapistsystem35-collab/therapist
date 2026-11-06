<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Requests;

use App\Domains\Appointments\Support\TherapistTimezone;
use Illuminate\Validation\Rule;

/**
 * The practice time zone of the physio settings (PhysioPracticeSettingsController).
 */
final class TherapistTimezoneRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'timezone' => ['required', 'string', Rule::in(TherapistTimezone::identifiers())],
        ];
    }
}
