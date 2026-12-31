<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Services;

use App\Domains\Therapists\Actions\UpdateTherapistPanelThemeAction;
use App\Domains\Therapists\DTO\UpdateTherapistPanelThemeData;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Therapists\Support\CaseTabLayout;
use Illuminate\Validation\ValidationException;

final class TherapistUiPreferenceService
{
    public function __construct(
        private readonly UpdateTherapistPanelThemeAction $updateTherapistPanelThemeAction,
        private readonly TherapistRepository $therapistRepository,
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

    /**
     * The case page tabs this therapist switched off (Customize layout), in tab order.
     *
     * @return list<string>
     */
    public function hiddenCaseTabs(int $therapistUserId): array
    {
        return CaseTabLayout::hidden($this->profile($therapistUserId)->ui_preferences);
    }

    /**
     * Saves the switched-off case tabs (unknown keys dropped) and answers them as stored.
     *
     * @param  array<array-key, mixed>  $hidden
     * @return list<string>
     */
    public function updateHiddenCaseTabs(int $therapistUserId, array $hidden): array
    {
        $profile = $this->profile($therapistUserId);
        $next = CaseTabLayout::normalize($hidden);

        if (CaseTabLayout::hidden($profile->ui_preferences) !== $next) {
            $this->therapistRepository->updateUiPreferences($profile, CaseTabLayout::withHidden($profile->ui_preferences, $next));
        }

        return $next;
    }

    private function profile(int $therapistUserId): TherapistProfile
    {
        return $this->therapistRepository->findByUserId($therapistUserId)
            ?? throw ValidationException::withMessages(['therapistUserId' => 'Therapist profile not found.']);
    }
}
