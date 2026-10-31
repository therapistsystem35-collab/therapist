<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Me;

use App\Domains\Users\Actions\UpdateAdminProfileAction;
use App\Domains\Users\Actions\UpdateAuthenticatedUserProfileAction;
use App\Domains\Users\Models\User;
use App\Http\Requests\Api\UpdateMeProfileRequest;
use App\Http\Resources\Api\MeProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Thin React Batch D profile show/update — role-aware Action.
 */
final class MeProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('updateProfile', $user);

        $user->loadMissing('therapistProfile');

        return response()->json([
            'data' => (new MeProfileResource($user))->resolve(),
        ]);
    }

    public function update(
        UpdateMeProfileRequest $request,
        UpdateAuthenticatedUserProfileAction $updateProfile,
        UpdateAdminProfileAction $updateAdminProfile,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        if ($user->isAdmin()) {
            Gate::authorize('update', $user);
            $updateAdminProfile->execute($user, $request->toAdminDto());
            $user->refresh();
        } else {
            Gate::authorize('updateProfile', $user);
            $user = $updateProfile->execute($user, $request->toAuthenticatedDto());
        }

        $user->loadMissing('therapistProfile');

        return response()->json([
            'data' => (new MeProfileResource($user))->resolve(),
        ]);
    }
}
