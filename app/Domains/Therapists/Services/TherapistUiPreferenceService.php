<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Services;

use App\Domains\Therapists\Actions\UpdateTherapistPanelThemeAction;
use App\Domains\Therapists\DTO\UpdateTherapistPanelThemeData;
use App\Domains\Therapists\Interface\Services\ITherapistUiPreferenceService;
use App\Domains\Therapists\Models\TherapistProfile;

final class TherapistUiPreferenceService implements ITherapistUiPreferenceService
{
    public function __construct(
        private readonly UpdateTherapistPanelThemeAction $updateTherapistPanelThemeAction,
    ) {}

    public function updatePanelTheme(int $therapistUserId, string $theme): TherapistProfile
    {
        return $this->updateTherapistPanelThemeAction->execute(
            new UpdateTherapistPanelThemeData(
                therapistUserId: $therapistUserId,
                theme: $theme,
            ),
        );
    }
}
