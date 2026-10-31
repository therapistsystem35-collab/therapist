<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Appointments\Actions\GetTherapistAppointmentStatsAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PhysioPatientListService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/**
 * Thin React Batch A home: authorize → existing list/appointment stats.
 */
final class PhysioHomeController extends Controller
{
    public function __invoke(
        Request $request,
        PhysioPatientListService $patientListService,
        GetTherapistAppointmentStatsAction $appointmentStats,
    ): JsonResponse {
        Gate::authorize('viewAny', Patient::class);

        $therapistUserId = (int) $request->user()?->getAuthIdentifier();

        $stats = $appointmentStats->execute($therapistUserId);

        return response()->json([
            'open_cases' => $patientListService->countOpenCasesForTherapist($therapistUserId),
            'appointments' => [
                'today' => $stats->todayCount,
                'remaining_week' => $stats->remainingWeekCount,
                'missed_week' => $stats->missedWeekCount,
            ],
        ]);
    }
}
