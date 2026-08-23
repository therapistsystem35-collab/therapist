<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Services;

use App\Domains\Therapists\Models\TherapistProfile;

interface ITherapistUiPreferenceService
{
    public function updatePanelTheme(int $therapistUserId, string $theme): TherapistProfile;
}
