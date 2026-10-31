<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/** Active subscription plans for admin therapist list filters. */
final class AdminPlanOptionsController extends Controller
{
    public function __invoke(SubscriptionPlanRepository $planRepository): JsonResponse
    {
        Gate::authorize('viewAny', SubscriptionPlan::class);

        $plans = $planRepository->listAll(isActive: true)->map(static fn ($plan): array => [
            'id' => (int) $plan->id,
            'name' => (string) $plan->name,
        ])->values();

        return response()->json(['data' => $plans]);
    }
}
