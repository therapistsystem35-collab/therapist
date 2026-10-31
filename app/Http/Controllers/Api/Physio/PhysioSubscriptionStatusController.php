<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Thin React Batch D subscription summary (billing UI still Filament).
 */
final class PhysioSubscriptionStatusController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->therapistProfile;

        abort_if($profile === null, 404, 'Therapist profile not found.');
        Gate::authorize('view', $profile);

        $endsAt = $profile->subscription_ends_at;
        $now = now();
        $active = $endsAt !== null && $endsAt->greaterThan($now);

        return response()->json([
            'data' => [
                'active' => $active,
                'subscription_ends_at' => $endsAt?->toIso8601String(),
                'days_remaining' => $endsAt === null
                    ? null
                    : max(0, (int) $now->diffInDays($endsAt, false)),
                // Billing UI remains Filament until a dedicated SPA batch.
                'manage_url' => '/physio-dashboard/subscription',
            ],
        ]);
    }
}
