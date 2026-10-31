<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Http\Requests\Api\StoreAdminTherapistRequest;
use App\Http\Resources\Api\Admin\AdminTherapistListItemResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Thin React Batch C create: authorize → DTO → CreateTherapistAction.
 */
final class AdminTherapistStoreController extends Controller
{
    public function __invoke(
        StoreAdminTherapistRequest $request,
        CreateTherapistAction $createTherapistAction,
        SubscriptionPlanRepository $planRepository,
    ): JsonResponse {
        Gate::authorize('create', TherapistProfile::class);

        $plan = $planRepository->find((int) $request->input('plan_id'));

        if ($plan === null || ! $plan->is_active) {
            throw ValidationException::withMessages([
                'plan_id' => ['The selected subscription plan is not available.'],
            ]);
        }

        $profile = $createTherapistAction->execute($request->toDto());
        $profile->loadMissing(['user', 'user.subscriptions.plan']);

        return response()->json([
            'data' => (new AdminTherapistListItemResource($profile))->resolve(),
        ], 201);
    }
}
