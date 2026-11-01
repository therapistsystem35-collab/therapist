<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Appointments\Actions\GetTherapistAppointmentStatsAction;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Services\PhysioPatientListService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Physio home (F17). Same reads as the Filament dashboard. Patient and case ids are EncryptedIds.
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
        $today = Carbon::now()->format('Y-m-d');
        $schedule = $therapistId === 0
            ? collect()
            : $this->appointments->getForDate($therapistId, $today);
        $now = Carbon::now()->format('H:i:s');
        $next = $schedule->first(
            fn (AppointmentSchedule $appointment): bool => $appointment->status === AppointmentStatus::Scheduled
                && (string) $appointment->time >= $now,
        );
        $followUps = $therapistId === 0
            ? collect()
            : $this->analytics->getPendingFollowUps($therapistId, 6);
        $recent = $therapistId === 0
            ? collect()
            : $this->patientList->recentForTherapist($therapistId, 5);

        return response()->json([
            'greeting' => $this->greeting(),
            'stats' => [
                'today' => $therapistId === 0 ? 0 : $this->stats->todayCount($therapistId),
                'remaining_week' => $therapistId === 0 ? 0 : $this->stats->remainingWeekCount($therapistId),
                'open_cases' => $therapistId === 0 ? 0 : $this->patients->countOpenCasesForTherapist($therapistId),
            ],
            'schedule' => [
                'has_more' => $schedule->count() > 5,
                'next' => $next instanceof AppointmentSchedule ? [
                    'time' => TherapistTimezone::formatClock24($next),
                    'name' => $this->displayName($next),
                ] : null,
                'done_for_today' => $next === null && $schedule->isNotEmpty(),
                'rows' => $schedule->take(5)->map(fn (AppointmentSchedule $appointment): array => [
                    'id' => EncryptedId::encode((int) $appointment->id),
                    'time' => TherapistTimezone::formatClock24($appointment),
                    'name' => $this->scheduleName($appointment),
                    'type_label' => $appointment->type->label(),
                    'status' => $appointment->displayStatusValue(),
                    'status_label' => $appointment->displayStatusLabel(),
                ])->values()->all(),
            ],
            'follow_ups' => $followUps->take(5)->map(static fn ($followUp): array => [
                'patient_id' => EncryptedId::encode((int) $followUp->patientId),
                'case_id' => EncryptedId::encode((int) $followUp->caseId),
                'patient_name' => $followUp->patientName,
                'initials' => $followUp->patientInitials,
                'case_title' => $followUp->caseTitle !== '' ? $followUp->caseTitle : 'Untitled case',
                'last_session_date' => $followUp->lastSessionDate?->format('M j, Y'),
                'days_since_last_session' => $followUp->daysSinceLastSession,
            ])->values()->all(),
            'recent_patients' => [
                'has_more' => $recent->isNotEmpty(),
                'rows' => $recent->map(static fn (Patient $patient): array => [
                    'id' => EncryptedId::encode((int) $patient->id),
                    'name' => $patient->fullName(),
                    'initials' => $patient->user?->initials() ?? '',
                ])->values()->all(),
            ],
        ]);
    }

    private function greeting(): string
    {
        $lastName = trim((string) (auth()->user()?->last_name ?? ''));

        if ($lastName !== '') {
            return "Welcome back, Dr. {$lastName}";
        }

        $fullName = trim(auth()->user()?->fullName() ?? '');

        return $fullName !== '' ? "Welcome back, {$fullName}" : 'Welcome back';
    }

    private function displayName(AppointmentSchedule $appointment): string
    {
        $name = $appointment->patient?->fullName() ?? '';

        return $name !== '' ? $name : ($appointment->guest_patient_name ?? 'Guest patient');
    }

    private function scheduleName(AppointmentSchedule $appointment): string
    {
        $name = $appointment->patient?->fullName() ?? '';

        return $name !== '' ? $name : '—';
    }
}
