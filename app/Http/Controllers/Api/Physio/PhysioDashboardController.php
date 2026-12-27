<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Appointments\Actions\GetTherapistAppointmentStatsAction;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Services\PhysioPatientListService;
use App\Domains\Users\Models\User;
use App\Http\Data\Physio\Dashboard\PhysioDashboardData;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Physio home (F17). Patient and case ids are EncryptedIds.
 */
final class PhysioDashboardController
{
    public function __construct(
        private readonly AppointmentRepository $appointments,
        private readonly GetTherapistAppointmentStatsAction $stats,
        private readonly PhysioPatientListService $patients,
        private readonly PhysioPatientListRepository $patientList,
        private readonly AnalyticsService $analytics,
    ) {}

    public function show(): JsonResponse
    {
        Gate::authorize('viewAny', Patient::class);

        $user = auth()->user();
        $therapistId = (int) ($user?->id ?? 0);
        $signedIn = $therapistId !== 0;

        return new JsonResponse(['data' => PhysioDashboardData::forTherapist(
            therapist: $user instanceof User ? $user : null,
            stats: [
                'today' => $signedIn ? $this->stats->todayCount($therapistId) : 0,
                'remaining_week' => $signedIn ? $this->stats->remainingWeekCount($therapistId) : 0,
                'open_cases' => $signedIn ? $this->patients->countOpenCasesForTherapist($therapistId) : 0,
            ],
            schedule: $signedIn ? $this->appointments->getForDate($therapistId, Carbon::now()->format('Y-m-d')) : collect(),
            followUps: $signedIn ? $this->analytics->getPendingFollowUps($therapistId, 6) : collect(),
            recent: $signedIn ? $this->patientList->recentForTherapist($therapistId, 5) : collect(),
        )]);
    }
}
