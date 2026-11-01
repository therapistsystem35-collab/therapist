<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Therapists\Actions\UpdateTherapistPanelThemeAction;
use App\Domains\Therapists\Services\TherapistUiPreferenceService;
use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * PUT /api/physio/panel-theme — the header theme selector (today: App\Livewire\PhysioThemeSelector::setTheme).
 */
final class PanelThemeController
{
    public function __invoke(Request $request, TherapistUiPreferenceService $preferences): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPhysioTherapist(), 403);

        $validated = $request->validate([
            'theme' => ['required', 'string', Rule::in(UpdateTherapistPanelThemeAction::ALLOWED_THEMES)],
        ]);

        $profile = $preferences->updatePanelTheme((int) $user->id, (string) $validated['theme']);

        return response()->json(['data' => ['theme' => (string) $profile->panel_theme]]);
    }
}
