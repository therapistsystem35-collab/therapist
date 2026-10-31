<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Domains\Analytics\Admin\Services\AdminDashboardService;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Services\TherapistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Thin React Batch A home: authorize → existing dashboard services (no domain rewrite).
 */
final class AdminHomeController extends Controller
{
    public function __invoke(
        TherapistService $therapistService,
        AdminPatientService $patientService,
        AdminDashboardService $dashboardService,
    ): JsonResponse {
        Gate::authorize('viewAny', TherapistProfile::class);

        return response()->json([
            'therapists' => $therapistService->stats(),
            'patients' => $patientService->stats(),
            'subscriptions' => $therapistService->subscriptionDashboardStats(),
            'attention' => $dashboardService->attentionStats(),
        ]);
    }
}
