<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Requests;

use App\Domains\Therapists\Actions\UpdateTherapistPanelThemeAction;
use Illuminate\Validation\Rule;

/**
 * The Physio header theme selector.
 */
final class TherapistPanelThemeRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'theme' => ['required', 'string', Rule::in(UpdateTherapistPanelThemeAction::ALLOWED_THEMES)],
        ];
    }
}
