<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Domains\PatientPortal\Requests\PatientPortalRules;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Http\Controllers\Api\Patient\Support\PatientRecords;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PUT /api/patient/theme — saves the patient panel theme.
 * Saves panel_theme on the logged-in user's own patients row, not the selected ward. Answers the theme read back.
 */
final class PatientThemeController
{
    public function __invoke(Request $request, PatientPortalService $portal): JsonResponse
    {
        $user = PatientRecords::viewer();
        $validated = $request->validate(PatientPortalRules::theme());

        $theme = $portal->savePanelTheme($user, (string) $validated['theme']);
        abort_if($theme === null, 404);

        return MutationResultResource::of(['theme' => $theme]);
    }
}
