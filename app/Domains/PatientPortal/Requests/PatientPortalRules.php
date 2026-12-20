<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Requests;

use App\Domains\PatientPortal\Support\PatientPanelTheme;
use Illuminate\Validation\Rule;

/**
 * Bags of the patient portal API (PatientCaseController, PatientThemeController, PatientProfileController).
 */
final class PatientPortalRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function documentUrl(): array
    {
        return ['download' => ['required', 'boolean']];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function theme(): array
    {
        return ['theme' => ['required', 'string', Rule::in(PatientPanelTheme::ALLOWED)]];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function reminders(): array
    {
        return ['enabled' => ['required', 'boolean']];
    }
}
