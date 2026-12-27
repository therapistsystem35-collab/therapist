<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Dashboard;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/dashboard: the physio home. Patient and case ids are EncryptedIds. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PhysioDashboardData extends Data
{
    private const int ROWS = 5;

    /**
     * @param  list<DashboardFollowUpData>  $followUps
     */
    public function __construct(
        /** "Welcome back, Dr. {last name}", falling back to the full name, then "Welcome back". */
        public string $greeting,
        public DashboardStatsData $stats,
        public DashboardScheduleData $schedule,
        public array $followUps,
        public DashboardRecentPatientsData $recentPatients,
    ) {}

    /**
     * @param  array{today: int, remaining_week: int, open_cases: int}  $stats
     * @param  Collection<int, AppointmentSchedule>  $schedule  today's appointments, by time
     * @param  Collection<int, object>  $followUps  AnalyticsService pending follow-ups
     * @param  Collection<int, Patient>  $recent
     */
    public static function forTherapist(?User $therapist, array $stats, Collection $schedule, Collection $followUps, Collection $recent): self
    {
        $now = Carbon::now()->format('H:i:s');
        $next = $schedule->first(
            static fn (AppointmentSchedule $appointment): bool => $appointment->status === AppointmentStatus::Scheduled
                && (string) $appointment->time >= $now,
        );

        return new self(
            greeting: self::greeting($therapist),
            stats: DashboardStatsData::from($stats),
            schedule: new DashboardScheduleData(
                hasMore: $schedule->count() > self::ROWS,
                next: $next instanceof AppointmentSchedule ? new DashboardNextVisitData(
                    time: TherapistTimezone::formatClock24($next),
                    name: self::displayName($next, $next->guest_patient_name ?? 'Guest patient'),
                ) : null,
                doneForToday: $next === null && $schedule->isNotEmpty(),
                rows: $schedule->take(self::ROWS)->map(static fn (AppointmentSchedule $appointment): DashboardScheduleRowData => new DashboardScheduleRowData(
                    id: EncryptedId::encode((int) $appointment->id),
                    time: TherapistTimezone::formatClock24($appointment),
                    name: self::displayName($appointment, '—'),
                    typeLabel: $appointment->type->label(),
                    status: $appointment->displayStatusValue(),
                    statusLabel: $appointment->displayStatusLabel(),
                ))->values()->all(),
            ),
            followUps: $followUps->take(self::ROWS)->map(static fn (object $followUp): DashboardFollowUpData => new DashboardFollowUpData(
                patientId: EncryptedId::encode((int) $followUp->patientId),
                caseId: EncryptedId::encode((int) $followUp->caseId),
                patientName: $followUp->patientName,
                initials: $followUp->patientInitials,
                caseTitle: $followUp->caseTitle !== '' ? $followUp->caseTitle : null,
                lastSessionDate: $followUp->lastSessionDate?->format(DisplayDate::FORMAT),
                daysSinceLastSession: $followUp->daysSinceLastSession,
            ))->values()->all(),
            recentPatients: new DashboardRecentPatientsData(
                hasMore: $recent->isNotEmpty(),
                rows: $recent->map(static fn (Patient $patient): DashboardRecentPatientData => new DashboardRecentPatientData(
                    id: EncryptedId::encode((int) $patient->id),
                    name: $patient->fullName(),
                    initials: $patient->user?->initials() ?? '',
                ))->values()->all(),
            ),
        );
    }

    private static function greeting(?User $therapist): string
    {
        $lastName = trim((string) ($therapist->last_name ?? ''));

        if ($lastName !== '') {
            return "Welcome back, Dr. {$lastName}";
        }

        $fullName = trim($therapist?->fullName() ?? '');

        return $fullName !== '' ? "Welcome back, {$fullName}" : 'Welcome back';
    }

    /** The patient's name, or `$fallback` when the visit has none (a guest booking). */
    private static function displayName(AppointmentSchedule $appointment, string $fallback): string
    {
        $name = $appointment->patient?->fullName() ?? '';

        return $name !== '' ? $name : $fallback;
    }
}
