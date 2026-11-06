<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Therapists\Requests\TherapistPanelThemeRules;
use App\Domains\Therapists\Services\TherapistUiPreferenceService;
use App\Domains\Users\Models\User;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PUT /api/physio/panel-theme — the header theme selector (SPA panel theme). Answers the saved theme.
 */
final class PanelThemeController
{
    public function __invoke(Request $request, TherapistUiPreferenceService $preferences): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        $validated = $request->validate(TherapistPanelThemeRules::rules());

        $profile = $preferences->updatePanelTheme((int) $user->id, (string) $validated['theme']);

        return MutationResultResource::of(['theme' => (string) $profile->panel_theme]);
    }
}
