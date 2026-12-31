<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Exercises\DTO\SetDefaultLibraryModeData;
use App\Domains\Exercises\Services\ExerciseVisibilityService;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use App\Http\Resources\MutationResultResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Exercises tab of the physio settings: the default library switch (rate limited, 429).
 */
final class PhysioExerciseSettingsController
{
    public function updateLibrary(Request $request, ExerciseVisibilityService $visibility): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        abort_unless(ExerciseRateLimiter::attemptApi('setDefaultLibraryMode', 20), 429);

        $enabled = $request->boolean('enabled');
        $visibility->setDefaultLibraryMode(new SetDefaultLibraryModeData((int) $user->id, $enabled));

        return MutationResultResource::of(['library_enabled' => $enabled]);
    }
}
